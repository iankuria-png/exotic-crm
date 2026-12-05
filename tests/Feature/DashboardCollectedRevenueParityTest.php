<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** The admin and CEO dashboards must report one Collected revenue figure for a window. */
class DashboardCollectedRevenueParityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 5)->setTime(9, 0)); // 12:00 EAT
        Http::preventStrayRequests();
        Sanctum::actingAs(User::factory()->create(['role' => 'admin', 'is_ceo' => true, 'status' => 'active']));
    }

    private function payment(Platform $platform, array $attributes = []): Payment
    {
        static $receipt = 0;

        return Payment::factory()->create(array_merge([
            'platform_id' => $platform->id, 'product_id' => null, 'amount' => 1000, 'currency' => 'KES', 'status' => 'completed',
            'source' => 'mpesa', 'provider_key' => 'kopokopo', 'provider_environment' => 'live',
            'record_classification' => 'live', 'purpose' => 'subscription',
            'completed_at' => '2026-12-01 08:00:00', 'created_at' => '2026-12-01 08:00:00',
            'transaction_reference' => 'PARITY-'.++$receipt,
        ], $attributes));
    }

    public function test_admin_collected_revenue_matches_ceo_card_for_the_same_window(): void
    {
        $kenya = Platform::factory()->create(['country' => 'Kenya', 'currency_code' => 'KES']);

        $this->payment($kenya, ['amount' => 1000]);                                          // subscription cash
        $this->payment($kenya, ['amount' => 300, 'purpose' => 'visitor_contact_unlock']);    // unlock cash: counted
        $this->payment($kenya, ['amount' => 200, 'purpose' => 'premium_content_sale']);      // content cash: counted
        $this->payment($kenya, ['amount' => 500, 'source' => 'wallet', 'provider_key' => null]); // wallet-paid: not new cash
        $this->payment($kenya, ['amount' => 700, 'transaction_reference' => 'SAME-RECEIPT']); // repeated receipt: removed
        $this->payment($kenya, ['amount' => 700, 'transaction_reference' => 'SAME-RECEIPT']);
        $this->payment($kenya, ['amount' => 0, 'source' => 'free_trial', 'provider_key' => null]); // free trial: not a payment
        $this->payment($kenya, ['amount' => 50, 'completed_at' => '2026-11-27 22:30:00', 'created_at' => '2026-11-27 22:30:00']); // 01:30 EAT 28 Nov: in
        $this->payment($kenya, ['amount' => 80, 'completed_at' => '2026-12-04 21:30:00', 'created_at' => '2026-12-04 21:30:00']); // 00:30 EAT 5 Dec: out
        $this->payment($kenya, ['amount' => 400, 'completed_at' => '2026-11-24 08:00:00', 'created_at' => '2026-11-24 08:00:00']); // prior window

        $admin = $this->getJson("/api/crm/dashboard?platform_id={$kenya->id}&from=2026-11-28&to=2026-12-04")->assertOk();
        $ceo = $this->getJson("/api/crm/dashboard/ceo/product-revenue?platform_id={$kenya->id}&horizon=custom&from=2026-11-28&to=2026-12-04")->assertOk();

        $this->assertEquals(1550, $admin->json('kpis.revenue_window'));
        $this->assertEquals(1550, $ceo->json('selected.native.KES'));
        $this->assertSame(4, $admin->json('kpis.collected_payments_window'));
        $this->assertSame($ceo->json('selected.payments_count'), $admin->json('kpis.collected_payments_window'));
        $this->assertEquals(387.5, $admin->json('kpis.average_ticket_window'));
        $this->assertEquals(400, $admin->json('kpis.revenue_previous_window'));
        // No stored FX rate in this fixture: the CEO card's USD change is null, so the
        // admin card falls back to the shared native currency: (1550 - 400) / 400.
        $this->assertNull($ceo->json('selected.change_percent'));
        $this->assertEquals(287.5, $admin->json('kpis.revenue_delta_percent'));
        $this->assertSame('collected_cash_all_products', $admin->json('kpis.revenue_basis'));
    }

    public function test_market_scope_and_mixed_currencies_stay_separate(): void
    {
        $kenya = Platform::factory()->create(['country' => 'Kenya', 'currency_code' => 'KES']);
        $ghana = Platform::factory()->create(['country' => 'Ghana', 'currency_code' => 'GHS']);
        $this->payment($kenya, ['amount' => 1000]);
        $this->payment($ghana, ['amount' => 220, 'currency' => 'GHS']);

        $this->getJson("/api/crm/dashboard?platform_id={$kenya->id}&from=2026-11-28&to=2026-12-04")
            ->assertOk()->assertJsonPath('kpis.revenue_window_breakdown', ['KES' => 1000]);

        $all = $this->getJson('/api/crm/dashboard?from=2026-11-28&to=2026-12-04')->assertOk();
        $all->assertJsonPath('kpis.revenue_window', null)
            ->assertJsonPath('kpis.revenue_is_mixed', true)
            ->assertJsonPath('kpis.average_ticket_window', null)
            ->assertJsonPath('kpis.collected_payments_window', 2);
        $this->assertEquals(['GHS' => 220, 'KES' => 1000], $all->json('kpis.revenue_window_breakdown'));
    }
}
