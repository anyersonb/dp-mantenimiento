<?php

namespace Tests\Feature\Alerts;

use App\Mail\ServiceAlertMail;
use App\Models\Alert;
use App\Models\Location;
use App\Models\Machine;
use App\Models\User;
use App\Services\ServiceAlertDigest;
use App\Services\ServiceAlertEngine;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DailyAlertsDigestTest extends TestCase
{
    use RefreshDatabase;

    protected ?Location $location = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);

        config([
            'alerts.overdue_tolerance_hours' => 150,
            'alerts.overdue_tolerance_miles' => 500,
            'alerts.digest_extra_recipients' => [],
            'alerts.digest_locale' => 'es',
        ]);
    }

    protected function machine(string $code, int $remaining, array $overrides = []): Machine
    {
        $this->location ??= Location::create(['name' => 'Yard', 'slug' => 'yard-'.uniqid()]);

        return Machine::create($overrides + [
            'id_code' => $code,
            'status' => 'active',
            'hourmeter_status' => 'ok',
            'current_location_id' => $this->location->id,
            'current_hours' => 1000,
            'service_interval_hours' => 500,
            'remaining_hours' => $remaining,
        ]);
    }

    protected function sectionCodes(array $sections, string $key): array
    {
        return array_map(fn ($row) => $row['machine']->id_code, $sections[$key]);
    }

    public function test_classifies_hours_machines_in_three_sections_sorted_by_urgency(): void
    {
        $this->machine('H-OK', 101);          // fuera de aviso: no aparece
        $this->machine('H-UP1', 100);          // = umbral: próxima
        $this->machine('H-UP2', 5);
        $this->machine('H-ZERO', 0);           // 0 = vencida dentro de tolerancia
        $this->machine('H-TOL1', -150);        // = tolerancia: dentro
        $this->machine('H-TOL2', -20);
        $this->machine('H-URG1', -151);        // pasa la tolerancia
        $this->machine('H-URG2', -400);

        $s = ServiceAlertDigest::build();

        $this->assertSame(['H-UP2', 'H-UP1'], $this->sectionCodes($s, 'upcoming'));
        $this->assertSame(['H-TOL1', 'H-TOL2', 'H-ZERO'], $this->sectionCodes($s, 'overdue_tolerated'));
        $this->assertSame(['H-URG2', 'H-URG1'], $this->sectionCodes($s, 'overdue_urgent'));
    }

    public function test_classifies_miles_machines_with_their_own_threshold_and_tolerance(): void
    {
        $miles = ['meter_unit' => 'miles', 'alert_threshold' => 1000, 'service_interval_hours' => 5000];

        $this->machine('M-UP', 900, $miles);
        $this->machine('M-FAR', 1001, $miles);
        $this->machine('M-TOL', -500, $miles);     // = tolerancia en millas
        $this->machine('M-URG', -501, $miles);
        $legacyA = $this->machine('M-NOTHRESH', 50, $miles);
        $legacyB = $this->machine('M-NOTHRESH-OVER', -10, $miles);
        // Dato legado: millas sin umbral (el observer hoy no lo deja crear; se anula por query).
        Machine::whereIn('id', [$legacyA->id, $legacyB->id])->update(['alert_threshold' => null]); // M-NOTHRESH: no es próxima; M-NOTHRESH-OVER: sí vencida

        $s = ServiceAlertDigest::build();

        $this->assertSame(['M-UP'], $this->sectionCodes($s, 'upcoming'));
        $this->assertSame(['M-TOL', 'M-NOTHRESH-OVER'], $this->sectionCodes($s, 'overdue_tolerated'));
        $this->assertSame(['M-URG'], $this->sectionCodes($s, 'overdue_urgent'));
    }

    public function test_tolerance_is_configurable(): void
    {
        $this->machine('T-1', -120);

        config(['alerts.overdue_tolerance_hours' => 100]);
        $this->assertSame(['T-1'], $this->sectionCodes(ServiceAlertDigest::build(), 'overdue_urgent'));

        config(['alerts.overdue_tolerance_hours' => 150]);
        $this->assertSame(['T-1'], $this->sectionCodes(ServiceAlertDigest::build(), 'overdue_tolerated'));
    }

    public function test_excludes_na_broken_no_info_inactive_and_null_remaining(): void
    {
        $this->machine('X-NA', -50, ['hourmeter_status' => 'na']);
        $this->machine('X-BROKEN', -50, ['hourmeter_status' => 'broken']);
        $this->machine('X-NOINFO', -50, ['hourmeter_status' => 'no_info']);
        $this->machine('X-INACTIVE', -50, ['status' => 'inactive']);
        $this->machine('X-NULL', 0, ['remaining_hours' => null, 'current_hours' => null]);
        $this->machine('X-REPLACED', -50, ['hourmeter_status' => 'replaced']); // medidor reemplazado = válido

        $s = ServiceAlertDigest::build();

        $this->assertSame([], $s['upcoming']);
        $this->assertSame([], $s['overdue_urgent']);
        $this->assertSame(['X-REPLACED'], $this->sectionCodes($s, 'overdue_tolerated'));
    }

    public function test_does_not_send_when_all_sections_are_empty(): void
    {
        Mail::fake();
        $this->machine('FINE', 400);

        Artisan::call('alerts:scan');

        Mail::assertNothingSent();
    }

    public function test_sends_full_snapshot_every_day_even_without_new_alerts(): void
    {
        Mail::fake();
        $this->machine('SNAP', 50);

        Artisan::call('alerts:scan');
        Artisan::call('alerts:scan'); // 2.º día: ya no hay alertas nuevas, igual sale la foto

        Mail::assertSent(ServiceAlertMail::class, 2);
    }

    public function test_recipients_are_permission_holders_plus_extra_list_without_duplicates(): void
    {
        Mail::fake();
        $this->machine('RCP', 50);

        config(['alerts.digest_extra_recipients' => ['darwin@dpdevelopment.com', 'ADMIN@dp.local', 'no-es-correo']]);

        Artisan::call('alerts:scan');

        Mail::assertSent(ServiceAlertMail::class, 2);
        Mail::assertSent(ServiceAlertMail::class, fn ($m) => $m->hasTo('admin@dp.local'));
        Mail::assertSent(ServiceAlertMail::class, fn ($m) => $m->hasTo('darwin@dpdevelopment.com'));
    }

    public function test_mail_locale_is_the_users_and_extra_recipients_use_digest_locale(): void
    {
        Mail::fake();
        $this->machine('LOC', 50);
        // admin@dp.local es 'en'; Darwin no es usuario -> alerts.digest_locale = es.
        config(['alerts.digest_extra_recipients' => ['darwin@dpdevelopment.com']]);

        Artisan::call('alerts:scan');

        Mail::assertSent(ServiceAlertMail::class, fn ($m) => $m->hasTo('admin@dp.local') && $m->locale === 'en');
        Mail::assertSent(ServiceAlertMail::class, fn ($m) => $m->hasTo('darwin@dpdevelopment.com') && $m->locale === 'es');
    }

    public function test_rendered_mail_has_the_three_sections_and_row_data(): void
    {
        $this->machine('R-UP', 50);
        $this->machine('R-TOL', -30);
        $this->machine('R-URG', -300);

        app()->setLocale('es');
        $html = (new ServiceAlertMail(ServiceAlertDigest::build()))->render();

        $this->assertStringContainsString('Próximas a mantenimiento', $html);
        $this->assertStringContainsString('Vencidas dentro de tolerancia', $html);
        $this->assertStringContainsString('Fuera de tolerancia', $html);
        $this->assertStringContainsString('R-UP', $html);
        $this->assertStringContainsString('-300 h', $html);
        $this->assertStringContainsString('1,000 h', $html);
    }

    public function test_to_option_sends_only_to_that_address_and_does_not_mark_alerts_notified(): void
    {
        Mail::fake();
        $this->machine('TO', 50);
        config(['alerts.digest_extra_recipients' => ['darwin@dpdevelopment.com']]);

        Artisan::call('alerts:scan', ['--to' => 'prueba@example.com']);

        Mail::assertSent(ServiceAlertMail::class, 1);
        Mail::assertSent(ServiceAlertMail::class, fn ($m) => $m->hasTo('prueba@example.com'));
        $this->assertNull(Alert::where('type', 'service')->firstOrFail()->notified_at);
    }

    public function test_dry_option_prints_summary_sends_nothing_and_writes_nothing(): void
    {
        Mail::fake();
        $this->machine('DRY', 50);

        $this->artisan('alerts:scan', ['--dry' => true])
            ->expectsOutputToContain('DRY')
            ->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertSame(0, Alert::count());
    }

    public function test_a_mailer_failure_does_not_abort_the_other_recipients(): void
    {
        $this->machine('FAIL', 50);
        config(['alerts.digest_extra_recipients' => ['darwin@dpdevelopment.com']]);

        Mail::shouldReceive('to')->twice()->andThrow(new \RuntimeException('smtp'));

        $exit = Artisan::call('alerts:scan');

        $this->assertSame(1, $exit); // todos fallaron -> FAILURE visible en el cron
    }

    // ---- Auto-resolución de alertas (bug del motor, lote 2026-11-24) ----

    public function test_engine_resolves_open_service_alert_when_machine_is_back_above_threshold(): void
    {
        $machine = $this->machine('RES', 50);
        ServiceAlertEngine::evaluate($machine);
        $this->assertDatabaseHas('alerts', ['machine_id' => $machine->id, 'status' => 'open']);

        $machine->update(['remaining_hours' => 480]);
        ServiceAlertEngine::evaluate($machine->fresh());

        $this->assertDatabaseHas('alerts', ['machine_id' => $machine->id, 'type' => 'service', 'status' => 'resolved']);
        $this->assertDatabaseMissing('alerts', ['machine_id' => $machine->id, 'status' => 'open']);
        $this->assertSame(1, Alert::count(), 'no se borra ni se duplica');
    }

    public function test_scan_corrects_alerts_created_with_transient_values(): void
    {
        Mail::fake();
        // Alerta nacida con un valor transitorio (-288) y la máquina ya con su valor final (350).
        $machine = $this->machine('TRANS', 350);
        Alert::create([
            'machine_id' => $machine->id, 'type' => 'service', 'title' => 'x', 'message' => 'x',
            'remaining_hours' => -288, 'status' => 'open',
        ]);

        Artisan::call('alerts:scan');

        $this->assertDatabaseHas('alerts', ['machine_id' => $machine->id, 'status' => 'resolved']);
    }

    public function test_scan_does_not_resolve_when_value_is_unknown_or_still_inside_threshold(): void
    {
        Mail::fake();
        $inside = $this->machine('IN', 40);
        $na = $this->machine('NA', 900, ['hourmeter_status' => 'na']);
        foreach ([$inside, $na] as $m) {
            Alert::create([
                'machine_id' => $m->id, 'type' => 'service', 'title' => 'x', 'message' => 'x',
                'remaining_hours' => 10, 'status' => 'open',
            ]);
        }

        Artisan::call('alerts:scan');

        $this->assertDatabaseHas('alerts', ['machine_id' => $inside->id, 'status' => 'open']);
        $this->assertDatabaseHas('alerts', ['machine_id' => $na->id, 'status' => 'open']);
    }

    public function test_acknowledged_alerts_are_left_alone(): void
    {
        Mail::fake();
        $machine = $this->machine('ACK', 480);
        Alert::create([
            'machine_id' => $machine->id, 'type' => 'service', 'title' => 'x', 'message' => 'x',
            'remaining_hours' => 10, 'status' => 'acknowledged',
        ]);

        Artisan::call('alerts:scan');

        $this->assertDatabaseHas('alerts', ['machine_id' => $machine->id, 'status' => 'acknowledged']);
    }

    public function test_users_without_the_digest_permission_do_not_get_the_mail(): void
    {
        Mail::fake();
        $this->machine('NOPERM', 50);

        Artisan::call('alerts:scan');

        $taller = User::where('email', 'taller@dp.local')->firstOrFail();
        Mail::assertNotSent(ServiceAlertMail::class, fn ($m) => $m->hasTo($taller->email));
    }
}
