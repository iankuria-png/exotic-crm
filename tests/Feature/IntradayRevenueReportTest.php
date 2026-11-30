<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\IntradayRevenueReportService;
use App\Services\Mcp\RevenueReportingService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class IntradayRevenueReportTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'intraday_test', 'database.connections.intraday_test' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => false],
            'mcp.enabled' => true, 'mcp.waves.contracts' => true]);
        DB::purge('intraday_test');
        Http::preventStrayRequests();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-11-30T09:00:00Z'));
        Schema::create('platforms', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('country');
            $t->string('currency_code', 3);
        });
        Schema::create('payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('platform_id');
            $t->decimal('amount', 14, 2);
            $t->string('currency', 3)->nullable();
            foreach (['status', 'purpose', 'source', 'provider_key', 'provider_environment', 'record_classification', 'reconciliation_state', 'resolution_code', 'subscription_lifecycle', 'reference_root', 'transaction_reference', 'reference_number'] as $name) {
                $t->string($name, match ($name) {
                    'provider_key' => 30, 'provider_environment' => 20, default => 255,
                })->nullable();
            }
            foreach (['manual_payment_bundle_id', 'wallet_transaction_id', 'reference_sequence', 'deal_id'] as $name) {
                $t->unsignedBigInteger($name)->nullable();
            }
            foreach (['completed_at', 'confirmed_at', 'created_at'] as $name) {
                $t->dateTime($name)->nullable();
            }
            $t->json('payment_data')->nullable();
            $t->json('raw_payload')->nullable();
        });
        Schema::create('manual_payment_bundles', function (Blueprint $t) {
            $t->id();
            $t->string('status');
        });
        Schema::create('collection_sales_sessions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('bundle_id');
        });
        Schema::create('collection_sales_items', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('payment_id');
            $t->string('state');
            $t->dateTime('verified_at')->nullable();
        });
        Schema::create('integration_settings', function (Blueprint $t) {
            $t->id();
            $t->string('key');
            $t->json('value')->nullable();
        });
        Schema::create('reporting_fx_rates', function (Blueprint $t) {
            $t->id();
            $t->string('provider');
            $t->string('source_currency');
            $t->string('target_currency');
            $t->date('rate_date');
            $t->decimal('rate', 20, 10);
            $t->dateTime('fetched_at')->nullable();
            $t->json('metadata')->nullable();
        });
        Schema::create('user_platforms', function (Blueprint $t) {
            $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('platform_id');
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
        });
        Schema::create('deals', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('assigned_to')->nullable();
        });
        DB::table('users')->insert([['id' => 7, 'name' => 'Alex'], ['id' => 8, 'name' => 'Chris']]);
        DB::table('deals')->insert([['id' => 70, 'assigned_to' => 7], ['id' => 80, 'assigned_to' => 8]]);
        DB::table('platforms')->insert([
            ['id' => 5, 'name' => 'Uganda', 'country' => 'Uganda', 'currency_code' => 'UGX'],
            ['id' => 16, 'name' => 'Second Uganda', 'country' => 'Uganda', 'currency_code' => 'UGX'],
            ['id' => 1, 'name' => 'Kenya', 'country' => 'Kenya', 'currency_code' => 'KES'],
        ]);
        $this->admin = new User(['role' => 'admin', 'status' => 'active']);
        $this->admin->id = 999;
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        DB::disconnect('intraday_test');
        parent::tearDown();
    }

    private function payment(array $attributes = []): int
    {
        static $sequence = 0;

        return DB::table('payments')->insertGetId(array_merge([
            'platform_id' => 5, 'amount' => 100, 'currency' => 'USD', 'status' => 'completed', 'purpose' => 'subscription',
            'source' => 'gateway', 'provider_key' => 'test_provider', 'provider_environment' => 'live', 'record_classification' => 'live',
            'completed_at' => '2026-11-12 17:00:00', 'created_at' => '2026-11-12 16:00:00',
            'transaction_reference' => 'RECEIPT-'.(++$sequence), 'payment_data' => '{}', 'raw_payload' => '{}',
        ], $attributes));
    }

    private function arguments(array $extra = []): array
    {
        return $extra + ['from' => '2026-11-12T20:00:00+03:00', 'to' => '2026-11-13T05:09:00+03:00'];
    }

    private function report(array $arguments = [], ?User $user = null): array
    {
        return app(IntradayRevenueReportService::class)->report($this->arguments($arguments), $user ?? $this->admin);
    }

    public function test_unfiltered_cash_and_services_match_exact_mcp_and_keep_visitor_products_separate(): void
    {
        $this->payment(['amount' => 100, 'deal_id' => 70]);
        $this->payment(['amount' => 30, 'purpose' => 'visitor_contact_unlock', 'deal_id' => 70]);
        $this->payment(['amount' => 50, 'source' => 'wallet', 'provider_key' => null, 'deal_id' => 70]);
        $this->payment(['amount' => 10, 'source' => null, 'provider_key' => null]);
        $report = $this->report();
        $mcp = app(RevenueReportingService::class)->report($this->arguments(), $this->admin);
        $selected = $report['windows'][0];
        $this->assertSame($mcp['new_cash']['normalized_total'], $selected['new_cash']['normalized_total']);
        $this->assertSame(130.0, (float) $selected['new_cash']['normalized_total']);
        $this->assertSame(190.0, (float) $selected['earned_services']['normalized_total']);
        $this->assertSame(2, $selected['new_cash']['payments_count']);
        $this->assertSame(4, $selected['earned_services']['payments_count']);
        $this->assertSame(30.0, (float) $selected['visitor_unlocks']['new_cash']['normalized_total']);
        $this->assertSame(100.0, (float) $selected['subscription_revenue']['new_cash']['normalized_total']);
        $this->assertCount(2, $selected['employees']);
        $this->assertSame('Unassigned', $selected['employees'][1]['name']);
        $this->assertSame('Alex', $selected['employees'][0]['name']);
        $this->assertSame(150.0, (float) $selected['employees'][0]['earned_services']['normalized_total']);
        $this->assertArrayNotHasKey('_rows', $report);
        $this->assertStringNotContainsString('RECEIPT-', json_encode($report));
    }

    public function test_exact_start_end_and_overnight_comparisons_use_same_duration(): void
    {
        $this->payment(['completed_at' => '2026-11-12 16:59:59']);
        $this->payment(['completed_at' => '2026-11-12 17:00:00', 'amount' => 110]);
        $this->payment(['completed_at' => '2026-11-13 02:08:59', 'amount' => 90]);
        $this->payment(['completed_at' => '2026-11-13 02:09:00']);
        $this->payment(['completed_at' => '2026-11-05 17:00:00', 'amount' => 50]);
        $this->payment(['completed_at' => '2026-11-06 02:08:59', 'amount' => 50]);
        $this->payment(['completed_at' => '2026-11-06 02:09:00']);
        $report = $this->report(['compare_dates' => ['2026-11-05']]);
        $this->assertSame(200.0, (float) $report['windows'][0]['new_cash']['normalized_total']);
        $this->assertSame(100.0, (float) $report['windows'][1]['new_cash']['normalized_total']);
        $this->assertSame(100.0, $report['windows'][1]['selected_cash_change_percent']);
        $this->assertSame('2026-11-06T05:09:00+03:00', $report['windows'][1]['window']['to_local']);
    }

    public function test_country_platform_employee_method_and_category_filters_intersect(): void
    {
        $this->payment(['amount' => 12, 'deal_id' => 70]);
        $this->payment(['amount' => 16, 'deal_id' => 80]);
        $this->payment(['amount' => 21, 'deal_id' => 70, 'provider_key' => 'other']);
        $this->payment(['amount' => 25, 'deal_id' => 70, 'purpose' => 'visitor_contact_unlock']);
        $this->payment(['amount' => 41, 'platform_id' => 16, 'deal_id' => 70]);
        $this->payment(['amount' => 51, 'platform_id' => 1, 'deal_id' => 70]);
        $report = $this->report(['country' => 'Uganda', 'platform_id' => 5, 'employee_id' => 7, 'method' => 'test_provider', 'category' => 'subscription']);
        $selected = $report['windows'][0];
        $this->assertSame(12.0, (float) $selected['new_cash']['normalized_total']);
        $this->assertSame(1, $selected['coverage']['included_service_payment_records']);
        $this->assertSame('Uganda', $selected['countries'][0]['country']);
        $this->assertSame([5], array_column($selected['platforms'], 'platform_id'));
        $this->assertCount(2, $report['options']['employees']);
        $this->assertSame(['other', 'test_provider'], $report['options']['methods']);
    }

    public function test_filtered_missing_fx_and_unknown_funding_do_not_contaminate_other_filters(): void
    {
        $this->payment(['amount' => 12, 'deal_id' => 70]);
        $this->payment(['amount' => 1500, 'currency' => 'UGX', 'deal_id' => 80]);
        $this->payment(['amount' => 15, 'source' => null, 'provider_key' => null, 'deal_id' => 80]);
        $unfiltered = $this->report()['windows'][0];
        $this->assertNull($unfiltered['new_cash']['normalized_total']);
        $this->assertSame(1, $unfiltered['coverage']['fx_missing_payment_count']);
        $this->assertSame(1, $unfiltered['coverage']['unknown_funding_count']);
        $filtered = $this->report(['employee_id' => 7])['windows'][0];
        $this->assertSame(12.0, (float) $filtered['new_cash']['normalized_total']);
        $this->assertSame(0, $filtered['coverage']['fx_missing_payment_count']);
        $this->assertSame(0, $filtered['coverage']['unknown_funding_count']);
    }

    public function test_retained_receipt_ambiguity_is_not_reintroduced_by_detail_filters(): void
    {
        $this->payment(['transaction_reference' => 'REPEAT', 'deal_id' => 70]);
        $this->payment(['transaction_reference' => 'REPEAT', 'deal_id' => 80, 'completed_at' => '2026-11-01 12:00:00']);
        $this->payment(['amount' => 25, 'deal_id' => 70]);
        $selected = $this->report(['employee_id' => 7])['windows'][0];
        $this->assertSame(25.0, (float) $selected['new_cash']['normalized_total']);
        $this->assertSame(1, $selected['coverage']['ambiguous_receipts_before_detail_filters']['payments_count']);
    }

    public function test_assigned_market_scope_restricts_totals_options_and_country_selection(): void
    {
        $this->payment(['amount' => 20, 'platform_id' => 1, 'deal_id' => 70]);
        $this->payment(['amount' => 400, 'platform_id' => 5, 'deal_id' => 80]);
        $sales = new User(['role' => 'sales', 'status' => 'active', 'assigned_market_ids' => [1]]);
        $sales->id = 55;
        $report = $this->report([], $sales);
        $this->assertSame(20.0, (float) $report['windows'][0]['new_cash']['normalized_total']);
        $this->assertSame([1], array_column($report['options']['platforms'], 'id'));
        $this->assertSame([7], array_column($report['options']['employees'], 'id'));
        $this->expectException(ValidationException::class);
        $this->report(['country' => 'Uganda'], $sales);
    }

    public function test_future_ends_and_windows_over_366_days_are_rejected(): void
    {
        foreach ([['to' => '2026-12-01T05:09:00+03:00'], ['compare_dates' => ['2026-12-05']], ['from' => '2025-01-01T00:00:00+03:00']] as $arguments) {
            try {
                $this->report($arguments);
                $this->fail('Invalid reporting bounds accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('to', $exception->errors());
            }
        }
    }

    public function test_endpoint_requires_authentication(): void
    {
        $this->getJson('/api/crm/reports/intraday?'.http_build_query($this->arguments()))->assertUnauthorized();
    }

    public function test_endpoint_preserves_report_roles_platform_scope_and_no_store(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        $this->payment(['amount' => 75]);
        $this->getJson('/api/crm/reports/intraday?'.http_build_query($this->arguments()))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('windows.0.new_cash.payments_count', 1);
        $marketing = new User(['role' => 'marketing', 'status' => 'active']);
        $marketing->id = 50;
        \Laravel\Sanctum\Sanctum::actingAs($marketing);
        $this->getJson('/api/crm/reports/intraday?'.http_build_query($this->arguments()))->assertForbidden();
        $sales = new User(['role' => 'sales', 'status' => 'active', 'assigned_market_ids' => [1]]);
        $sales->id = 51;
        \Laravel\Sanctum\Sanctum::actingAs($sales);
        $this->getJson('/api/crm/reports/intraday?'.http_build_query($this->arguments(['platform_id' => 5])))->assertForbidden();
    }

    public function test_endpoint_rejects_offsetless_invalid_duplicate_and_excessive_comparisons(): void
    {
        \Laravel\Sanctum\Sanctum::actingAs($this->admin);
        foreach ([['from' => '2026-11-12T20:00'], ['from' => '2026-02-30T20:00:00+03:00'], ['compare_dates' => ['2026-11-05', '2026-11-05']], ['compare_dates' => ['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04', '2026-11-05']]] as $arguments) {
            $this->getJson('/api/crm/reports/intraday?'.http_build_query($this->arguments($arguments)))->assertUnprocessable();
        }
    }

    public function test_invalid_canonical_parameters_become_crm_validation_errors(): void
    {
        $this->expectException(ValidationException::class);
        $this->report(['from' => 'invalid']);
    }
}
