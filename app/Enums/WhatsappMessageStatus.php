<?php

namespace App\Enums;

/**
 * Where a message is: waiting in the queue, on its way, at WhatsApp's server, on the guest's
 * phone, read, or failed (with the reason kept on the message).
 */
enum WhatsappMessageStatus: string
{
    case Queued = 'queued';
    case Sending = 'sending';
    case Sent = 'sent';
    case Delivered = 'delivered';
    case Read = 'read';
    case Failed = 'failed';

    /**
     * Delivery reports only move a message forward: a late "sent" never undoes "read".
     */
    public function rank(): int
    {
        return match ($this) {
            self::Queued => 0,
            self::Sending => 1,
            self::Sent => 2,
            self::Delivered => 3,
            self::Read => 4,
            self::Failed => -1,
        };
    }
}
