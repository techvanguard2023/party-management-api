<?php

namespace Tests\Feature;

use App\Enums\RsvpReview;
use App\Http\Resources\PartyConfigResource;
use App\Models\PartyConfig;
use App\Models\Rsvp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Who gets in: answers wait for the parents, close on a date, one per phone, no robots.
 */
class GuestScreeningTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function answer(array $overrides = []): array
    {
        return array_merge([
            'guestName' => 'Família Silva',
            'phone' => '(11) 98888-1122',
            'status' => 'confirmed',
            'attendees' => [['name' => 'Mariana Silva', 'type' => 'adult']],
            'favoriteCharacter' => 'Mario',
            'dietaryNotes' => '-',
        ], $overrides);
    }

    public function test_a_guest_confirmation_waits_for_the_parents(): void
    {
        $this->postJson('/api/v1/rsvps', $this->answer())
            ->assertCreated()
            ->assertJsonPath('data.review', 'pending');
    }

    public function test_a_no_and_the_parents_own_adds_need_no_approval(): void
    {
        $this->postJson('/api/v1/rsvps', $this->answer(['status' => 'declined', 'attendees' => []]))
            ->assertJsonPath('data.review', 'approved');

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/rsvps', $this->answer(['phone' => null, 'attendees' => null, 'adultsCount' => 2, 'kidsCount' => 0]))
            ->assertJsonPath('data.review', 'approved');
    }

    public function test_a_pending_pass_does_not_get_in_until_approved(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $rsvp = Rsvp::factory()->create(['review' => RsvpReview::Pending]);

        $this->postJson('/api/v1/check-in', ['token' => $rsvp->pass_token])->assertJsonPath('data.result', 'pending');
        $this->assertNull($rsvp->refresh()->checked_in_at);

        $this->putJson("/api/v1/rsvps/{$rsvp->id}/review", ['review' => 'approved'])->assertJsonPath('data.review', 'approved');
        $this->postJson('/api/v1/check-in', ['token' => $rsvp->pass_token])->assertJsonPath('data.result', 'admitted');
    }

    public function test_a_rejected_pass_never_gets_in_by_scan(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $rsvp = Rsvp::factory()->create(['review' => RsvpReview::Rejected]);

        $this->postJson('/api/v1/check-in', ['token' => $rsvp->pass_token])->assertJsonPath('data.result', 'rejected');
        $this->assertNull($rsvp->refresh()->checked_in_at);
    }

    public function test_letting_someone_in_by_hand_approves_them(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $rsvp = Rsvp::factory()->create(['review' => RsvpReview::Pending]);

        $this->postJson("/api/v1/rsvps/{$rsvp->id}/check-in")->assertJsonPath('data.result', 'admitted');
        $this->assertSame(RsvpReview::Approved, $rsvp->refresh()->review);
    }

    public function test_only_the_parents_review_answers(): void
    {
        $rsvp = Rsvp::factory()->create(['review' => RsvpReview::Pending]);

        $this->putJson("/api/v1/rsvps/{$rsvp->id}/review", ['review' => 'approved'])->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());
        $this->putJson("/api/v1/rsvps/{$rsvp->id}/review", ['review' => 'pending'])->assertUnprocessable();
    }

    public function test_answers_close_after_the_deadline_day(): void
    {
        Carbon::setTestNow('2026-12-20 12:00:00');
        PartyConfig::factory()->create(['rsvp_closes_on' => '2026-12-20']);

        $this->postJson('/api/v1/rsvps', $this->answer())->assertCreated();

        // Still the 20th in Brazil at 01:00 UTC on the 21st
        Carbon::setTestNow('2026-12-21 01:00:00');
        $this->postJson('/api/v1/rsvps', $this->answer(['phone' => '(11) 97777-0000']))->assertCreated();

        Carbon::setTestNow('2026-12-21 12:00:00');
        $this->postJson('/api/v1/rsvps', $this->answer(['phone' => '(11) 96666-0000']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
        $this->getJson('/api/v1/party')->assertJsonPath('data.rsvpsClosed', true);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/v1/rsvps', $this->answer(['phone' => '(11) 95555-0000']))->assertCreated();
    }

    public function test_the_parents_set_the_closing_date(): void
    {
        Sanctum::actingAs(User::factory()->create());
        PartyConfig::factory()->create();

        $payload = (new PartyConfigResource(PartyConfig::current()))->resolve();
        $payload['rsvpDeadlineDate'] = '2026-12-30';

        $this->putJson('/api/v1/party', $payload)->assertOk()->assertJsonPath('data.rsvpDeadlineDate', '2026-12-30');
    }

    public function test_one_answer_per_phone(): void
    {
        $this->postJson('/api/v1/rsvps', $this->answer())->assertCreated();

        $this->postJson('/api/v1/rsvps', $this->answer(['guestName' => 'Outro', 'phone' => '11988881122']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('phone');

        $this->assertSame(1, Rsvp::query()->count());
    }

    public function test_robots_filling_the_hidden_field_are_turned_away(): void
    {
        $this->postJson('/api/v1/rsvps', $this->answer(['website' => 'http://spam.example']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('website');

        $this->postJson('/api/v1/rsvps', $this->answer(['website' => '']))->assertCreated();
    }
}
