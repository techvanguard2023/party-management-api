<?php

namespace App\Http\Controllers;

use App\Enums\RsvpStatus;
use App\Http\Resources\RsvpResource;
use App\Models\Rsvp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The door: a scanned pass lets its family in once. A second scan says when it was used.
 */
class CheckInController extends Controller
{
    /**
     * Check in by the token read from the pass QR code.
     */
    public function scan(Request $request): JsonResponse
    {
        $token = $request->validate(['token' => ['required', 'string', 'max:255']])['token'];
        $rsvp = Rsvp::query()->where('pass_token', $token)->first();

        if (! $rsvp) {
            return response()->json(['message' => 'Esse passe não está na lista.'], 404);
        }

        return $this->admit($rsvp);
    }

    /**
     * Check in by hand, for a guest who arrives without the pass.
     */
    public function store(Rsvp $rsvp): JsonResponse
    {
        return $this->admit($rsvp);
    }

    /**
     * Undo a check-in made by mistake.
     */
    public function destroy(Rsvp $rsvp): RsvpResource
    {
        $rsvp->forceFill(['checked_in_at' => null])->save();

        return new RsvpResource($rsvp->load('attendees'));
    }

    private function admit(Rsvp $rsvp): JsonResponse
    {
        if ($rsvp->status === RsvpStatus::Declined) {
            return $this->result('declined', $rsvp);
        }

        // Conditional update: two phones scanning the same pass at once admit it only once.
        $admitted = Rsvp::query()
            ->whereKey($rsvp->getKey())
            ->whereNull('checked_in_at')
            ->update(['checked_in_at' => now()]);

        return $this->result($admitted ? 'admitted' : 'already_used', $rsvp->refresh());
    }

    private function result(string $result, Rsvp $rsvp): JsonResponse
    {
        return response()->json([
            'data' => [
                'result' => $result,
                'rsvp' => new RsvpResource($rsvp->load('attendees')),
            ],
        ]);
    }
}
