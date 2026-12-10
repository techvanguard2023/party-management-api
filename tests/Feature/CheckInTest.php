<?php

namespace Tests\Feature;

use App\Enums\RsvpStatus;
use App\Models\Rsvp;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CheckInTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_rsvp_gets_its_own_pass_token(): void
    {
        $response = $this->postJson('/api/v1/rsvps', [
            'guestName' => 'Família Silva',
            'phone' => '(11) 98888-1122',
            'status' => 'confirmed',
            'attendees' => [['name' => 'Mariana Silva', 'type' => 'adult']],
            'favoriteCharacter' => 'Mario',
            'dietaryNotes' => '-',
        ])->assertCreated();

        $token = $response->json('data.passToken');
        $this->assertSame(20, strlen($token));
        $this->assertNotSame($token, Rsvp::factory()->create()->pass_token);
    }

    public function test_a_pass_lets_the_family_in_only_once(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $rsvp = Rsvp::factory()->create();

        $this->postJson('/api/v1/check-in', ['token' => $rsvp->pass_token])
            ->assertOk()
            ->assertJsonPath('data.result', 'admitted')
            ->assertJsonPath('data.rsvp.guestName', $rsvp->guest_name);

        $this->assertNotNull($rsvp->refresh()->checked_in_at);

        $this->postJson('/api/v1/check-in', ['token' => $rsvp->pass_token])
            ->assertOk()
            ->assertJsonPath('data.result', 'already_used')
            ->assertJsonPath('data.rsvp.checkedInAt', $rsvp->checked_in_at->toIso8601String());
    }

    public function test_an_unknown_pass_is_not_on_the_list(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/check-in', ['token' => 'nao-existe'])->assertNotFound();
    }

    public function test_a_declined_rsvp_is_not_let_in(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $rsvp = Rsvp::factory()->create(['status' => RsvpStatus::Declined]);

        $this->postJson('/api/v1/check-in', ['token' => $rsvp->pass_token])
            ->assertOk()
            ->assertJsonPath('data.result', 'declined');

        $this->assertNull($rsvp->refresh()->checked_in_at);
    }

    public function test_the_parents_check_in_by_hand_and_undo_it(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $rsvp = Rsvp::factory()->create();

        $this->postJson("/api/v1/rsvps/{$rsvp->id}/check-in")->assertJsonPath('data.result', 'admitted');
        $this->deleteJson("/api/v1/rsvps/{$rsvp->id}/check-in")->assertOk()->assertJsonPath('data.checkedInAt', null);

        $this->assertNull($rsvp->refresh()->checked_in_at);
    }

    public function test_checking_in_requires_the_parents_login(): void
    {
        $rsvp = Rsvp::factory()->create();

        $this->postJson('/api/v1/check-in', ['token' => $rsvp->pass_token])->assertUnauthorized();
        $this->postJson("/api/v1/rsvps/{$rsvp->id}/check-in")->assertUnauthorized();
        $this->deleteJson("/api/v1/rsvps/{$rsvp->id}/check-in")->assertUnauthorized();
        $this->assertNull($rsvp->refresh()->checked_in_at);
    }

    public function test_a_guest_opens_their_pass_by_its_token(): void
    {
        $rsvp = Rsvp::factory()->create();

        $this->getJson("/api/v1/passes/{$rsvp->pass_token}")
            ->assertOk()
            ->assertJsonPath('data.id', $rsvp->id);

        $this->getJson('/api/v1/passes/inventado')->assertNotFound();
    }
}
