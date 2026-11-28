<?php

namespace Tests\Feature\Invoices;

use App\Filament\Resources\InvoiceSubmissionResource;
use App\Filament\Resources\InvoiceSubmissionResource\Pages\ListInvoiceSubmissions;
use App\Livewire\Field\InvoiceForm;
use App\Mail\InvoiceSubmittedMail;
use App\Models\InvoiceSubmission;
use App\Models\InvoiceSubmissionFile;
use App\Models\Location;
use App\Models\Machine;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderAttachment;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InvoiceSubmissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
    }

    protected function machine(string $code = 'INV-001'): Machine
    {
        $location = Location::create(['name' => 'Yard '.$code, 'slug' => 'yard-'.strtolower($code).'-'.uniqid()]);

        return Machine::create([
            'id_code' => $code,
            'status' => 'active',
            'current_location_id' => $location->id,
            'current_hours' => 100,
            'last_service_hours' => 50,
            'last_service_date' => '2026-01-01',
            'service_interval_hours' => 500,
            'remaining_hours' => 450,
        ]);
    }

    protected function user(string $email): User
    {
        return User::where('email', $email)->firstOrFail();
    }

    protected function submission(Machine $machine, array $overrides = [], int $files = 2): InvoiceSubmission
    {
        $submission = InvoiceSubmission::create($overrides + [
            'machine_id' => $machine->id,
            'submitted_by' => $this->user('campo@dp.local')->id,
            'invoice_date' => '2026-11-20',
            'vendor' => 'Ferreteria Lima',
            'total' => 123.45,
            'note' => 'Filtros y aceite',
            'status' => 'pending',
        ]);

        for ($i = 1; $i <= $files; $i++) {
            $path = "invoice-submissions/{$submission->id}/f{$i}.jpg";
            Storage::disk('local')->put($path, 'img-bytes-'.$i);
            $submission->files()->create([
                'path' => $path, 'original_name' => "foto{$i}.jpg", 'mime' => 'image/jpeg', 'size' => 10,
            ]);
        }

        return $submission;
    }

    public function test_permission_matrix_for_the_new_permissions(): void
    {
        foreach (['administrador', 'taller', 'personal_mantenimiento'] as $role) {
            $this->assertTrue(\Spatie\Permission\Models\Role::findByName($role)->hasPermissionTo('submit_invoice'), $role);
        }
        foreach (['foreman', 'operador_cisterna', 'gerencia', 'responsable_mantenimiento'] as $role) {
            $this->assertFalse(\Spatie\Permission\Models\Role::findByName($role)->hasPermissionTo('submit_invoice'), $role);
        }

        $this->assertSame(
            ['administrador'],
            \Spatie\Permission\Models\Role::all()->filter(fn ($r) => $r->hasPermissionTo('receive_invoice_submissions'))->pluck('name')->all()
        );
    }

    public function test_mechanic_uploads_two_photos_and_admins_get_the_email(): void
    {
        Mail::fake();
        $machine = $this->machine();
        $mechanic = $this->user('campo@dp.local');
        $admin = $this->user('admin@dp.local');

        Livewire::actingAs($mechanic)
            ->test(InvoiceForm::class)
            ->call('selectMachine', $machine->id)
            ->set('newFiles', [
                UploadedFile::fake()->image('a.jpg', 200, 200),
                UploadedFile::fake()->image('b.png', 200, 200),
            ])
            ->set('invoiceDate', '2026-11-25')
            ->set('total', '250.50')
            ->set('vendor', 'Repuestos SAC')
            ->set('note', 'Cambio de filtros')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('submitted', true);

        $this->assertDatabaseHas('invoice_submissions', [
            'machine_id' => $machine->id,
            'submitted_by' => $mechanic->id,
            'vendor' => 'Repuestos SAC',
            'total' => 250.5,
            'note' => 'Cambio de filtros',
            'status' => 'pending',
        ]);

        $submission = InvoiceSubmission::firstOrFail();
        $this->assertSame(2, $submission->files()->count());

        foreach ($submission->files as $file) {
            $this->assertTrue(Storage::disk('local')->exists($file->path), 'archivo en disco privado');
            $this->assertStringStartsWith('invoice-submissions/'.$submission->id.'/', $file->path);
        }

        Mail::assertSent(InvoiceSubmittedMail::class, fn ($mail) => $mail->hasTo($admin->email) && $mail->attachFiles === true);
        Mail::assertNotSent(InvoiceSubmittedMail::class, fn ($mail) => $mail->hasTo($mechanic->email));

        // Campanita del administrador.
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'notifiable_type' => User::class,
        ]);
        $this->assertSame('invoice.submitted', $admin->notifications()->first()->data['event']);
    }

    public function test_a_failing_mailer_does_not_lose_the_submission(): void
    {
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('smtp caido'));

        $machine = $this->machine();

        Livewire::actingAs($this->user('campo@dp.local'))
            ->test(InvoiceForm::class)
            ->call('selectMachine', $machine->id)
            ->set('newFiles', [UploadedFile::fake()->image('a.jpg')])
            ->call('save')
            ->assertSet('submitted', true);

        $this->assertDatabaseCount('invoice_submissions', 1);
        $this->assertDatabaseCount('invoice_submission_files', 1);
    }

    public function test_extra_recipients_from_config_also_get_the_email_without_duplicates(): void
    {
        Mail::fake();
        $admin = $this->user('admin@dp.local');
        config(['alerts.invoice_extra_recipients' => ['extra@example.com', strtoupper($admin->email)]]);
        $submission = $this->submission($this->machine(), [], 1);

        app(\App\Services\InvoiceSubmissionNotifier::class)->notify($submission->fresh());

        Mail::assertSent(InvoiceSubmittedMail::class, fn ($mail) => $mail->hasTo('extra@example.com'));
        Mail::assertSent(InvoiceSubmittedMail::class, fn ($mail) => $mail->hasTo($admin->email));
        Mail::assertSent(InvoiceSubmittedMail::class, 2);
    }

    public function test_big_attachments_are_not_attached_only_linked(): void
    {
        Mail::fake();
        $machine = $this->machine();
        $submission = $this->submission($machine, [], 1);
        $submission->files()->update(['size' => 16 * 1024 * 1024]);

        app(\App\Services\InvoiceSubmissionNotifier::class)->notify($submission->fresh());

        Mail::assertSent(InvoiceSubmittedMail::class, fn ($mail) => $mail->attachFiles === false);
    }

    public function test_users_without_the_permission_get_403(): void
    {
        foreach (['foreman@dp.local', 'combustible@dp.local', 'gerencia@dp.local', 'responsable@dp.local'] as $email) {
            Livewire::actingAs($this->user($email))->test(InvoiceForm::class)->assertForbidden();
        }

        $this->actingAs($this->user('foreman@dp.local'))->get(route('field.invoice'))->assertForbidden();
        $this->actingAs($this->user('campo@dp.local'))->get(route('field.invoice'))->assertOk();
    }

    public function test_home_shows_the_button_only_with_the_permission(): void
    {
        $this->actingAs($this->user('campo@dp.local'))->get(route('field.home'))->assertSee(route('field.invoice'));
        $this->actingAs($this->user('foreman@dp.local'))->get(route('field.home'))->assertDontSee(route('field.invoice'));
    }

    public function test_validations_reject_missing_photo_big_file_and_negative_total(): void
    {
        Mail::fake();
        $machine = $this->machine();

        // Sin foto.
        Livewire::actingAs($this->user('campo@dp.local'))
            ->test(InvoiceForm::class)
            ->call('selectMachine', $machine->id)
            ->call('save')
            ->assertHasErrors(['files']);

        // Archivo de 10 MB + 1 KB: no entra a la lista.
        Livewire::actingAs($this->user('campo@dp.local'))
            ->test(InvoiceForm::class)
            ->call('selectMachine', $machine->id)
            ->set('newFiles', [UploadedFile::fake()->create('grande.pdf', 10241, 'application/pdf')])
            ->assertSet('files', [])
            ->assertHasErrors(['files'])
            ->call('save')
            ->assertHasErrors(['files']);

        // Tipo no permitido.
        Livewire::actingAs($this->user('campo@dp.local'))
            ->test(InvoiceForm::class)
            ->call('selectMachine', $machine->id)
            ->set('newFiles', [UploadedFile::fake()->create('virus.php', 5, 'application/x-php')])
            ->assertSet('files', [])
            ->assertHasErrors(['files']);

        // Total negativo, sin máquina, fecha futura.
        Livewire::actingAs($this->user('campo@dp.local'))
            ->test(InvoiceForm::class)
            ->set('newFiles', [UploadedFile::fake()->image('a.jpg')])
            ->set('total', '-5')
            ->set('invoiceDate', now()->addDays(3)->toDateString())
            ->call('save')
            ->assertHasErrors(['total', 'machineId', 'invoiceDate'])
            ->assertSet('submitted', false);

        $this->assertDatabaseCount('invoice_submissions', 0);
        Mail::assertNothingSent();
    }

    public function test_more_than_ten_files_are_rejected(): void
    {
        $machine = $this->machine();

        $component = Livewire::actingAs($this->user('campo@dp.local'))
            ->test(InvoiceForm::class)
            ->call('selectMachine', $machine->id)
            ->set('newFiles', array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg"), range(1, 10)))
            ->assertCount('files', 10)
            ->set('newFiles', [UploadedFile::fake()->image('extra.jpg')])
            ->assertCount('files', 10)
            ->assertHasErrors(['files']);

        $component->call('save')->assertSet('submitted', true);
        $this->assertSame(10, InvoiceSubmissionFile::count());
    }

    public function test_machine_search_includes_every_active_machine_but_not_inactive_ones(): void
    {
        $this->machine('TALLER');
        $this->machine('EM-001');
        $inactive = $this->machine('EM-999');
        $inactive->update(['status' => 'inactive']);

        $component = Livewire::actingAs($this->user('campo@dp.local'))->test(InvoiceForm::class);

        $component->set('search', 'TALLER');
        $this->assertSame(['TALLER'], array_column($component->get('machineResults'), 'id_code'));

        $component->set('search', 'EM-');
        $this->assertSame(['EM-001'], array_column($component->get('machineResults'), 'id_code'));
    }

    public function test_admin_converts_a_submission_into_a_completed_work_order_without_touching_last_service(): void
    {
        $machine = $this->machine();
        $submission = $this->submission($machine);
        $admin = $this->user('admin@dp.local');

        Livewire::actingAs($admin)
            ->test(ListInvoiceSubmissions::class)
            ->callTableAction('convert', $submission, data: ['type' => 'corrective'])
            ->assertHasNoTableActionErrors();

        $submission->refresh();
        $this->assertSame('processed', $submission->status);
        $this->assertNotNull($submission->work_order_id);
        $this->assertSame($admin->id, $submission->processed_by);
        $this->assertNotNull($submission->processed_at);

        $wo = WorkOrder::findOrFail($submission->work_order_id);
        $this->assertSame($machine->id, $wo->machine_id);
        $this->assertSame('corrective', $wo->type);
        $this->assertSame('completed', $wo->status);
        $this->assertSame('2026-11-20', $wo->opened_at->toDateString());
        $this->assertSame('2026-11-20', $wo->completed_at->toDateString());
        $this->assertStringContainsString('Invoice uploaded by', $wo->description);
        $this->assertStringContainsString('Vendor: Ferreteria Lima', $wo->description);
        $this->assertStringContainsString('Total: 123.45', $wo->description);
        $this->assertStringContainsString('Note: Filtros y aceite', $wo->description);

        $attachments = WorkOrderAttachment::where('work_order_id', $wo->id)->get();
        $this->assertCount(2, $attachments);
        foreach ($attachments as $attachment) {
            $this->assertSame('invoice', $attachment->type);
            $this->assertTrue(Storage::disk('local')->exists($attachment->path));
        }

        // Efectos sobre la máquina: ninguno (last_service intacto).
        $machine->refresh();
        $this->assertSame(50, $machine->last_service_hours);
        $this->assertSame('2026-01-01', $machine->last_service_date->toDateString());
        $this->assertSame(450, $machine->remaining_hours);

        // Una segunda conversión no crea otra OT.
        Livewire::actingAs($admin)
            ->test(ListInvoiceSubmissions::class)
            ->assertTableActionHidden('convert', $submission);
        $this->assertSame(1, WorkOrder::count());
    }

    public function test_conversion_is_all_or_nothing_when_a_file_is_missing_on_disk(): void
    {
        $machine = $this->machine();
        $submission = $this->submission($machine);
        Storage::disk('local')->delete($submission->files()->first()->path);

        try {
            InvoiceSubmissionResource::convertToWorkOrder($submission, 'corrective', $this->user('admin@dp.local'));
            $this->fail('debia lanzar');
        } catch (\RuntimeException $e) {
            // esperado
        }

        $this->assertSame('pending', $submission->fresh()->status);
        $this->assertSame(0, WorkOrder::count());
        $this->assertSame(0, WorkOrderAttachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles('work-order-attachments'));
    }

    public function test_admin_discards_a_submission_with_a_reason(): void
    {
        $submission = $this->submission($this->machine());
        $admin = $this->user('admin@dp.local');

        Livewire::actingAs($admin)
            ->test(ListInvoiceSubmissions::class)
            ->callTableAction('discard', $submission, data: ['reason' => 'Duplicada'])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('invoice_submissions', [
            'id' => $submission->id,
            'status' => 'discarded',
            'discard_reason' => 'Duplicada',
            'processed_by' => $admin->id,
            'work_order_id' => null,
        ]);
    }

    public function test_discard_requires_a_reason(): void
    {
        $submission = $this->submission($this->machine());

        Livewire::actingAs($this->user('admin@dp.local'))
            ->test(ListInvoiceSubmissions::class)
            ->callTableAction('discard', $submission, data: ['reason' => ''])
            ->assertHasTableActionErrors(['reason' => 'required']);

        $this->assertSame('pending', $submission->fresh()->status);
    }

    public function test_users_without_permission_do_not_see_the_resource_nor_download_files(): void
    {
        $submission = $this->submission($this->machine());
        $file = $submission->files()->first();

        foreach (['campo@dp.local', 'taller@dp.local', 'gerencia@dp.local', 'foreman@dp.local'] as $email) {
            $user = $this->user($email);
            $this->actingAs($user);

            $this->assertFalse(InvoiceSubmissionResource::canViewAny(), $email);
            $this->assertNull(InvoiceSubmissionResource::getNavigationBadge(), $email);
            $this->get(route('invoice-files.download', $file))->assertForbidden();
        }

        // Invitado: a login.
        auth()->logout();
        $this->get(route('invoice-files.download', $file))->assertRedirect(route('login'));

        // Con permiso, el archivo se sirve.
        $this->actingAs($this->user('admin@dp.local'))
            ->get(route('invoice-files.download', $file))
            ->assertOk();

        $this->assertTrue(InvoiceSubmissionResource::canViewAny());
        $this->assertSame('1', InvoiceSubmissionResource::getNavigationBadge());
    }

    public function test_responsable_can_see_and_convert_but_not_discard(): void
    {
        $submission = $this->submission($this->machine());
        $responsable = $this->user('responsable@dp.local');

        $this->actingAs($responsable);
        $this->assertTrue(InvoiceSubmissionResource::canViewAny());
        $this->assertTrue(InvoiceSubmissionResource::canConvert());
        $this->assertFalse(InvoiceSubmissionResource::canDiscard());

        Livewire::actingAs($responsable)
            ->test(ListInvoiceSubmissions::class)
            ->assertTableActionHidden('discard', $submission)
            ->assertTableActionVisible('convert', $submission);
    }

    public function test_resource_has_no_generic_write_surface(): void
    {
        $this->actingAs($this->user('admin@dp.local'));
        $submission = $this->submission($this->machine());

        $this->assertFalse(InvoiceSubmissionResource::canCreate());
        $this->assertFalse(InvoiceSubmissionResource::canEdit($submission));
        $this->assertFalse(InvoiceSubmissionResource::canDelete($submission));
        $this->assertFalse(InvoiceSubmissionResource::canDeleteAny());
    }

    public function test_view_page_renders_for_admin(): void
    {
        $submission = $this->submission($this->machine());

        $this->actingAs($this->user('admin@dp.local'))
            ->get(InvoiceSubmissionResource::getUrl('view', ['record' => $submission]))
            ->assertOk()
            ->assertSee(route('invoice-files.download', $submission->files()->first()), false);

    }

    public function test_view_page_is_forbidden_without_permission(): void
    {
        $submission = $this->submission($this->machine());

        $this->actingAs($this->user('taller@dp.local'))
            ->get(InvoiceSubmissionResource::getUrl('view', ['record' => $submission]))
            ->assertForbidden();
    }

    public function test_deleting_a_submission_removes_its_files_from_disk(): void
    {
        $submission = $this->submission($this->machine());
        $paths = $submission->files->pluck('path')->all();

        $submission->delete();

        foreach ($paths as $path) {
            $this->assertFalse(Storage::disk('local')->exists($path));
        }
    }
}
