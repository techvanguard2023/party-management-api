<?php

namespace App\Models;

use Database\Factories\PartyConfigFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'child_name',
    'age',
    'starts_at',
    'date_display',
    'time_display',
    'venue_name',
    'venue_address',
    'google_maps_query',
    'dress_code',
    'gift_preferences',
    'contact_phone',
    'deadline_rsvp',
    'rsvp_closes_on',
    'vip_pass',
])]
class PartyConfig extends Model
{
    /** @use HasFactory<PartyConfigFactory> */
    use HasFactory;

    /**
     * The app hosts a single party, so there is only ever one row.
     */
    public static function current(): self
    {
        return static::query()->oldest('id')->firstOrFail();
    }

    /**
     * Whether the closing date for answers has passed, counted in Brazil's time: the closing
     * day itself still accepts answers until midnight.
     */
    public function rsvpsClosed(): bool
    {
        return $this->rsvp_closes_on !== null
            && now('America/Sao_Paulo')->format('Y-m-d') > $this->rsvp_closes_on->format('Y-m-d');
    }

    /**
     * The VIP pass settings the parents control, with defaults for anything never saved.
     *
     * @return array{enabled: bool, codePrefix: string, honorLabel: string, confirmationMessage: string, shareMessage: string}
     */
    public function vipPassSettings(): array
    {
        return array_merge(self::VIP_PASS_DEFAULTS, $this->vip_pass ?? []);
    }

    public const VIP_PASS_DEFAULTS = [
        'enabled' => true,
        'codePrefix' => 'MK',
        'honorLabel' => 'Convidado de honra',
        'confirmationMessage' => 'Presença confirmada. Seu Passe VIP do Reino dos Cogumelos está pronto!',
        'shareMessage' => 'Mal posso esperar por essa aventura!',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'age' => 'integer',
            'starts_at' => 'datetime',
            'gift_preferences' => 'array',
            'vip_pass' => 'array',
            'rsvp_closes_on' => 'date',
        ];
    }
}
