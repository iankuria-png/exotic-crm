<?php

namespace Tests\Feature\Mcp;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionDevice;
use App\Models\Collections\CollectionEvent;
use App\Models\Collections\CollectionReceipt;
use App\Models\Platform;
use App\Models\User;
use App\Services\Collections\CollectionWalletBalanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Collections\CollectionTestCase;

class McpWalletBalanceCoverageTest extends CollectionTestCase
{
    public function test_uganda_exact_paired_balance_and_eat_source_are_reported_without_private_data(): void
    {
        [$account, $device, $market] = $this->uganda();
        $at = now()->subMinutes(5);
        $receipt = $this->statement($account, $device, '45000000001', $at, '1081920.46');
        $this->event($account, $device, $receipt, $at, '1081920', false);
        $this->event($account, $device, $receipt, $at, '1081920.46', true);
        $this->event($account, $device, $receipt, $at, '1081920', false);
        $response = $this->wallet(['platform_id' => $market->id]);
        $response->assertOk()->assertJsonPath('result.structuredContent.data.rows.0.balance_display', 'UGX 1,081,920.46')
            ->assertJsonPath('result.structuredContent.data.rows.0.status', 'fresh')
            ->assertJsonPath('result.structuredContent.data.rows.0.stale_after_minutes', 1440);
        $this->assertStringEndsWith('EAT', $response->json('result.structuredContent.data.rows.0.reported_at_eat'));
        foreach (['45000000001', 'FIXTURE PAYER', '256780000001', 'MTNMobMoney'] as $private) {
            $this->assertStringNotContainsString($private, $response->getContent());
        }
    }

    public function test_processing_review_does_not_mark_a_fresh_verified_sms_balance_stale(): void
    {
        [$account, $device] = $this->uganda();
        $at = now()->subMinute();
        $this->statement($account, $device, '45000000001', $at, '1529255.62');
        foreach (['payment_filter_format_drift', 'sim_inventory_changed', 'finance_reversal_recorded'] as $reason) {
            $account->update(['suspended_at' => now()->subHour(), 'suspension_reason' => $reason]);
            $response = $this->wallet()->assertOk();
            $response->assertJsonPath('result.structuredContent.data.rows.0.status', 'fresh')
                ->assertJsonPath('result.structuredContent.data.rows.0.balance_display', 'UGX 1,529,255.62')
                ->assertJsonPath('result.structuredContent.data.rows.0.warnings', []);
            $this->assertStringNotContainsString('receiving_capture_suspended', $response->getContent());
            $this->assertSame($reason, $account->fresh()->suspension_reason, 'Reporting must preserve the processing restriction.');
        }
        $this->assertStringContainsString('Receipt-processing reviews are separate', implode(' ', $response->json('result.structuredContent.data.caveats')));
    }

    public function test_processing_review_does_not_hide_an_old_or_unverified_sms_warning(): void
    {
        [$account, $device] = $this->uganda();
        $account->update(['suspended_at' => now()->subDays(3), 'suspension_reason' => 'payment_filter_format_drift']);
        $this->statement($account, $device, '45000000001', now()->subDays(2), '1000.46');
        $response = $this->wallet()->assertOk();
        $response->assertJsonPath('result.structuredContent.data.rows.0.status', 'stale');
        $this->assertContains('sms_balance_is_stale', $response->json('result.structuredContent.data.rows.0.warnings'));
        $this->assertNotContains('receiving_capture_suspended', $response->json('result.structuredContent.data.rows.0.warnings'));
    }

    public function test_old_balance_and_offline_device_are_explicitly_stale_without_using_later_payments(): void
    {
        [$account, $device] = $this->uganda();
        $device->update(['last_seen_at' => now()->subDays(4)]);
        $this->statement($account, $device, '45000000001', now()->subDays(4), '1081920.46');
        $response = $this->wallet()->assertOk();
        $response->assertJsonPath('result.structuredContent.data.rows.0.status', 'stale')
            ->assertJsonPath('result.structuredContent.data.rows.0.device_contact_status', 'stale');
        $warnings = $response->json('result.structuredContent.data.rows.0.warnings');
        $this->assertContains('sms_balance_is_stale', $warnings);
        $this->assertContains('receiving_device_contact_stale', $warnings);
        $this->assertEquals(1081920.46, $response->json('result.structuredContent.data.rows.0.balance'));
    }

