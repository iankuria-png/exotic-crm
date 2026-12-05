<?php

namespace App\Services\Reporting;

use App\Services\Mcp\RevenueReportingQuery;
use App\Services\ReportingCurrencyService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Collected cash for a dashboard window, using the same definition as the CEO
 * dashboard's Collected revenue card and the MCP collections report: new cash
 * across every product, ambiguous repeated receipts removed, wallet-funded
 * purchases excluded, occurrence = completed_at → confirmed_at → created_at, and
 * calendar days in East Africa Time.
 */
final class CollectedCashWindow
{
    public const TIMEZONE = 'Africa/Nairobi';

    public function __construct(
        private readonly RevenueReportingQuery $query,
        private readonly ReportingCurrencyService $fx,
    ) {}

    /**
     * @param  array<int>|null  $platformIds  null = every platform
     * @return array{window: array, selected: array, prior: array, change_percent: float|null}
     */
    public function summarize(?array $platformIds, string $fromDate, string $toDate, string $targetCurrency): array
    {
        $now = CarbonImmutable::now(self::TIMEZONE);
        $from = CarbonImmutable::parse($fromDate, self::TIMEZONE)->startOfDay();
        $requestedEnd = CarbonImmutable::parse($toDate, self::TIMEZONE)->startOfDay()->addDay();
        $to = $requestedEnd->min($now)->max($from);
        // Equal elapsed intervals, including a partial current day (CEO policy).
        $priorFrom = $from->subDays((int) $from->diffInDays($requestedEnd));
        $priorTo = $priorFrom->addSeconds((int) $from->diffInSeconds($to));

        $rows = collect();
        if ($platformIds !== [] && $requestedEnd->gt($from)) {
            $fmt = fn (CarbonImmutable $at) => $at->utc()->format('Y-m-d H:i:s');
            $date = DB::connection()->getDriverName() === 'sqlite' ? 'date(occurred_at)' : 'DATE(occurred_at)';
            $bucket = "CASE WHEN occurred_at >= '{$fmt($from)}' THEN 'selected' ELSE 'prior' END";
            $rows = DB::query()->fromSub($this->query->rows(), 'collections')
                ->where('disposition', 'included')
                ->where('funding', 'new_cash')
                ->when(is_array($platformIds), fn ($q) => $q->whereIn('platform_id', $platformIds))
                ->where(fn ($q) => $q
                    // Selected rows run to the requested day end: nothing exists after now,
                    // and a receipt stamped in the request's own second is not dropped.
                    ->where(fn ($w) => $w->where('occurred_at', '>=', $fmt($from))->where('occurred_at', '<', $fmt($requestedEnd)))
                    ->orWhere(fn ($w) => $w->where('occurred_at', '>=', $fmt($priorFrom))->where('occurred_at', '<', $fmt($priorTo))))
                ->selectRaw("$bucket AS bucket, platform_id, country AS platform_country, currency, $date AS event_date")
                ->selectRaw('SUM(amount) AS amount, COUNT(*) AS payments_count')
                ->groupByRaw("$bucket, platform_id, country, currency, $date")
                ->get();
        }

        $selected = $this->totals($rows->where('bucket', 'selected'), $targetCurrency);
        $prior = $this->totals($rows->where('bucket', 'prior'), $targetCurrency);

        return [
            'window' => [
                'timezone' => self::TIMEZONE,
                'from' => $from->toIso8601String(), 'to' => $to->toIso8601String(),
                'prior_from' => $priorFrom->toIso8601String(), 'prior_to' => $priorTo->toIso8601String(),
            ],
            'selected' => $selected,
            'prior' => $prior,
            'change_percent' => $this->change($selected, $prior),
        ];
    }

    /** Reporting-currency change (CEO policy); one shared native currency when FX is unavailable. */
    private function change(array $selected, array $prior): ?float
    {
        [$current, $before] = [$selected['normalized']['normalized_total'], $prior['normalized']['normalized_total']];
        if ($current === null || $before === null) {
            $sameCurrency = $selected['currency_count'] === 1 && array_keys($selected['breakdown']) === array_keys($prior['breakdown']);
            [$current, $before] = $sameCurrency ? [$selected['scalar_amount'], $prior['scalar_amount']] : [null, null];
        }

        return $current !== null && $before > 0 ? round(100 * ($current - $before) / $before, 1) : null;
    }

    private function totals(Collection $rows, string $targetCurrency): array
    {
        $breakdown = $rows->groupBy('currency')
            ->map(fn (Collection $group) => round($group->sum(fn ($row) => (int) round(((float) $row->amount) * 100)) / 100, 2))
            ->sortKeys()->all();
        $count = count($breakdown);

        return [
            'breakdown' => $breakdown,
            'currency_count' => $count,
            'scalar_amount' => $count === 1 ? array_values($breakdown)[0] : null,
            'payments_count' => (int) $rows->sum('payments_count'),
            // Cached rates only: a dashboard refresh must never trigger a live FX fetch.
            'normalized' => $this->fx->normalizeEventRows($rows->map(fn ($row) => (object) [
                'platform_id' => $row->platform_id, 'platform_country' => $row->platform_country,
                'currency' => $row->currency, 'amount' => (float) $row->amount, 'event_date' => $row->event_date,
            ])->values()->all(), $targetCurrency, false),
        ];
    }
}
