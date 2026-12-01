<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\MessageConverter;

/**
 * Envía correo por Microsoft Graph (sendMail en formato MIME) con credenciales
 * de aplicación (client_credentials) del tenant de DP.
 *
 * Por qué: el hosting (GoDaddy) bloquea todo SMTP saliente; solo sale HTTPS.
 * TI de DP habilitó Mail.Send restringido al buzón no-reply@dpdevelopment.com.
 *
 * Límite de Graph: el cuerpo MIME en base64 debe pesar < 4 MB, por eso los
 * adjuntos grandes se omiten antes (ver config mail.max_attachment_bytes).
 */
class MicrosoftGraphTransport extends AbstractTransport
{
    public function __construct(
        private string $tenantId,
        private string $clientId,
        private string $clientSecret,
        private string $sender,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email = MessageConverter::toEmail($message->getOriginalMessage());

        // Bcc no viaja en las cabeceras MIME: Graph lo leería de ahí, así que
        // se envía un mensaje aparte por cada destinatario oculto.
        $bcc = $email->getBcc();
        $email->bcc();

        $this->post($email->toString());

        foreach ($bcc as $address) {
            $copy = clone $email;
            $copy->to($address)->cc();
            $this->post($copy->toString());
        }
    }

    private function post(string $mime): void
    {
        $response = Http::withToken($this->token())
            ->withBody(base64_encode($mime), 'text/plain')
            ->timeout(30)
            ->post('https://graph.microsoft.com/v1.0/users/'.rawurlencode($this->sender).'/sendMail');

        if ($response->status() === 401) {
            Cache::forget($this->cacheKey());
        }

        if ($response->status() !== 202) {
            throw new RuntimeException('Microsoft Graph sendMail HTTP '.$response->status().': '.mb_substr($response->body(), 0, 500));
        }
    }

    private function token(): string
    {
        return Cache::remember($this->cacheKey(), now()->addMinutes(50), function () {
            $response = Http::asForm()->timeout(20)->post(
                "https://login.microsoftonline.com/{$this->tenantId}/oauth2/v2.0/token",
                [
                    'client_id' => $this->clientId,
                    'client_secret' => $this->clientSecret,
                    'scope' => 'https://graph.microsoft.com/.default',
                    'grant_type' => 'client_credentials',
                ]
            );

            $token = $response->json('access_token');

            if (! $response->successful() || ! is_string($token)) {
                throw new RuntimeException('Microsoft Graph token HTTP '.$response->status().': '.($response->json('error_description') ?? mb_substr($response->body(), 0, 300)));
            }

            return $token;
        });
    }

    private function cacheKey(): string
    {
        return 'msgraph_mail_token_'.md5($this->tenantId.'|'.$this->clientId);
    }

    public function __toString(): string
    {
        return 'microsoft-graph://'.$this->sender;
    }
}
