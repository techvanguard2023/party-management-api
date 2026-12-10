<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePartyConfigRequest extends FormRequest
{
    /**
     * Friendlier messages for the fields the parents type by hand.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'vipPass.codePrefix.regex' => 'O prefixo do código usa de 1 a 6 letras maiúsculas ou números.',
        ];
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'childName' => ['required', 'string', 'max:100'],
            'age' => ['required', 'integer', 'min:1', 'max:120'],
            'dateStr' => ['required', 'date'],
            'dateDisplay' => ['required', 'string', 'max:150'],
            'timeDisplay' => ['required', 'string', 'max:100'],
            'venueName' => ['required', 'string', 'max:200'],
            'venueAddress' => ['required', 'string', 'max:255'],
            'googleMapsQuery' => ['required', 'string', 'max:255'],
            'dressCode' => ['required', 'string', 'max:2000'],
            'giftPreferences' => ['required', 'array'],
            'giftPreferences.clothingSize' => ['required', 'string', 'max:50'],
            'giftPreferences.shoeSize' => ['required', 'string', 'max:50'],
            'giftPreferences.favoriteThemes' => ['present', 'array', 'max:20'],
            'giftPreferences.favoriteThemes.*' => ['string', 'max:100'],
            'giftPreferences.wishlistUrl' => ['nullable', 'url', 'max:500'],
            'contactPhone' => ['required', 'string', 'max:30'],
            'deadlineRsvp' => ['required', 'string', 'max:100'],
            'rsvpDeadlineDate' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'vipPass' => ['sometimes', 'array'],
            'vipPass.enabled' => ['required_with:vipPass', 'boolean'],
            'vipPass.codePrefix' => ['required_with:vipPass', 'string', 'regex:/^[A-Z0-9]{1,6}$/'],
            'vipPass.honorLabel' => ['required_with:vipPass', 'string', 'max:60'],
            'vipPass.confirmationMessage' => ['required_with:vipPass', 'string', 'max:300'],
            'vipPass.shareMessage' => ['required_with:vipPass', 'string', 'max:500'],
        ];
    }

    /**
     * Map the camelCase payload the front sends onto the model's columns.
     *
     * @return array<string, mixed>
     */
    public function toModelAttributes(): array
    {
        $gifts = $this->validated('giftPreferences');

        // Older clients that never send the pass settings leave them untouched.
        $vipPass = $this->has('vipPass') ? ['vip_pass' => [
            'enabled' => (bool) $this->validated('vipPass.enabled'),
            'codePrefix' => $this->validated('vipPass.codePrefix'),
            'honorLabel' => $this->validated('vipPass.honorLabel'),
            'confirmationMessage' => $this->validated('vipPass.confirmationMessage'),
            'shareMessage' => $this->validated('vipPass.shareMessage'),
        ]] : [];

        // Older clients that never send the closing date leave it untouched too.
        $closesOn = $this->has('rsvpDeadlineDate') ? ['rsvp_closes_on' => $this->validated('rsvpDeadlineDate')] : [];

        return $vipPass + $closesOn + [
            'child_name' => $this->validated('childName'),
            'age' => $this->validated('age'),
            'starts_at' => $this->validated('dateStr'),
            'date_display' => $this->validated('dateDisplay'),
            'time_display' => $this->validated('timeDisplay'),
            'venue_name' => $this->validated('venueName'),
            'venue_address' => $this->validated('venueAddress'),
            'google_maps_query' => $this->validated('googleMapsQuery'),
            'dress_code' => $this->validated('dressCode'),
            'gift_preferences' => [
                'clothingSize' => $gifts['clothingSize'],
                'shoeSize' => $gifts['shoeSize'],
                'favoriteThemes' => array_values($gifts['favoriteThemes']),
                'wishlistUrl' => $gifts['wishlistUrl'] ?? '',
            ],
            'contact_phone' => $this->validated('contactPhone'),
            'deadline_rsvp' => $this->validated('deadlineRsvp'),
        ];
    }
}