    public function test_kenya_webhook_account_without_incoming_sms_is_unavailable_not_zero(): void
    {
        [$account, , $market] = $this->uganda();
        $account->update(['country' => 'KE', 'provider_key' => 'kopokopo_ke', 'currency' => 'KES', 'label' => 'Kenya KopoKopo']);
        $response = $this->wallet(['platform_id' => $market->id])->assertOk();
        $response->assertJsonPath('result.structuredContent.data.rows.0.balance', null)
            ->assertJsonPath('result.structuredContent.data.rows.0.status', 'unavailable');
        $this->assertContains('incoming_sms_balance_source_not_configured', $response->json('result.structuredContent.data.rows.0.warnings'));
    }

    public function test_delayed_old_credit_cannot_displace_newer_provider_statement(): void
    {
        [$account, $device] = $this->uganda();
        $newerAt = now()->subMinutes(20);
        $newer = $this->statement($account, $device, '45000000002', $newerAt, '200000.46');
        $older = $this->statement($account, $device, '45000000001', now()->subDays(3), '100000.46');
        CollectionEvent::where('receipt_id', $older->id)->update(['sms_received_at' => now()->subMinute(), 'ingested_at' => now()]);
        $row = app(CollectionWalletBalanceService::class)->coverage([$account->id])[0];
        $this->assertSame(20000046, $row['minor']);
        $this->assertSame($newer->id, $row['receipt_id']);
        $this->assertSame($newerAt->toIso8601String(), $row['at']);
    }

    public function test_newer_unverified_events_warn_and_outside_twenty_rows_balance_is_found(): void
    {
        [$account, $device] = $this->uganda();
        $receipt = $this->statement($account, $device, '45000000001', now()->subHour(), '1000.46');
        for ($i = 0; $i < 25; $i++) {
            $event = $this->event($account, $device, $receipt, now()->subMinutes($i), '9999', true);
            $event->update(['state' => 'quarantined', 'quarantine_reason' => 'unrecognized_credit']);
        }
        $response = $this->wallet()->assertOk();
        $this->assertEquals(1000.46, $response->json('result.structuredContent.data.rows.0.balance'));
        $response->assertJsonPath('result.structuredContent.data.rows.0.status', 'stale');
        $this->assertContains('newer_or_conflicting_sms_not_verified', $response->json('result.structuredContent.data.rows.0.warnings'));
    }

    public function test_corrupt_receipt_account_and_transport_conflict_cannot_supply_a_balance(): void
    {
        [$account, $device] = $this->uganda();
        $receipt = $this->statement($account, $device, '45000000001', now()->subMinute(), '1000.46');
        $event = CollectionEvent::where('receipt_id', $receipt->id)->firstOrFail();
        $receipt->update(['principal_minor' => 1]);
        $this->wallet()->assertOk()->assertJsonPath('result.structuredContent.data.rows.0.status', 'unavailable');
        $receipt->update(['principal_minor' => 5000000]);
        DB::table('collection_event_conflicts')->insert(['event_id' => $event->id, 'raw_sha256' => str_repeat('b', 64), 'raw_body' => 'encrypted-fixture', 'created_at' => now()]);
        $this->wallet()->assertOk()->assertJsonPath('result.structuredContent.data.rows.0.status', 'unavailable');
    }

