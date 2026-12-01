<?php

namespace Tests\Feature\Mail;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MicrosoftGraphTransportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'mail.default' => 'microsoft-graph',
            'mail.from.address' => 'no-reply@dpdevelopment.com',
            'mail.mailers.microsoft-graph.tenant_id' => 'tenant-x',
            'mail.mailers.microsoft-graph.client_id' => 'client-x',
            'mail.mailers.microsoft-graph.client_secret' => 'secret-x',
            'mail.mailers.microsoft-graph.sender' => 'no-reply@dpdevelopment.com',
        ]);
        Cache::flush();
    }

    public function test_sends_mime_to_graph_as_the_configured_mailbox_and_reuses_the_token(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-123', 'expires_in' => 3599]),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);

        Mail::raw('Hola Darwin', fn ($m) => $m->to('darwin@example.com')->subject('Prueba 1'));
        Mail::raw('Segundo', fn ($m) => $m->to('darwin@example.com')->subject('Prueba 2'));

        $tokenCalls = Http::recorded(fn (Request $r) => str_contains($r->url(), 'login.microsoftonline.com/tenant-x/'));
        $this->assertCount(1, $tokenCalls, 'El token debe cachearse entre envíos.');

        $sends = Http::recorded(fn (Request $r) => str_contains($r->url(), 'graph.microsoft.com'))->values();
        $this->assertCount(2, $sends);

        [$request] = $sends[0];
        $this->assertSame('https://graph.microsoft.com/v1.0/users/no-reply%40dpdevelopment.com/sendMail', $request->url());
        $this->assertSame('Bearer tok-123', $request->header('Authorization')[0]);
        $this->assertStringStartsWith('text/plain', $request->header('Content-Type')[0]);

        $mime = base64_decode($request->body(), true);
        $this->assertNotFalse($mime);
        $this->assertStringContainsString('To: darwin@example.com', $mime);
        $this->assertStringContainsString('Subject: Prueba 1', $mime);
        $this->assertStringContainsString('Hola Darwin', $mime);
    }

    public function test_a_graph_error_surfaces_as_an_exception(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-123']),
            'graph.microsoft.com/*' => Http::response(['error' => ['code' => 'ErrorAccessDenied']], 403),
        ]);

        $this->expectExceptionMessage('Microsoft Graph sendMail HTTP 403');

        Mail::raw('x', fn ($m) => $m->to('darwin@example.com')->subject('x'));
    }

    public function test_bcc_is_sent_as_a_separate_message_and_not_exposed_in_headers(): void
    {
        Http::fake([
            'login.microsoftonline.com/*' => Http::response(['access_token' => 'tok-123']),
            'graph.microsoft.com/*' => Http::response('', 202),
        ]);

        Mail::raw('x', fn ($m) => $m->to('a@example.com')->bcc('oculto@example.com')->subject('x'));

        $mimes = Http::recorded(fn (Request $r) => str_contains($r->url(), 'graph.microsoft.com'))->values()
            ->map(fn ($pair) => base64_decode($pair[0]->body()))->values();

        $this->assertCount(2, $mimes);
        $this->assertStringNotContainsString('oculto@example.com', $mimes[0]);
        $this->assertStringContainsString('To: oculto@example.com', $mimes[1]);
    }
}
