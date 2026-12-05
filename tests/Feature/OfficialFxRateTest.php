<?php

namespace Tests\Feature;

use App\Models\Payment;
use App\Models\Platform;
use App\Models\ReportingFxRate;
use App\Services\OfficialFxRateService;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class OfficialFxRateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-05 06:00:00');
        Platform::factory()->create(['country' => 'Tanzania', 'currency_code' => 'TZS']);
    }

    public function test_it_asks_one_bank_for_one_currency_and_stores_the_published_rate(): void
    {
        Http::fake(['api.frankfurter.dev/*' => Http::response([
            ['date' => '2026-12-03', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 2681.0514],
            ['date' => '2026-12-04', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 2680.544],
        ])]);

        $result = app(OfficialFxRateService::class)->refresh();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request['providers'] === 'BOTA' && $request['quotes'] === 'TZS'
            && $request['base'] === 'USD' && $request['from'] === '2026-12-01' && $request['to'] === '2026-12-05');
        $this->assertSame(2, $result['stored']);
        $rate = ReportingFxRate::query()->where('provider', 'official')->whereDate('rate_date', '2026-12-04')->sole();
        $this->assertSame('0.0003730586', $rate->rate);
        $this->assertSame('Bank of Tanzania', $rate->metadata['authority_name']);
        $this->assertSame(2680.544, $rate->metadata['units_per_usd']);
    }

    public function test_a_stored_rate_is_never_changed_and_the_window_reopens_from_the_last_one(): void
    {
        $this->official('TZS', '2026-12-04', 0.0003730586);
        Http::fake(['api.frankfurter.dev/*' => Http::response([
            ['date' => '2026-12-04', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 9999],
            ['date' => '2026-12-05', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 2681.539],
        ])]);

        app(OfficialFxRateService::class)->refresh();

        $this->assertSame(['0.0003730586', '0.0003729202'], ReportingFxRate::query()->orderBy('rate_date')->pluck('rate')->all());
    }

    public function test_rates_before_the_start_date_and_unusable_values_are_ignored(): void
    {
        Http::fake(['api.frankfurter.dev/*' => Http::response([
            ['date' => '2026-11-30', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 2678.5],
            ['date' => '2026-12-02', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 0],
            ['date' => '2026-12-03', 'base' => 'USD', 'quote' => 'KES', 'rate' => 130.2],
            ['date' => '2026-12-06', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 2700],
        ])]);

        app(OfficialFxRateService::class)->refresh('2026-01-01');

        $this->assertSame(0, ReportingFxRate::query()->count());
    }

    public function test_one_bank_failing_does_not_stop_the_others(): void
    {
        Platform::factory()->create(['country' => 'Kenya', 'currency_code' => 'KES']);
        Http::fake(fn (Request $request) => $request['quotes'] === 'KES'
            ? Http::response('unavailable', 500)
            : Http::response([['date' => '2026-12-04', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 2680.544]]));

        $result = app(OfficialFxRateService::class)->refresh();

        $this->assertSame(1, $result['stored']);
        $this->assertSame(['KES'], array_keys($result['failed']));
    }

    public function test_dry_run_reports_without_storing(): void
    {
        Http::fake(['api.frankfurter.dev/*' => Http::response([['date' => '2026-12-04', 'base' => 'USD', 'quote' => 'TZS', 'rate' => 2680.544]])]);

        $this->artisan('crm:refresh-official-rates', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame(0, ReportingFxRate::query()->count());
    }

    public function test_an_earning_currency_without_a_recent_official_rate_is_reported_once_a_day(): void
    {
        Payment::factory()->create(['platform_id' => Platform::query()->value('id'), 'currency' => 'TZS', 'created_at' => now()]);
        $this->official('TZS', '2026-11-20', 0.0003730586);
        Http::fake(['api.frankfurter.dev/*' => Http::response([])]);
        Log::spy();

        app(OfficialFxRateService::class)->refresh();
        app(OfficialFxRateService::class)->refresh();

        Log::shouldHaveReceived('error')->once()->withArgs(fn ($event, $context) => $event === 'reporting_fx.official_rates_overdue' && $context['currencies'] === ['TZS']);
    }

    public function test_it_runs_every_six_hours_in_the_background(): void
    {
        $event = collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'crm:refresh-official-rates'));

        $this->assertNotNull($event);
        $this->assertSame('12 */6 * * *', $event->expression);
        $this->assertTrue($event->runInBackground);
        $this->assertTrue($event->withoutOverlapping);
    }

    private function official(string $currency, string $date, float $rate): void
    {
        ReportingFxRate::query()->create(['provider' => 'official', 'source_currency' => $currency, 'target_currency' => 'USD',
            'rate_date' => $date, 'rate' => $rate, 'fetched_at' => now(), 'metadata' => ['authority_name' => 'Bank of Tanzania']]);
    }
}
