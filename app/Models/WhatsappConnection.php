<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One of the parents' WhatsApp numbers, linked as a session on the WAHA server.
 * The status is WAHA's: STOPPED, STARTING, SCAN_QR_CODE, WORKING or FAILED.
 */
#[Fillable(['name', 'session', 'status', 'phone', 'push_name'])]
class WhatsappConnection extends Model
{
    public const WORKING = 'WORKING';

    /**
     * Set for this request only, when WAHA could not be asked for the current status.
     */
    public bool $unreachable = false;

    /**
     * @return HasMany<WhatsappMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(WhatsappMessage::class);
    }

    public function isWorking(): bool
    {
        return $this->status === self::WORKING;
    }

    /**
     * Keeps what WAHA says about the session: its status and, once linked, the number.
     *
     * @param  array<string, mixed>  $info
     */
    public function syncFrom(array $info): void
    {
        $me = $info['me'] ?? null;

        $this->status = (string) ($info['status'] ?? $this->status);
        if (is_array($me)) {
            $this->phone = isset($me['id']) ? preg_replace('/@.*$/', '', (string) $me['id']) : $this->phone;
            $this->push_name = $me['pushName'] ?? $this->push_name;
        } elseif ($this->status !== self::WORKING) {
            $this->phone = null;
            $this->push_name = null;
        }
        $this->save();
    }
}
