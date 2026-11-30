<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LegacySensitiveLogRoutesTest extends TestCase
{
    use RefreshDatabase;

    public function test_sensitive_legacy_logs_reject_anonymous_access(): void
    {
        $this->getJson('/api/sms-logs')->assertUnauthorized();
        $this->getJson('/api/activity-logs')->assertUnauthorized();
    }

    public function test_sensitive_legacy_logs_reject_non_admin_staff(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'sales', 'status' => 'active']));
        $this->getJson('/api/sms-logs')->assertForbidden();
        $this->getJson('/api/activity-logs')->assertForbidden();
    }

    public function test_administrators_retain_log_access(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'status' => 'active']));
        $this->getJson('/api/sms-logs')->assertOk();
        $this->getJson('/api/activity-logs')->assertOk();
    }
}
