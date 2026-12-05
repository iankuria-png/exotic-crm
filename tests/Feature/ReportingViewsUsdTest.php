<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Platform;
use App\Models\Product;
use App\Models\ReportingFxRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ReportingViewsUsdTest extends TestCase
{
    use RefreshDatabase;

    public function test_cfa_converts_in_the_mcp_rollup(): void
    {
        $senegal = $this->market('Senegal', 'XOF');
        $this->rate('XOF', 0.00165, '2026-12-03');
        $this->pay($senegal, 1000, 'CFA', '2026-12-04');

        $this->assertEqualsWithDelta(1.65, $this->rollup($senegal)->revenue_usd, 0.0001);
    }

    public function test_birr_alias_converts_in_the_mcp_rollup(): void
    {
        $ethiopia = $this->market('Ethiopia', 'ETB');
        $this->rate('ETB', 0.0062, '2026-12-04');
        $this->pay($ethiopia, 1000, 'BIR', '2026-12-04');

        $this->assertEqualsWithDelta(6.20, $this->rollup($ethiopia)->revenue_usd, 0.0001);
    }

    public function test_gambia_cfa_converts_in_the_ai_views(): void
    {
        $gambia = $this->market('Gambia', 'GMD');
        $this->rate('XOF', 0.00165, '2026-12-04');
        $this->pay($gambia, 2000, 'CFA', '2026-12-04');

        $row = DB::table('vw_payments_usd')->where('platform_id', $gambia->id)->first();
        $this->assertSame('XOF', $row->source_currency);
        $this->assertEqualsWithDelta(3.30, (float) $row->amount_usd, 0.0001);
        $this->assertEqualsWithDelta(3.30, $this->rollup($gambia)->revenue_usd, 0.0001);
    }

    public function test_usd_payments_need_no_rate(): void
    {
        $market = $this->market('Zimbabwe', 'USD');
        $this->pay($market, 25, 'USD', '2026-12-04');

        $this->assertEqualsWithDelta(25, $this->rollup($market)->revenue_usd, 0.0001);
        $this->assertSame(0, (int) $this->rollup($market)->payments_without_rate);
    }

    public function test_a_missing_rate_is_counted_and_never_treated_as_dollars(): void
    {
        $market = $this->market('Uganda', 'UGX');
        $this->pay($market, 50000, 'UGX', '2026-12-04');

        $this->assertNull(DB::table('vw_payments_usd')->where('platform_id', $market->id)->first()->amount_usd);
        foreach (['vw_mcp_revenue_rollup', 'vw_market_revenue'] as $view) {
            $row = DB::table($view)->where('platform_id', $market->id)->first();
            $this->assertNull($row->revenue_usd, $view);
            $this->assertSame(1, (int) $row->payments_without_rate, $view);
        }
    }

    public function test_an_old_rate_still_converts_where_history_has_gaps(): void
    {
        $kenya = $this->market('Kenya', 'KES');
        $this->rate('KES', 0.0077, '2026-03-01');
        $this->pay($kenya, 1000, 'KES', '2026-03-20');

        $this->assertEqualsWithDelta(7.70, $this->rollup($kenya)->revenue_usd, 0.0001);
    }

    public function test_the_official_rate_beats_a_newer_market_rate_until_it_is_too_old(): void
    {
        $tanzania = $this->market('Tanzania', 'TZS');
        $this->rate('TZS', 0.0004, '2026-12-03', 'official');
        $this->rate('TZS', 0.0005, '2026-12-04');
        $this->rate('TZS', 0.0006, '2026-12-12');
        $this->pay($tanzania, 10000, 'TZS', '2026-12-04');
        $this->pay($tanzania, 10000, 'TZS', '2026-12-12');

        $usd = DB::table('vw_mcp_revenue_rollup')->where('platform_id', $tanzania->id)->orderBy('revenue_date')->pluck('revenue_usd');
        $this->assertEqualsWithDelta(4.0, (float) $usd[0], 0.0001);
        $this->assertEqualsWithDelta(6.0, (float) $usd[1], 0.0001);
    }

    public function test_a_manual_rate_applies_only_to_its_own_date(): void
    {
        $tanzania = $this->market('Tanzania', 'TZS');
        $this->rate('TZS', 0.0004, '2026-12-03', 'official');
        $this->rate('TZS', 0.0009, '2026-12-03', 'manual');
        $this->pay($tanzania, 10000, 'TZS', '2026-12-03');
        $this->pay($tanzania, 10000, 'TZS', '2026-12-04');

        $usd = DB::table('vw_payments_usd')->where('platform_id', $tanzania->id)->orderBy('payment_date')->pluck('amount_usd');
        $this->assertEqualsWithDelta(9.0, (float) $usd[0], 0.0001);
        $this->assertEqualsWithDelta(4.0, (float) $usd[1], 0.0001);
    }

    private function rollup(Platform $platform): object
    {
        return DB::table('vw_mcp_revenue_rollup')->where('platform_id', $platform->id)->first();
    }

    private function market(string $country, string $currency): Platform
    {
        return Platform::factory()->create(['name' => $country, 'country' => $country, 'currency_code' => $currency]);
    }

    private function rate(string $currency, float $rate, string $date, string $provider = 'currencyapi'): void
    {
        ReportingFxRate::query()->create([
            'provider' => $provider, 'source_currency' => $currency, 'target_currency' => 'USD',
            'rate_date' => $date, 'rate' => $rate, 'fetched_at' => now(),
        ]);
    }

    private function pay(Platform $platform, float $amount, string $currency, string $date): void
    {
        Payment::factory()->create([
            'platform_id' => $platform->id,
            'product_id' => Product::factory()->create(['platform_id' => $platform->id])->id,
            'amount' => $amount, 'currency' => $currency, 'purpose' => 'subscription', 'status' => 'completed',
            'source' => 'gateway', 'provider_environment' => null, 'resolution_code' => null,
            'record_classification' => Payment::RECORD_CLASSIFICATION_LIVE, 'reconciliation_state' => 'open',
            'completed_at' => "{$date} 12:00:00", 'created_at' => "{$date} 12:00:00",
        ]);
    }
}
