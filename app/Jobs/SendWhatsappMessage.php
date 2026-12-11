<?php

namespace App\Jobs;

use App\Enums\WhatsappMessageStatus;
use App\Models\WhatsappMessage;
use App\Services\Waha\WahaClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sends one message from the parents' WhatsApp. Runs once: a failure is recorded on the
 * message with its reason, and the parents resend it from the panel.
 */
class SendWhatsappMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public string $messageId) {}

    /**
     * Queues the message after the ones already waiting on the same number, a few seconds
     * apart (with some variation), so a batch does not look like spam to WhatsApp.
     */
    public static function schedule(WhatsappMessage $message): void
    {
        $interval = max(1, (int) config('services.waha.send_interval'));
        $key = "whatsapp:next-send:{$message->whatsapp_connection_id}";

        $at = Cache::lock("{$key}:lock", 5)->block(5, function () use ($key, $interval) {
            $next = Cache::get($key);
            $at = $next && now()->lt($next) ? now()->parse($next) : now();
            Cache::put($key, $at->copy()->addSeconds($interval + random_int(0, intdiv($interval, 2)))->toIso8601String(), 86400);

            return $at;
        });

        $message->update(['scheduled_at' => $at]);

        // The database queue, whatever QUEUE_CONNECTION says: "sync" would ignore the spacing
        self::dispatch($message->id)->onConnection('database')->delay($at);
    }

    public function handle(WahaClient $waha): void
    {
        $message = WhatsappMessage::with('connection')->find($this->messageId);
        if (! $message || $message->status !== WhatsappMessageStatus::Queued) {
            return;
        }

        $message->update(['status' => WhatsappMessageStatus::Sending]);

        try {
            $this->deliver($message, $waha);
        } catch (Throwable $e) {
            report($e);
            $message->fail($e->getMessage() ?: 'Erro inesperado ao enviar.');
        }
    }

    private function deliver(WhatsappMessage $message, WahaClient $waha): void
    {
        $connection = $message->connection;
        if (! $connection) {
            $message->fail('A conexão do WhatsApp usada neste envio foi excluída.');

            return;
        }

        $connection->syncFrom($waha->session($connection->session));
        if (! $connection->isWorking()) {
            $message->fail("O WhatsApp \"{$connection->name}\" não está conectado (".self::statusLabel($connection->status).').');

            return;
        }

        $chatId = $waha->chatIdFor($connection->session, $message->phone);
        if (! $chatId) {
            $message->fail('Este número não tem WhatsApp.');

            return;
        }
        $message->update(['chat_id' => $chatId]);

        if ($message->attachment_path) {
            $disk = Storage::disk('local');
            if (! $disk->exists($message->attachment_path)) {
                $message->fail('O PDF do passe não está mais no servidor. Envie o passe de novo pelo painel.');

                return;
            }

            $id = $waha->sendFile(
                $connection->session,
                $chatId,
                'passe-vip-'.(Str::slug($message->recipient_name) ?: 'convidado').'.pdf',
                $disk->get($message->attachment_path),
                $message->body,
            );
        } else {
            $id = $waha->sendText($connection->session, $chatId, $message->body);
        }

        $message->forceFill(['waha_message_id' => $id])->advanceTo(WhatsappMessageStatus::Sent);
    }

    private static function statusLabel(string $status): string
    {
        return match ($status) {
            'SCAN_QR_CODE' => 'aguardando leitura do QR Code',
            'STARTING' => 'iniciando',
            'STOPPED' => 'desconectado',
            'FAILED' => 'com falha',
            default => strtolower($status),
        };
    }
}
