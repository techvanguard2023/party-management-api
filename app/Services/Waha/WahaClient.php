<?php

namespace App\Services\Waha;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Talks to the WAHA server (https://waha.devlike.pro): one session per linked WhatsApp number.
 * The API key never leaves this server; the panel only ever talks to this API.
 */
class WahaClient
{
    public function __construct(
        private readonly string $url,
        private readonly ?string $apiKey,
        private readonly ?string $webhookUrl = null,
        private readonly ?string $webhookSecret = null,
    ) {}

    public static function fromConfig(): self
    {
        $secret = config('services.waha.webhook_secret');

        return new self(
            (string) config('services.waha.url'),
            config('services.waha.api_key'),
            $secret ? rtrim((string) config('app.url'), '/').'/api/v1/webhooks/waha' : null,
            $secret ?: null,
        );
    }

    public function configured(): bool
    {
        return $this->url !== '';
    }

    /**
     * Creates the session and starts it, so it goes straight to showing a QR code.
     *
     * @return array<string, mixed>
     */
    public function createSession(string $session): array
    {
        $config = [];
        if ($this->webhookUrl) {
            $config['webhooks'] = [[
                'url' => $this->webhookUrl,
                'events' => ['message.ack', 'session.status'],
                'hmac' => ['key' => $this->webhookSecret],
            ]];
        }

        return $this->send('post', '/api/sessions', array_filter([
            'name' => $session,
            'start' => true,
            'config' => $config ?: null,
        ]))->json() ?? [];
    }

    /**
     * @return array<string, mixed>
     */
    public function session(string $session): array
    {
        return $this->send('get', "/api/sessions/{$session}")->json() ?? [];
    }

    public function start(string $session): void
    {
        $this->send('post', "/api/sessions/{$session}/start");
    }

    /**
     * Unlinks the phone and stops the session; starting it again asks for a new QR code.
     */
    public function logout(string $session): void
    {
        $this->send('post', "/api/sessions/{$session}/logout");

        try {
            $this->send('post', "/api/sessions/{$session}/stop");
        } catch (WahaException) {
            // Some WAHA versions already stop the session on logout
        }
    }

    public function delete(string $session): void
    {
        $this->send('delete', "/api/sessions/{$session}", allowMissing: true);
    }

    /**
     * The QR code to scan in WhatsApp > Linked devices, as a data: URL.
     */
    public function qr(string $session): string
    {
        $response = $this->send('get', "/api/{$session}/auth/qr", ['format' => 'image']);
        $mimetype = $response->json('mimetype') ?? 'image/png';
        $data = $response->json('data') ?? base64_encode($response->body());

        return "data:{$mimetype};base64,{$data}";
    }

    /**
     * The chat id WhatsApp knows this number by, or null when it has no WhatsApp.
     * Asking WhatsApp also fixes Brazilian numbers with or without the extra 9.
     */
    public function chatIdFor(string $session, string $phone): ?string
    {
        $result = $this->send('get', '/api/contacts/check-exists', ['phone' => $phone, 'session' => $session])->json();

        return ($result['numberExists'] ?? false) ? ($result['chatId'] ?? "{$phone}@c.us") : null;
    }

    /**
     * @return string|null the id of the sent message, which delivery reports refer to
     */
    public function sendText(string $session, string $chatId, string $text): ?string
    {
        $response = $this->send('post', '/api/sendText', [
            'session' => $session,
            'chatId' => $chatId,
            'text' => $text,
        ]);

        return self::messageId($response->json());
    }

    /**
     * @return string|null the id of the sent message, which delivery reports refer to
     */
    public function sendFile(string $session, string $chatId, string $filename, string $contents, string $caption): ?string
    {
        $response = $this->send('post', '/api/sendFile', [
            'session' => $session,
            'chatId' => $chatId,
            'file' => [
                'mimetype' => 'application/pdf',
                'filename' => $filename,
                'data' => base64_encode($contents),
            ],
            'caption' => $caption,
        ]);

        return self::messageId($response->json());
    }

    /**
     * The short message id from a send response or a report's "true_5511…@c.us_3EB0…" id.
     * Engines shape the response differently; the last part is the same in all of them.
     */
    public static function messageId(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value['id']['_serialized'] ?? $value['id']['id'] ?? $value['key']['id']
                ?? (is_string($value['id'] ?? null) ? $value['id'] : null);
        }
        if (! is_string($value) || $value === '') {
            return null;
        }

        $parts = explode('_', $value);

        return end($parts) ?: null;
    }

    private function http(): PendingRequest
    {
        if (! $this->configured()) {
            throw new WahaException('O servidor do WhatsApp (WAHA) não está configurado na API. Defina WAHA_URL e WAHA_API_KEY.');
        }

        return Http::baseUrl($this->url)
            ->acceptJson()
            ->withHeaders(array_filter(['X-Api-Key' => $this->apiKey]))
            ->timeout(60)
            ->connectTimeout(10);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(string $method, string $path, array $data = [], bool $allowMissing = false): Response
    {
        try {
            $response = $this->http()->{$method}($path, $data);
        } catch (ConnectionException) {
            throw new WahaException('Não foi possível falar com o servidor do WhatsApp (WAHA). Tente de novo em instantes.');
        }

        if ($response->successful() || ($allowMissing && $response->status() === 404)) {
            return $response;
        }

        $detail = $response->json('message') ?? $response->json('error') ?? null;
        $detail = is_array($detail) ? implode(' ', $detail) : $detail;

        throw new WahaException(code: $response->status(), message: match ($response->status()) {
            401, 403 => 'O servidor do WhatsApp recusou a chave de acesso (WAHA_API_KEY).',
            404 => 'Essa conexão não existe mais no servidor do WhatsApp.',
            422 => 'O servidor do WhatsApp recusou o pedido'.($detail ? ": {$detail}" : '.'),
            default => 'O servidor do WhatsApp respondeu com erro '.$response->status().($detail ? ": {$detail}" : '.'),
        });
    }
}
