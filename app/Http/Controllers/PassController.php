<?php

namespace App\Http\Controllers;

use App\Http\Resources\RsvpResource;
use App\Models\Rsvp;

/**
 * The guest's own pass, opened from the link they got on WhatsApp. The token is the secret.
 */
class PassController extends Controller
{
    public function show(string $token): RsvpResource
    {
        return new RsvpResource(
            Rsvp::query()->with('attendees')->where('pass_token', $token)->firstOrFail()
        );
    }
}
