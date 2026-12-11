<?php

namespace App\Http\Resources;

use App\Models\WhatsappMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WhatsappMessage
 */
class WhatsappMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'rsvpId' => $this->rsvp_id,
            'connectionId' => $this->whatsapp_connection_id,
            'connectionName' => $this->connection?->name,
            'recipientName' => $this->recipient_name,
            'phone' => $this->phone,
            'body' => $this->body,
            'hasAttachment' => $this->attachment_path !== null,
            'status' => $this->status,
            'error' => $this->error,
            'scheduledAt' => $this->scheduled_at?->toIso8601String(),
            'sentAt' => $this->sent_at?->toIso8601String(),
            'deliveredAt' => $this->delivered_at?->toIso8601String(),
            'readAt' => $this->read_at?->toIso8601String(),
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
