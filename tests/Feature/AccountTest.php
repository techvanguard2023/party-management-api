<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_admin_reads_their_account(): void
    {
        $user = User::factory()->create(['email' => 'pais@festa.test']);

        $this->withToken($user->createToken('admin-panel')->plainTextToken)
            ->getJson('/api/v1/account')
            ->assertOk()
            ->assertJsonPath('data.email', 'pais@festa.test');
    }

    public function test_guests_cannot_read_or_change_the_account(): void
    {
        $this->getJson('/api/v1/account')->assertUnauthorized();
        $this->putJson('/api/v1/account', [])->assertUnauthorized();
    }

    public function test_the_admin_changes_email_and_password(): void
    {
        $user = User::factory()->create(['password' => 'senha-antiga-1']);
        $current = $user->createToken('admin-panel')->plainTextToken;
        $user->createToken('other-phone');

        $this->withToken($current)->putJson('/api/v1/account', [
            'email' => 'novo@festa.test',
            'currentPassword' => 'senha-antiga-1',
            'password' => 'senha-nova-123',
            'passwordConfirmation' => 'senha-nova-123',
        ])->assertOk()->assertJsonPath('data.email', 'novo@festa.test');

        $user->refresh();
        $this->assertTrue(Hash::check('senha-nova-123', $user->password));
        $this->assertSame(1, $user->tokens()->count(), 'other devices are signed out');
    }

    public function test_changing_only_the_email_keeps_the_password(): void
    {
        $user = User::factory()->create(['password' => 'senha-antiga-1']);

        $this->withToken($user->createToken('admin-panel')->plainTextToken)->putJson('/api/v1/account', [
            'email' => 'outro@festa.test',
            'currentPassword' => 'senha-antiga-1',
        ])->assertOk();

        $this->assertTrue(Hash::check('senha-antiga-1', $user->refresh()->password));
    }

    public function test_it_requires_the_current_password(): void
    {
        $user = User::factory()->create(['password' => 'senha-antiga-1']);

        $this->withToken($user->createToken('admin-panel')->plainTextToken)->putJson('/api/v1/account', [
            'email' => $user->email,
            'currentPassword' => 'errada',
            'password' => 'senha-nova-123',
            'passwordConfirmation' => 'senha-nova-123',
        ])->assertUnprocessable()->assertJsonValidationErrors('currentPassword');
    }

    public function test_it_validates_the_new_password(): void
    {
        $user = User::factory()->create(['password' => 'senha-antiga-1']);

        $this->withToken($user->createToken('admin-panel')->plainTextToken)->putJson('/api/v1/account', [
            'email' => $user->email,
            'currentPassword' => 'senha-antiga-1',
            'password' => 'curta',
            'passwordConfirmation' => 'diferente',
        ])->assertUnprocessable()->assertJsonValidationErrors('password');
    }
}
