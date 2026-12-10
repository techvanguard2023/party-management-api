<?php

namespace App\Http\Controllers;

use App\Enums\RsvpReview;
use App\Http\Resources\RsvpResource;
use App\Models\Rsvp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The parents approve or turn down an answer from the guest list.
 */
class RsvpReviewController extends Controller
{
    public function update(Request $request, Rsvp $rsvp): RsvpResource
    {
        $review = $request->validate([
            'review' => ['required', Rule::enum(RsvpReview::class)->only([RsvpReview::Approved, RsvpReview::Rejected])],
        ])['review'];

        $rsvp->update(['review' => $review]);

        return new RsvpResource($rsvp->load('attendees'));
    }
}