    public function test_scan_limit_and_missing_clock_never_claim_complete_current_evidence(): void
    {
        [$account, $device] = $this->uganda();
        $receipt = $this->statement($account, $device, '45000000001', now()->subMinute(), '1000.46');
        $rows = [];
        for ($i = 0; $i < 501; $i++) {
            $rows[] = ['account_id' => $account->id, 'device_id' => $device->id, 'external_event_id' => 'limit-'.$i, 'event_kind' => 'sms:received',
                'source_kind' => 'live', 'state' => 'quarantined', 'raw_body' => 'invalid', 'raw_sha256' => str_repeat('a', 64),
                'sms_received_at' => now(), 'ingested_at' => now()];
        }
        DB::table('collection_events')->insert($rows);
        $response = $this->wallet()->assertOk();
        $response->assertJsonPath('result.structuredContent.data.rows.0.status', 'unavailable')
            ->assertJsonPath('result.structuredContent.data.rows.0.coverage_complete', false);
        $this->assertContains('scan_limit_reached', $response->json('result.structuredContent.data.rows.0.warnings'));
    }

    public function test_market_scope_shared_account_and_denied_role_remain_enforced(): void
    {
        [$account, $device, $market] = $this->uganda();
        $this->statement($account, $device, '45000000001', now()->subMinute(), '1000.46');
        $other = Platform::factory()->create();
        DB::table('collection_account_platforms')->insert(['account_id' => $account->id, 'platform_id' => $other->id, 'destination_snapshot' => '{}', 'valid_from' => now()]);
        $sales = User::factory()->create(['role' => 'sales']);
        $sales->platforms()->sync([$market->id]);
        $this->wallet([], $sales)->assertOk()->assertJsonPath('result.structuredContent.data.rows', []);
        $this->wallet(['platform_id' => $other->id], $sales)->assertStatus(403);
        $marketing = User::factory()->create(['role' => 'marketing']);
        $this->wallet([], $marketing)->assertStatus(404);
    }

    public function test_future_or_missing_observation_clock_and_account_parser_mismatch_are_unavailable(): void
    {
        [$account, $device] = $this->uganda();
        $receipt = $this->statement($account, $device, '45000000001', now()->subMinute(), '1000.46');
        $event = CollectionEvent::where('receipt_id', $receipt->id)->firstOrFail();
        $event->update(['sms_received_at' => now()->addHour()]);
        $row = app(CollectionWalletBalanceService::class)->coverage([$account->id])[0];
        $this->assertNull($row['minor']);
        $this->assertContains('invalid_observation_clock', $row['warnings']);
        $event->update(['sms_received_at' => null]);
        $this->assertNull(app(CollectionWalletBalanceService::class)->coverage([$account->id])[0]['minor']);
        $event->update(['sms_received_at' => now()]);
        $account->update(['country' => 'TZ', 'provider_key' => 'vodacom_mpesa_tz', 'currency' => 'TZS']);
        $this->assertNull(app(CollectionWalletBalanceService::class)->coverage([$account->id])[0]['minor']);
    }

    public function test_conflicting_detailed_balances_are_not_silently_selected(): void
    {
        [$account, $device] = $this->uganda();
        $receipt = $this->statement($account, $device, '45000000001', now()->subMinute(), '1000.46');
        $this->event($account, $device, $receipt, now()->subMinute(), '9999.46', true);
        $row = app(CollectionWalletBalanceService::class)->coverage([$account->id])[0];
        $this->assertNull($row['minor']);
        $this->assertContains('conflicting_sms_balance_statements', $row['warnings']);
    }

    public function test_historical_contact_is_not_misreported_as_capture_health(): void
    {
        [$account, $device] = $this->uganda();
        $this->statement($account, $device, '45000000001', now()->subDays(5), '1000.46');
        CollectionEvent::query()->update(['source_kind' => 'historical', 'ingested_at' => now()]);
        $response = $this->wallet()->assertOk();
        $response->assertJsonPath('result.structuredContent.data.rows.0.device_contact_status', 'recent_contact')
            ->assertJsonPath('result.structuredContent.data.rows.0.status', 'stale');
        $this->assertStringContainsString('not proof of an active SMS listener', implode(' ', $response->json('result.structuredContent.data.caveats')));
        $this->assertNull($response->json('result.structuredContent.data.rows.0.capture_status'));
    }

