<?php

namespace Tests\Feature\Mcp;

use App\Models\Payment;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class McpRevenueStreamTest extends TestCase
{
    use RefreshDatabase;

    private Platform $kenya;

    private Platform $rwanda;

    private Platform $rwandaSecond;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 11, 23)->setTime(9, 0));
        Http::preventStrayRequests();
        config(['mcp.enabled' => true, 'mcp.waves.contracts' => true]);
        $this->kenya = Platform::factory()->create(['name' => 'Kenya', 'country' => 'Kenya', 'domain' => 'https://kenya.test/', 'currency_code' => 'KES']);
        $this->rwanda = Platform::factory()->create(['name' => 'Rwanda', 'country' => 'Rwanda', 'domain' => 'rwanda.test', 'currency_code' => 'USD']);
        $this->rwandaSecond = Platform::factory()->create(['name' => 'RW', 'country' => 'RW', 'domain' => 'rw.test', 'currency_code' => 'USD']);
        DB::table('reporting_fx_rates')->insert(array_map(fn ($date) => ['provider' => 'manual', 'source_currency' => 'KES', 'target_currency' => 'USD', 'rate_date' => $date, 'rate' => 0.01, 'created_at' => now(), 'updated_at' => now()], ['2026-11-10', '2026-11-20']));
    }

    private function payment(Platform $platform, string $purpose, float $amount, array $attributes = []): Payment
    {
        static $receipt = 0;
        $at = $attributes['completed_at'] ?? '2026-11-20 08:00:00';

        return Payment::factory()->create($attributes + [
            'platform_id' => $platform->id, 'product_id' => null, 'amount' => $amount, 'currency' => $platform->currency_code, 'status' => 'completed',
            'source' => 'gateway', 'provider_key' => 'pawapay', 'provider_environment' => 'production', 'record_classification' => 'live',
            'purpose' => $purpose, 'completed_at' => $at, 'created_at' => $at ?? '2026-11-20 08:00:00', 'transaction_reference' => 'STREAM-'.++$receipt,
        ]);
    }

    /** A content sale and its purchase record; the purchase record owns the seller credit. */
    private function sale(Platform $platform, float $amount, float $seller, array $attributes = [], string $status = 'active'): Payment
    {
        $payment = $this->payment($platform, 'premium_content_sale', $amount, $attributes);
        DB::table('visitor_content_purchases')->insert([
            'public_id' => Str::uuid(), 'platform_id' => $platform->id, 'payment_id' => $payment->id, 'status' => $status, 'offer_kind' => 'single', 'offer_version' => 1,
            'currency' => $payment->currency, 'gross_amount' => $amount, 'creator_credit_amount' => $seller, 'entitlement_snapshot_json' => '[]',
            'visitor_phone_hash' => str_repeat('a', 64), 'visitor_phone_masked' => '***', 'first_device_hash' => str_repeat('b', 64),
            'public_token_hash' => str_repeat('c', 64), 'idempotency_key_hash' => hash('sha256', (string) $payment->id), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $payment;
    }

    private function rpc(array $arguments, ?User $user = null, bool $modern = true)
    {
        $user ??= User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $version = $modern ? '2026-07-28' : '2025-03-26';
        // Only the grant every existing connection already holds.
        $token = $user->createToken('mcp:streams', ['mcp:read', 'mcp:tool:exotic_revenue_summary'], now()->addDay())->plainTextToken;

        return $this->withToken($token)->postJson('/api/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => [
            'name' => 'exotic_revenue_summary', 'arguments' => $arguments, '_meta' => ['io.modelcontextprotocol/protocolVersion' => $version],
        ]], ['Accept' => 'application/json, text/event-stream', 'MCP-Protocol-Version' => $version]);
    }

    private function streams(array $arguments, ?User $user = null): array
    {
        $response = $this->rpc($arguments + ['from' => '2026-11-01', 'to' => '2026-11-23'], $user)->assertOk();
        $this->assertNull($response->json('error'), (string) $response->json('error.message'));

        return collect($response->json('result.structuredContent.data.streams'))->keyBy('stream')->all();
    }

    public function test_content_sales_separate_gross_seller_earnings_and_exotic_commission(): void
    {
        $this->sale($this->kenya, 1000, 1000);
        $this->sale($this->kenya, 500, 400);
        $this->sale($this->rwanda, 20, 20);
        $this->payment($this->kenya, 'subscription', 9000);

        $streams = $this->streams(['stream' => 'content_sales']);

        $this->assertSame(['content_sales'], array_keys($streams));
        $content = $streams['content_sales'];
        $this->assertEquals(['KES' => 1500, 'USD' => 20], $content['gross_sales']['local']);
        $this->assertEquals(35, $content['gross_sales']['usd']);
        $this->assertEquals(['KES' => 1400, 'USD' => 20], $content['seller_earnings']['local']);
        $this->assertEquals(34, $content['seller_earnings']['usd']);
        $this->assertEquals(['KES' => 100, 'USD' => 0], $content['exotic_commission']['local']);
        $this->assertEquals(1, $content['exotic_commission']['usd']);
    }

    public function test_statuses_are_counted_and_refunds_and_tests_are_not_revenue(): void
    {
        $this->sale($this->kenya, 1000, 1000);
        $this->sale($this->kenya, 700, 700, [], 'refunded');
        $this->sale($this->kenya, 300, 0, ['reconciliation_state' => 'manual_review'], 'review');
        $this->sale($this->kenya, 200, 0, ['status' => 'failed', 'completed_at' => null], 'failed');
        $this->sale($this->kenya, 200, 0, ['status' => 'failed', 'completed_at' => null], 'pending_payment');
        $this->sale($this->kenya, 200, 0, ['status' => 'initiated', 'completed_at' => null], 'pending_payment');
        $this->sale($this->kenya, 999, 999, ['provider_environment' => 'sandbox']);

        $content = $this->streams(['stream' => 'content_sales'])['content_sales'];

        $this->assertSame(['successful' => 1, 'pending' => 1, 'failed' => 2, 'needs_review' => 1, 'refunded_or_reversed' => 1], $content['transactions']);
        $this->assertEquals(['KES' => 1000], $content['gross_sales']['local']);
    }

    public function test_countries_group_their_websites_including_both_rwanda_sites(): void
    {
        $this->sale($this->kenya, 1000, 1000);
        $this->sale($this->rwanda, 20, 20);
        $this->sale($this->rwandaSecond, 5, 5);

        $countries = collect($this->streams(['stream' => 'content_sales'])['content_sales']['countries'])->keyBy('country');

        $this->assertSame(['Rwanda', 'Kenya'], $countries->keys()->all());
        $this->assertEquals(25, $countries['Rwanda']['gross_sales']['usd']);
        $this->assertSame(['rwanda.test', 'rw.test'], array_column($countries['Rwanda']['websites'], 'website'));
        $this->assertSame(['kenya.test'], array_column($countries['Kenya']['websites'], 'website'));
        $filtered = $this->streams(['stream' => 'content_sales', 'country' => 'Rwanda'])['content_sales'];
        $this->assertEquals(25, $filtered['gross_sales']['usd']);
    }

    public function test_periods_use_local_days_and_reconcile_with_the_total(): void
    {
        $this->sale($this->kenya, 1000, 1000, ['completed_at' => '2026-11-09 20:59:00']); // 23:59 EAT on the 9th
        $this->sale($this->kenya, 500, 500, ['completed_at' => '2026-11-09 21:01:00']); // 00:01 EAT on the 10th
        $this->sale($this->kenya, 200, 0, ['status' => 'failed', 'completed_at' => null, 'created_at' => '2026-11-10 08:00:00'], 'failed');

        $days = collect($this->streams(['stream' => 'content_sales', 'bucket' => 'day'])['content_sales']['periods'])->keyBy('period');

        $this->assertSame(['2026-11-09', '2026-11-10'], $days->keys()->all());
        $this->assertEquals(['KES' => 500], $days['2026-11-10']['gross_sales']['local']);
        $this->assertSame(1, $days['2026-11-10']['transactions']['failed']);
        $months = $this->streams(['stream' => 'content_sales', 'bucket' => 'month'])['content_sales']['periods'];
        $this->assertSame(['2026-11-01'], array_column($months, 'period'));
        $this->assertEquals(['KES' => 1500], $months[0]['gross_sales']['local']);
    }

    public function test_all_reports_every_stream_separately_and_matches_exact_collections(): void
    {
        $this->sale($this->rwanda, 20, 20);
        $this->payment($this->rwanda, 'subscription', 100);
        $this->payment($this->rwanda, 'subscription', 50, ['subscription_lifecycle' => 'renewal']);
        $this->payment($this->rwanda, 'visitor_contact_unlock', 7);
        $this->payment($this->rwanda, 'monetize_pass', 4, ['source' => 'wallet']);

        $streams = $this->streams(['stream' => 'all']);

        $this->assertSame(['subscriptions', 'contact_unlocks', 'content_sales', 'gifts', 'passes'], array_keys($streams));
        $this->assertEquals([150, 7, 20, 0, 0], array_map(fn ($s) => $s['gross_sales']['usd'], array_values($streams)));
        $this->assertEquals(4, $streams['passes']['paid_from_wallet']['usd']);
        $this->assertArrayNotHasKey('seller_earnings', $streams['subscriptions']);
        $exact = $this->rpc(['from' => '2026-11-01', 'to' => '2026-11-23'])->assertOk()->json('result.structuredContent.data');
        $this->assertEquals(177, $exact['collections']['new_cash']['normalized_total']);
        $this->assertArrayNotHasKey('streams', $exact);
    }

    public function test_missing_rates_and_missing_settlement_records_are_never_shown_as_zero(): void
    {
        $this->payment($this->rwanda, 'premium_content_sale', 20);
        $this->payment($this->rwanda, 'visitor_contact_unlock', 900, ['currency' => 'UGX']);

        $streams = $this->streams(['stream' => 'all']);

        $this->assertNull($streams['contact_unlocks']['gross_sales']['usd']);
        $this->assertEquals(['UGX' => 900], $streams['contact_unlocks']['gross_sales']['local']);
        $this->assertNull($streams['content_sales']['seller_earnings']);
        $this->assertNull($streams['content_sales']['exotic_commission']);
    }

    public function test_market_scope_and_invalid_input_are_enforced_on_both_transports(): void
    {
        $this->sale($this->kenya, 1000, 1000);
        $this->sale($this->rwanda, 20, 20);
        $manager = User::factory()->create(['role' => 'sub_admin', 'status' => 'active']);
        DB::table('user_platforms')->insert(['user_id' => $manager->id, 'platform_id' => $this->rwanda->id]);

        $this->assertEquals(['USD' => 20], $this->streams(['stream' => 'content_sales'], $manager)['content_sales']['gross_sales']['local']);
        $this->rpc(['stream' => 'content_sales', 'platform_id' => $this->kenya->id], $manager)->assertJsonPath('error.code', -32602);
        $this->rpc(['stream' => 'content_sales', 'country' => 'Atlantis'])->assertJsonPath('error.code', -32602);
        $this->rpc(['stream' => 'content_sales', 'bucket' => 'hour'])->assertJsonPath('error.code', -32602);
        $this->rpc(['stream' => 'invented'], null, false)->assertJsonPath('error.code', -32602);
    }

    public function test_each_payment_uses_its_own_days_official_rate_and_the_source_is_named(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 4)->setTime(18, 12));
        $tanzania = Platform::factory()->create(['name' => 'Tanzania', 'country' => 'Tanzania', 'currency_code' => 'TZS']);
        $uganda = Platform::factory()->create(['name' => 'Uganda', 'country' => 'Uganda', 'currency_code' => 'UGX']);
        $rate = fn (string $provider, string $currency, string $date, float $perUsd, ?string $bank = null) => DB::table('reporting_fx_rates')->insert([
            'provider' => $provider, 'source_currency' => $currency, 'target_currency' => 'USD', 'rate_date' => $date, 'rate' => round(1 / $perUsd, 10),
            'metadata' => json_encode(['authority_name' => $bank]), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $rate('official', 'TZS', '2026-12-03', 2681.0514, 'Bank of Tanzania');
        $rate('official', 'TZS', '2026-12-04', 2680.544, 'Bank of Tanzania');
        $rate('currencyapi', 'TZS', '2026-12-03', 2658);
        $rate('currencyapi', 'UGX', '2026-12-03', 4290);
        foreach ([10000, 10000] as $amount) {
            $this->payment($tanzania, 'visitor_contact_unlock', $amount, ['completed_at' => '2026-12-03 10:00:00']);
        }
        foreach ([15000, 15000, 15000, 15000, 15000, 15000, 15000, 15000, 15000] as $amount) {
            $this->payment($tanzania, 'visitor_contact_unlock', $amount, ['completed_at' => '2026-12-04 10:00:00']);
        }
        $this->payment($uganda, 'visitor_contact_unlock', 42900, ['completed_at' => '2026-12-04 10:00:00']);

        $data = $this->rpc(['stream' => 'contact_unlocks', 'from' => '2026-12-03', 'to' => '2026-12-04'])->assertOk()->json('result.structuredContent.data');

        $byCountry = collect($data['streams'][0]['countries'])->keyBy('country');
        $this->assertSame(11, $byCountry['Tanzania']['transactions']['successful']);
        $this->assertEquals(['TZS' => 155000], $byCountry['Tanzania']['gross_sales']['local']);
        $this->assertEqualsWithDelta(57.82, $byCountry['Tanzania']['gross_sales']['usd'], 0.05);

        $rates = collect($data['streams'][0]['exchange_rates'])->keyBy('currency');
        $this->assertArrayNotHasKey('exchange_rates', $data, 'Top-level fields break connectors that cached the older output schema.');
        $this->assertSame(['official', 'Bank of Tanzania', '2026-12-03', '2026-12-04', 0],
            array_values(array_intersect_key($rates['TZS'], array_flip(['basis', 'source_name', 'rate_date_from', 'rate_date_to', 'carried_forward_days']))));
        $this->assertEqualsWithDelta(2680.6, $rates['TZS']['local_per_unit'], 0.1);
        $this->assertSame(['fallback', 'CurrencyAPI', 1], [$rates['UGX']['basis'], $rates['UGX']['source_name'], $rates['UGX']['carried_forward_days']]);
    }
}
