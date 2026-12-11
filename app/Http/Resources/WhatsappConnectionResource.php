<?php

namespace App\Http\Resources;

use App\Models\WhatsappConnection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WhatsappConnection
 */
class WhatsappConnectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'session' => $this->session,
            'status' => $this->status,
            'phone' => $this->phone,
            'pushName' => $this->push_name,
            // Set when WAHA could not be asked just now; the status is then the last one known
            'unreachable' => $this->resource->unreachable,
            'createdAt' => $this->created_at?->toIso8601String(),
        ];
    }
}