    public function test_newest_statement_can_be_proven_without_scanning_all_older_history(): void
    {
        [$account, $device] = $this->uganda();
        $this->statement($account, $device, '45000000001', now()->subMinute(), '1000.46');
        $rows = [];
        for ($i = 0; $i < 501; $i++) {
            $rows[] = ['account_id' => $account->id, 'device_id' => $device->id, 'external_event_id' => 'older-'.$i,
                'event_kind' => 'sms:received', 'source_kind' => 'historical', 'state' => 'quarantined',
                'raw_body' => 'invalid', 'raw_sha256' => str_repeat('a', 64),
                'sms_received_at' => now()->subDays(20), 'ingested_at' => now()];
        }
        DB::table('collection_events')->insert($rows);
        $response = $this->wallet()->assertOk();
        $response->assertJsonPath('result.structuredContent.data.rows.0.status', 'fresh')
            ->assertJsonPath('result.structuredContent.data.rows.0.search_truncated', true)
            ->assertJsonPath('result.structuredContent.data.rows.0.coverage_complete', true);
    }

    private function uganda(): array
    {
        [$account, $device] = $this->inbox();
        $account->update(['label' => 'Uganda MoMoPay', 'country' => 'UG', 'provider_key' => 'mtn_momopay_ug', 'currency' => 'UGX']);
        $market = Platform::factory()->create(['name' => 'Uganda', 'country' => 'UG', 'currency_code' => 'UGX']);
        DB::table('collection_account_platforms')->insert(['account_id' => $account->id, 'platform_id' => $market->id, 'destination_snapshot' => '{}', 'valid_from' => now()->subMonth()]);

        return [$account, $device, $market];
    }

    private function statement(CollectionAccount $account, CollectionDevice $device, string $reference, $at, string $balance): CollectionReceipt
    {
        $receipt = CollectionReceipt::create(['account_id' => $account->id, 'reference_norm' => $reference, 'reference_raw' => $reference,
            'currency' => 'UGX', 'principal_minor' => 5000000, 'provider_at' => $at, 'conflicts' => [], 'field_provenance' => [],
            'first_received_at' => $at, 'last_received_at' => $at, 'enrichment_deadline' => now()]);
        $this->event($account, $device, $receipt, $at, $balance, true);

        return $receipt;
    }

    private function event(CollectionAccount $account, CollectionDevice $device, CollectionReceipt $receipt, $at, string $balance, bool $paired): CollectionEvent
    {
        $providerAt = $receipt->provider_at->copy()->setTimezone('Africa/Kampala')->format('Y-m-d H:i:s');
        $body = $paired
            ? "You have received UGX 50,000 from (FIXTURE PAYER) 256780000001. Your new MoMoPay balance: $balance. Transaction ID: {$receipt->reference_norm}."
            : "You have received UGX 50000 from FIXTURE PAYER at $providerAt. Fee: 500. Message: Till:632555. New balance is: UGX $balance. Transaction ID: {$receipt->reference_norm}.";

        return CollectionEvent::create(['account_id' => $account->id, 'device_id' => $device->id, 'receipt_id' => $receipt->id,
            'external_event_id' => (string) Str::uuid(), 'event_kind' => 'sms:received', 'source_kind' => 'live', 'state' => 'parsed',
            'normalized' => ['sender' => 'MTNMobMoney', 'message' => $body], 'raw_body' => 'signed-fixture',
            'raw_sha256' => hash('sha256', $body), 'sms_received_at' => $at, 'ingested_at' => now()]);
    }

    private function wallet(array $arguments = [], ?User $user = null)
    {
        config(['mcp.enabled' => true, 'mcp.waves.contracts' => true]);
        $user ??= User::factory()->create(['role' => 'admin']);
        $token = $user->createToken('mcp:wallet-test', ['mcp:read', 'mcp:tool:exotic_wallet_balance'])->plainTextToken;

        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
            'params' => ['name' => 'exotic_wallet_balance', 'arguments' => $arguments, '_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']]],
            ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => '2026-07-28']);
    }
}
