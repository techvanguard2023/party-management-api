<?php

namespace App\Http\Controllers;

use App\Enums\WhatsappMessageStatus;
use App\Models\WhatsappConnection;
use App\Models\WhatsappMessage;
use App\Services\Waha\WahaClient;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * WAHA posts here when a message reaches the guest's phone or is read, and when a session
 * connects or drops. Every call is signed with WAHA_WEBHOOK_SECRET (HMAC-SHA512).
 */
class WahaWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $secret = (string) config('services.waha.webhook_secret');
        $signature = (string) $request->header('X-Webhook-Hmac');

        if ($secret === '' || ! hash_equals(hash_hmac('sha512', $request->getContent(), $secret), $signature)) {
            abort(403);
        }

        $payload = (array) $request->input('payload', []);

        match ($request->input('event')) {
            'message.ack' => $this->ack($payload),
            'session.status' => $this->sessionStatus((string) $request->input('session'), $payload),
            default => null,
        };

        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ack(array $payload): void
    {
        $id = WahaClient::messageId($payload['id'] ?? null);
        $status = match ((int) ($payload['ack'] ?? 0)) {
            -1 => WhatsappMessageStatus::Failed,
            1 => WhatsappMessageStatus::Sent,
            2 => WhatsappMessageStatus::Delivered,
            3, 4 => WhatsappMessageStatus::Read,
            default => null,
        };

        if ($id && $status) {
            WhatsappMessage::query()->where('waha_message_id', $id)->get()->each->advanceTo($status);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sessionStatus(string $session, array $payload): void
    {
        if (isset($payload['status'])) {
            WhatsappConnection::query()->where('session', $session)->first()?->syncFrom($payload);
        }
    }
}
