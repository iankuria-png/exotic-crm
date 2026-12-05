<?php

namespace App\Services;

use App\Models\ReportingFxRate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Central bank reference rates for USD reporting.
 *
 * Frankfurter republishes each bank's own figures. Without naming one bank it returns a blend of
 * many, and several banks in one request are blended too, so each currency is its own request.
 * A published rate is stored once and never changed.
 */
class OfficialFxRateService
{
    public const PROVIDER = 'official';

    /** Banks publish late or skip holidays, so every run looks back this far for rates it missed. */
    private const LOOKBACK_DAYS = 5;

    public function __construct(
        private readonly ReportingFxRefreshService $markets
    ) {}

    /**
     * @return array{stored: int, rates: array<int, array{currency: string, date: string, units_per_usd: float, authority: string}>, failed: array<string, string>}
     */
    public function refresh(?string $from = null, bool $dryRun = false): array
    {
        $usage = $this->markets->currencyUsage('USD');
        $authorities = array_intersect_key((array) config('services.reporting_fx.official.authorities'), array_flip($usage['all']));
        $result = ['stored' => 0, 'rates' => [], 'failed' => []];

        foreach ($authorities as $currency => [$key, $name]) {
            $known = ReportingFxRate::query()->where('provider', self::PROVIDER)->where('target_currency', 'USD')
                ->where('source_currency', $currency)->get(['rate_date'])
                ->map(fn (ReportingFxRate $rate) => $rate->rate_date->toDateString());

            try {
                $published = $this->fetch($currency, $key, $this->startDate($from, $known->max()));
            } catch (\Throwable $e) {
                $result['failed'][$currency] = class_basename($e);

                continue;
            }

            foreach ($published as $date => $units) {
                if ($known->contains($date)) {
                    continue;
                }
                $result['rates'][] = ['currency' => $currency, 'date' => $date, 'units_per_usd' => $units, 'authority' => $name];
                if ($dryRun) {
                    continue;
                }
                ReportingFxRate::query()->create([
                    'provider' => self::PROVIDER,
                    'source_currency' => $currency,
                    'target_currency' => 'USD',
                    'rate_date' => $date,
                    'rate' => round(1 / $units, 10),
                    'fetched_at' => now(),
                    'metadata' => ['authority' => $key, 'authority_name' => $name, 'units_per_usd' => $units, 'via' => 'frankfurter'],
                ]);
                $result['stored']++;
            }
        }

        if (! $dryRun) {
            $this->reportOverdue(array_values(array_intersect($usage['in_use'], array_keys($authorities))), $result['failed']);
        }

        return $result;
    }

    private function startDate(?string $requested, ?string $latestStored): string
    {
        $earliest = (string) config('services.reporting_fx.official.from');
        $lookback = now('UTC')->subDays(self::LOOKBACK_DAYS)->toDateString();

        return max($earliest, $requested ?? ($latestStored === null ? $earliest : min($latestStored, $lookback)));
    }

    /**
     * @return array<string, float> units of the currency per US dollar, by publication date
     */
    private function fetch(string $currency, string $authority, string $from): array
    {
        $today = now('UTC')->toDateString();
        $rows = Http::timeout(10)->acceptJson()
            ->get(rtrim((string) config('services.reporting_fx.official.base_url'), '/').'/rates', [
                'base' => 'USD', 'quotes' => $currency, 'from' => $from, 'to' => $today, 'providers' => $authority,
            ])->throw()->json();

        $published = [];
        foreach ((array) $rows as $row) {
            $date = (string) data_get($row, 'date');
            $units = (float) data_get($row, 'rate');
            if (data_get($row, 'quote') === $currency && $units > 0 && $date >= $from && $date <= $today) {
                $published[$date] = $units;
            }
        }

        return $published;
    }

    /**
     * @param  array<int, string>  $currencies  earning currencies that have an official source
     * @param  array<string, string>  $failed
     */
    private function reportOverdue(array $currencies, array $failed): void
    {
        $recent = ReportingFxRate::query()->where('provider', self::PROVIDER)->whereIn('source_currency', $currencies)
            ->whereDate('rate_date', '>=', Carbon::now('UTC')->subDays(self::LOOKBACK_DAYS)->toDateString())
            ->distinct()->pluck('source_currency')->all();
        $overdue = array_values(array_diff($currencies, $recent));

        // Reports fall back to the market rate and say so; staff only need telling once a day.
        if ($overdue !== [] && Cache::add('reporting_fx.official_rates_overdue', true, now()->addHours(20))) {
            Log::error('reporting_fx.official_rates_overdue', ['currencies' => $overdue, 'failed' => $failed]);
        }
    }
}
