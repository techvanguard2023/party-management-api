<?php

namespace App\Models;

use App\Enums\WhatsappMessageKind;
use App\Enums\WhatsappMessageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'whatsapp_connection_id',
    'rsvp_id',
    'kind',
    'recipient_name',
    'phone',
    'chat_id',
    'body',
    'attachment_path',
    'status',
    'error',
    'waha_message_id',
    'scheduled_at',
    'sent_at',
    'delivered_at',
    'read_at',
])]
class WhatsappMessage extends Model
{
    use HasUlids;

    protected static function booted(): void
    {
        // The pass PDF is kept only for as long as its message exists
        static::deleted(function (WhatsappMessage $message) {
            if ($message->attachment_path) {
                Storage::disk('local')->delete($message->attachment_path);
            }
        });
    }

    /**
     * @return BelongsTo<WhatsappConnection, $this>
     */
    public function connection(): BelongsTo
    {
        return $this->belongsTo(WhatsappConnection::class, 'whatsapp_connection_id');
    }

    /**
     * @return BelongsTo<Rsvp, $this>
     */
    public function rsvp(): BelongsTo
    {
        return $this->belongsTo(Rsvp::class);
    }

    public function fail(string $reason): void
    {
        $this->update(['status' => WhatsappMessageStatus::Failed, 'error' => mb_substr($reason, 0, 500)]);
    }

    /**
     * Applies a delivery report, never moving the message backwards.
     */
    public function advanceTo(WhatsappMessageStatus $status): void
    {
        // A good report after a failure means it did go out after all
        $wasFailed = $this->status === WhatsappMessageStatus::Failed;
        if (! $wasFailed && $status !== WhatsappMessageStatus::Failed && $status->rank() <= $this->status->rank()) {
            return;
        }

        $now = now();
        $this->status = $status;
        if ($status === WhatsappMessageStatus::Failed) {
            $this->error ??= 'O WhatsApp não conseguiu entregar a mensagem.';
        } else {
            $this->error = null;
            $this->sent_at ??= $now;
            if ($status->rank() >= WhatsappMessageStatus::Delivered->rank()) {
                $this->delivered_at ??= $now;
            }
            if ($status === WhatsappMessageStatus::Read) {
                $this->read_at ??= $now;
            }
        }
        $this->save();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => WhatsappMessageKind::class,
            'status' => WhatsappMessageStatus::class,
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'read_at' => 'datetime',
        ];
    }
}
