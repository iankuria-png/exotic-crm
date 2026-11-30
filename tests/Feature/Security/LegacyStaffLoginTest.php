<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Services\AuthSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LegacyStaffLoginTest extends TestCase
{
    use RefreshDatabase;

    private function staff(array $attributes = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'admin',
            'status' => 'active',
            'password' => Hash::make('local-test-password'),
        ], $attributes));
    }

    private function login(User $user, string $password = 'local-test-password')
    {
        return $this->postJson('/api/login', ['email' => $user->email, 'password' => $password]);
    }

    public function test_inactive_staff_cannot_authenticate_with_a_correct_password(): void
    {
        $user = $this->staff(['status' => 'inactive']);
        $this->mock(AuthSettingsService::class)->shouldNotReceive('passwordLoginAllowedFor');

        $this->login($user)->assertForbidden()->assertJsonPath('success', false);

        $this->assertGuest('web');
        $this->assertDatabaseMissing('activity_logs', ['user_id' => $user->id, 'action' => 'login']);
    }

    public function test_active_staff_cannot_bypass_google_only_policy_with_a_correct_password(): void
    {
        $user = $this->staff(['role' => 'sub_admin']);
        $this->mock(AuthSettingsService::class)->shouldReceive('passwordLoginAllowedFor')
            ->once()->with('sub_admin')->andReturn(false);

        $this->login($user)->assertForbidden()->assertJsonPath('success', false);

        $this->assertGuest('web');
        $this->assertDatabaseMissing('activity_logs', ['user_id' => $user->id, 'action' => 'login']);
    }

    public function test_allowed_active_password_login_keeps_the_legacy_response_and_rotates_session(): void
    {
        $user = $this->staff();
        $this->mock(AuthSettingsService::class)->shouldReceive('passwordLoginAllowedFor')
            ->once()->with('admin')->andReturn(true);
        $this->withSession(['existing_marker' => 'preserved']);
        $oldSession = app('session')->driver()->getId();

        $this->login($user)->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('user.id', $user->id)->assertSessionHas('existing_marker', 'preserved');

        $this->assertAuthenticatedAs($user, 'web');
        $this->assertNotSame($oldSession, app('session')->driver()->getId());
        $this->assertDatabaseHas('activity_logs', ['user_id' => $user->id, 'action' => 'login']);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_wrong_password_cannot_authenticate_or_reach_policy_checks(): void
    {
        $user = $this->staff();
        $this->mock(AuthSettingsService::class)->shouldNotReceive('passwordLoginAllowedFor');

        $this->login($user, 'incorrect')->assertUnauthorized();

        $this->assertGuest('web');
    }

    public function test_inactive_existing_session_cannot_be_exchanged_for_a_bearer_token(): void
    {
        $user = $this->staff(['status' => 'inactive']);
        $this->actingAs($user, 'web');

        $this->postJson('/crm/auth/exchange')->assertForbidden();

        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->assertNull(Auth::guard('web')->user());
    }
}
