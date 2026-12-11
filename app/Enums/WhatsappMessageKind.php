<?php

namespace App\Enums;

/**
 * What the parents sent: the pass as a PDF, a reminder of the party, or a nudge to confirm.
 */
enum WhatsappMessageKind: string
{
    case Pass = 'pass';
    case Reminder = 'reminder';
    case Confirm = 'confirm';
}
