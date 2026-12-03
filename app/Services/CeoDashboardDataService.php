<?php

namespace App\Services;

use App\Models\AgentGoal;
use App\Models\AgentGoalOverride;
use App\Models\Client;
use App\Models\ClientActiveSnapshot;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\Platform;
use App\Models\User;
use App\Services\Revenue\CollectedRevenueQuery;
use App\Services\Revenue\CustomerMixSegments;
use Carbon\Carbon;
use Carbon\CarbonTimeZone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CeoDashboardDataService
{
    /** Same product groups and keys as the revenue cards (CeoProductRevenueService). */
    private const RECENT_PAYMENT_PRODUCTS = [
        'subscription' => [Payment::PURPOSE_SUBSCRIPTION],
        'contact_unlock' => [Payment::PURPOSE_VISITOR_CONTACT_UNLOCK],
        'premium_content_sale' => [Payment::PURPOSE_PREMIUM_CONTENT_SALE],
        'send_love' => [Payment::PURPOSE_SEND_LOVE],
        'passes' => [Payment::PURPOSE_TOUR_PASS, Payment::PURPOSE_MONETIZE_PASS],
    ];

    public function __construct(
        private readonly ReportingCurrencyService $reportingCurrencyService,
        private readonly CollectedRevenueQuery $collectedRevenueQuery,
        private readonly PaymentRecoveryMetricService $paymentRecoveryMetricService,
        private readonly PaymentPresenter $paymentPresenter,
        private readonly ClientSyncRunService $clientSyncRunService,
        private readonly MarketHealthService $marketHealthService
    ) {}

    public function productRevenue(Request $request): array
    {
        return app(CeoProductRevenueService::class)->report($request);
    }

    public function summary(Request $request): array
    {
        $context = $this->context($request);
        $currentRevenue = $this->revenueTotal($context['from'], $context['to'], $context['platform_id'], $context['target_currency']);
        $priorRevenue = $this->revenueTotal($context['prior_from'], $context['prior_to'], $context['platform_id'], $context['target_currency']);
        $currentActive = $this->activeClientSnapshot($context['to'], $context['platform_id']);
        $startActive = $this->activeClientSnapshot($context['from']->copy()->subDay(), $context['platform_id']);
        $activeHistory = $this->activeClientSnapshotHistory($context);
        $currentCustomerMix = $this->customerRevenueMix($context['from'], $context['to'], $context['platform_id'], $context['target_currency']);
        $priorCustomerMix = $this->customerRevenueMix($context['prior_from'], $context['prior_to'], $context['platform_id'], $context['target_currency']);
        $platformIds = $context['platform_id'] ? [(int) $context['platform_id']] : null;
        $currentRecovery = $this->paymentRecoveryMetricService->compute($platformIds, $context['from'], $context['to']);
        $priorRecovery = $this->paymentRecoveryMetricService->compute($platformIds, $context['prior_from'], $context['prior_to']);
        // Insights only need the single leading market + top producer. Computing the *full*
        // market-pie and agent-performance here duplicated the two heaviest aggregations, which
        // the frontend already fetches as their own widgets; derive just the top row instead.
        $topMarket = $this->topMarketForInsight($context);
        $topAgent = $this->topAgentForInsight($context);
        $currentVisitorRevenue = $this->visitorUnlockRevenue($context['from'], $context['to'], $context['platform_id'], $context['target_currency']);
        $priorVisitorRevenue = $this->visitorUnlockRevenue($context['prior_from'], $context['prior_to'], $context['platform_id'], $context['target_currency']);

        return [
            'window' => $this->serializeWindow($context),
            'selected_market' => $context['platform'] ? $this->serializePlatform($context['platform']) : null,
            'metrics' => [
                'collected_revenue' => [
                    'label' => 'Collected Revenue',
                    'value' => $currentRevenue,
                    'prior_value' => $priorRevenue,
                    'delta_percent' => $this->percentDelta($currentRevenue['normalized_total'], $priorRevenue['normalized_total']),
                    'href' => '/payments',
                ],
                'active_clients' => [
                    'label' => 'Active Subscribers',
                    'value' => [
                        ...$currentActive,
                        'history' => $activeHistory,
                    ],
                    'prior_value' => $startActive,
                    'delta_percent' => $this->percentDelta($currentActive['count'], $startActive['count']),
                    'href' => '/clients',
                ],
                'new_user_revenue' => [
                    'label' => 'New User Revenue',
                    'value' => $currentCustomerMix['buckets']['new_active'],
                    'prior_value' => $priorCustomerMix['buckets']['new_active'],
                    'delta_percent' => $this->percentDelta($currentCustomerMix['buckets']['new_active']['normalized_amount'], $priorCustomerMix['buckets']['new_active']['normalized_amount']),
                    'href' => '/payments?customer_mix_segment=new_active',
                ],
                'existing_user_revenue' => [
                    'label' => 'Existing User Revenue',
                    'value' => $currentCustomerMix['buckets']['existing_active'],
                    'prior_value' => $priorCustomerMix['buckets']['existing_active'],
                    'delta_percent' => $this->percentDelta($currentCustomerMix['buckets']['existing_active']['normalized_amount'], $priorCustomerMix['buckets']['existing_active']['normalized_amount']),
                    'href' => '/payments?customer_mix_segment=existing_active',
                ],
                'failed_payment_recovery' => [
                    'label' => 'Failed Payment Recovery',
                    'value' => $currentRecovery,
                    'prior_value' => $priorRecovery,
                    'delta_percent' => $this->percentDelta($currentRecovery['payment_recovery_rate'], $priorRecovery['payment_recovery_rate']),
                    'href' => '/payments?recovery_tab=recovered',
                ],
            ],
            'customer_mix' => $currentCustomerMix,
            'visitor_revenue' => [
                ...$currentVisitorRevenue,
                'prior_normalized_total' => $priorVisitorRevenue['normalized_total'],
                'prior_payments_count' => $priorVisitorRevenue['payments_count'],
                'delta_percent' => $this->percentDelta($currentVisitorRevenue['normalized_total'], $priorVisitorRevenue['normalized_total']),
                'href' => '/visitors',
            ],
            'insights' => $this->insights($topMarket, $topAgent, $currentRevenue, $priorRevenue, $currentVisitorRevenue, $priorVisitorRevenue, $context),
        ];
    }

    public function marketPie(Request $request): array
    {
        $context = $this->context($request);
        $payments = $this->baseCollectedPayments($context['from'], $context['to'], $context['platform_id'])
            ->select([
                'id',
                'platform_id',
                'amount',
                'currency',
                'completed_at',
                'created_at',
                'provider_key',
                'source',
                'payment_data',
                'manual_payment_bundle_id',
                'match_confidence',
                'confirmed_by',
                'confirmed_at',
                'reconciliation_state',
                'transaction_reference',
                'reference_number',
            ])
            ->with([
                'platform:id,name,country,currency_code',
                'routingDecisions:id,payment_id,provider_type_key,execution_mode,environment,created_at',
                'providerTransactions:id,payment_id,provider_type_key,created_at,last_status_at',
                'manualSubmission:id,payment_id,manual_method_key,review_decision,reviewed_at',
            ])
            ->get();

        $rows = $payments->map(function (Payment $payment) use ($context) {
            $eventDate = $payment->completed_at ?: $payment->created_at;

            return (object) [
                'payment_id' => $payment->id,
                'platform_id' => $payment->platform_id,
                'platform_name' => $payment->platform?->name ?: 'Unassigned market',
                'platform_country' => $payment->platform?->country ?: '',
                'provider_key' => $payment->provider_key,
                'source' => $payment->source,
                'channel_key' => $this->paymentChannel($payment)['key'],
                'currency' => strtoupper((string) ($payment->currency ?: $payment->platform?->currency_code ?: $context['target_currency'])),
                'event_date' => $eventDate?->toDateString() ?: now()->toDateString(),
                'amount' => (float) $payment->amount,
                'payments_count' => 1,
            ];
        });

        $markets = $rows
            ->groupBy('platform_id')
            ->map(function (Collection $group) use ($context) {
                $normalized = $this->reportingCurrencyService->normalizeEventRows($group, $context['target_currency'], false);
                $sourceBreakdown = [];
                foreach ($group as $row) {
                    $currency = strtoupper((string) $row->currency);
                    $sourceBreakdown[$currency] = ($sourceBreakdown[$currency] ?? 0.0) + (float) $row->amount;
                }

                $channels = $group
                    ->groupBy('channel_key')
                    ->map(function (Collection $channelRows) use ($context) {
                        $channel = $this->paymentChannelFromKey((string) $channelRows->first()->channel_key);
                        $normalized = $this->reportingCurrencyService->normalizeEventRows($channelRows, $context['target_currency'], false);
                        $breakdown = [];

                        foreach ($channelRows as $row) {
                            $currency = strtoupper((string) $row->currency);
                            $breakdown[$currency] = ($breakdown[$currency] ?? 0.0) + (float) $row->amount;
                        }

                        return [
                            'key' => $channel['key'],
                            'label' => $channel['label'],
                            'description' => $channel['description'],
                            'source_breakdown' => $breakdown,
                            'normalized_total' => $normalized['normalized_total'],
                            'normalized_currency' => $normalized['normalized_currency'],
                            'payments_count' => (int) $channelRows->sum('payments_count'),
                        ];
                    })
                    ->sortByDesc(fn (array $channel) => $channel['normalized_total'] !== null
                        ? (float) $channel['normalized_total']
                        : (float) array_sum($channel['source_breakdown'] ?? []))
                    ->values();

                $market = [
                    'platform_id' => (int) $group->first()->platform_id,
                    'name' => (string) $group->first()->platform_name,
                    'country' => (string) $group->first()->platform_country,
                    'source_breakdown' => $sourceBreakdown,
                    'normalized_total' => $normalized['normalized_total'],
                    'normalized_currency' => $normalized['normalized_currency'],
                    'normalization_meta' => $normalized['normalization_meta'],
                    'payments_count' => (int) $group->sum('payments_count'),
                    'channels' => $channels->all(),
                ];

                $market['primary_channel'] = $channels->first();

                return $market;
            })
            ->sortByDesc(fn (array $market) => $market['normalized_total'] !== null
                ? (float) $market['normalized_total']
                : (float) array_sum($market['source_breakdown'] ?? []))
            ->values();

        // Native amounts are only comparable with each other when every market is in the
        // same currency — that is the single-market/no-FX case, where reporting natively
        // is right. The moment currencies are mixed, an unconverted native amount must be
        // excluded rather than substituted: the old `?? array_sum(source_breakdown)`
        // fallback counted CFA 10,000 as USD 10,000 and gave that market 89.7% of revenue.
        $nativeBasis = $this->nativeReportingBasis($markets);

        $valueFor = function (array $row) use ($nativeBasis): ?float {
            if ($row['normalized_total'] !== null) {
                return (float) $row['normalized_total'];
            }

            return $nativeBasis === null ? null : (float) array_sum($row['source_breakdown'] ?? []);
        };

        $total = (float) $markets->sum(fn (array $market) => $valueFor($market) ?? 0.0);
        $withShares = $markets->map(function (array $market) use ($total, $valueFor) {
            $value = $valueFor($market);
            $market['value'] = $value ?? 0.0;
            $market['fx_unresolved'] = $value === null;
            $market['share_percent'] = ($value !== null && $total > 0) ? round(($value / $total) * 100, 1) : 0.0;
            $market['channels'] = collect($market['channels'] ?? [])
                ->map(function (array $channel) use ($value, $valueFor) {
                    $channelValue = $valueFor($channel);
                    $channel['value'] = $channelValue ?? 0.0;
                    $channel['fx_unresolved'] = $channelValue === null;
                    $channel['share_percent'] = ($channelValue !== null && $value !== null && $value > 0)
                        ? round(($channelValue / $value) * 100, 1)
                        : 0.0;

                    return $channel;
                })
                ->values()
                ->all();

            return $market;
        });

        return [
            'window' => $this->serializeWindow($context),
            'selected_market' => $context['platform'] ? $this->serializePlatform($context['platform']) : null,
            'total' => $total,
            'channels' => $this->summarizeChannels($rows, $context['target_currency'], $total, $withShares),
            'markets' => $withShares->all(),
        ];
    }

    public function revenueTrend(Request $request): array
    {
        $context = $this->context($request);

        if (($context['bucket'] ?? null) === 'hour') {
            return $this->hourlyRevenueTrend($context);
        }

        $bucket = $this->resolveTrendBucket($request, $context['bucket']);
        $current = $this->bucketedRevenue($context['from'], $context['to'], $context['platform_id'], $context['target_currency'], $bucket);
        $prior = $this->bucketedRevenue($context['prior_from'], $context['prior_to'], $context['platform_id'], $context['target_currency'], $bucket);
        $priorValues = array_values($prior);

        $points = collect(array_values($current))->map(function (array $point, int $index) use ($priorValues) {
            $priorPoint = $priorValues[$index] ?? null;

            return [
                ...$point,
                'prior_label' => $priorPoint['label'] ?? null,
                'prior_value' => $priorPoint['value'] ?? null,
                'prior_payments_count' => $priorPoint['payments_count'] ?? 0,
                'prior_average_ticket' => $priorPoint['average_ticket'] ?? 0,
                'prior_source_breakdown' => $priorPoint['source_breakdown'] ?? [],
                'delta_percent' => $this->percentDelta($point['value'], $priorPoint['value'] ?? null),
            ];
        })->all();

        return [
            'window' => $this->serializeWindow($context),
            'bucket' => $bucket,
            'points' => $points,
        ];
    }

    public function peakHours(Request $request): array
    {
        $context = $this->context($request);
        $targetCurrency = $context['target_currency'];
        $timezone = (string) config('ceo.peak_hours_timezone', 'Africa/Nairobi');

        $rows = $this->peakHourRows($context['from'], $context['to'], $context['platform_id'], $targetCurrency);
        $priorRows = $this->peakHourRows($context['prior_from'], $context['prior_to'], $context['platform_id'], $targetCurrency);
        $agentRows = $this->weekdayAgentRows($context['from'], $context['to'], $context['platform_id'], $targetCurrency);

        $cells = [];
        for ($dow = 0; $dow < 7; $dow++) {
            for ($hour = 0; $hour < 24; $hour++) {
                $cells["{$dow}-{$hour}"] = [
                    'dow' => $dow,
                    'hour' => $hour,
                    'value' => 0.0,
                    'payments_count' => 0,
                    'source_breakdown' => [],
                    'normalization_meta' => null,
                ];
            }
        }

        $driver = DB::connection()->getDriverName();
        $groups = collect($rows)->groupBy(function ($row) use ($driver) {
            $dow = $this->normalizePeakHoursDow((int) $row->dow_raw, $driver);
            $hour = (int) $row->hour;

            return "{$dow}-{$hour}";
        });

        foreach ($groups as $key => $groupRows) {
            [$dow, $hour] = array_map('intval', explode('-', (string) $key, 2));
            $eventRows = $groupRows->map(function ($row) {
                // Carry platform context + the payment's own UTC event date so context-dependent
                // currencies (e.g. CFA → XOF/XAF) resolve and FX matches the Collected Revenue
                // card; otherwise any cell containing such a payment normalises to zero.
                return (object) [
                    'event_date' => (string) $row->event_date,
                    'currency' => strtoupper((string) $row->currency),
                    'amount' => (float) $row->amount,
                    'platform_id' => $row->platform_id,
                    'platform_country' => $row->platform_country,
                    'platform_name' => $row->platform_name,
                ];
            });
            $normalized = $this->reportingCurrencyService->normalizeEventRows($eventRows, $targetCurrency, false);

            $cells[$key] = [
                'dow' => $dow,
                'hour' => $hour,
                'value' => (float) ($normalized['normalized_total'] ?? 0),
                'payments_count' => (int) $groupRows->sum('payments_count'),
                'source_breakdown' => $normalized['source_breakdown'] ?? [],
                'normalization_meta' => $normalized['normalization_meta'] ?? null,
            ];
        }

        $cellValues = array_values($cells);
        $total = round((float) array_sum(array_column($cellValues, 'value')), 2);
        $totalPayments = (int) array_sum(array_column($cellValues, 'payments_count'));
        $activeHours = count(array_filter($cellValues, fn (array $cell) => (float) $cell['value'] > 0));
        $peak = collect($cellValues)
            ->sortByDesc(fn (array $cell) => [(float) $cell['value'], (int) $cell['payments_count']])
            ->first();

        return [
            'window' => $this->serializeWindow($context),
            'target_currency' => $targetCurrency,
            'timezone' => $timezone,
            'cells' => $cellValues,
            'peak' => $peak,
            'total_normalized' => $total,
            'total_payments' => $totalPayments,
            'avg_per_active_hour' => $activeHours > 0 ? round($total / $activeHours, 2) : 0.0,
            'weekdays' => $this->weekdaySummaries($rows, $priorRows, $agentRows, $context, $targetCurrency),
        ];
    }

    private function peakHourRows(Carbon $from, Carbon $to, ?int $platformId, string $targetCurrency): Collection
    {
        return $this->baseCollectedPayments($from, $to, $platformId)
            ->leftJoin('platforms', 'platforms.id', '=', 'payments.platform_id')
            ->selectRaw($this->dowExpressionRaw().' as dow_raw')
            ->selectRaw($this->hourExpression().' as hour')
            ->selectRaw($this->dateExpression().' as event_date')
            ->selectRaw($this->localDateExpression().' as local_date')
            ->selectRaw('payments.platform_id as platform_id')
            ->selectRaw('platforms.name as platform_name')
            ->selectRaw('platforms.country as platform_country')
            ->selectRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}') as currency")
            ->selectRaw('SUM(payments.amount) as amount')
            ->selectRaw('COUNT(*) as payments_count')
            ->groupByRaw($this->dowExpressionRaw())
            ->groupByRaw($this->hourExpression())
            ->groupByRaw($this->dateExpression())
            ->groupByRaw($this->localDateExpression())
            ->groupBy('payments.platform_id', 'platforms.name', 'platforms.country')
            ->groupByRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}')")
            ->get();
    }

    private function weekdayAgentRows(Carbon $from, Carbon $to, ?int $platformId, string $targetCurrency): Collection
    {
        return $this->baseCollectedPayments($from, $to, $platformId)
            ->join('deals', 'deals.id', '=', 'payments.deal_id')
            ->join('users', 'users.id', '=', 'deals.assigned_to')
            ->leftJoin('platforms', 'platforms.id', '=', 'payments.platform_id')
            ->whereNotNull('deals.assigned_to')
            ->selectRaw($this->dowExpressionRaw().' as dow_raw')
            ->selectRaw($this->dateExpression().' as event_date')
            ->selectRaw('deals.assigned_to as agent_id')
            ->selectRaw('users.name as agent_name')
            ->selectRaw('users.role as agent_role')
            ->selectRaw('payments.platform_id as platform_id')
            ->selectRaw('platforms.name as platform_name')
            ->selectRaw('platforms.country as platform_country')
            ->selectRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}') as currency")
            ->selectRaw('SUM(payments.amount) as amount')
            ->selectRaw('COUNT(*) as payments_count')
            ->groupByRaw($this->dowExpressionRaw())
            ->groupByRaw($this->dateExpression())
            ->groupBy('deals.assigned_to', 'users.name', 'users.role', 'payments.platform_id', 'platforms.name', 'platforms.country')
            ->groupByRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}')")
            ->get();
    }

    private function weekdaySummaries(Collection $rows, Collection $priorRows, Collection $agentRows, array $context, string $targetCurrency): array
    {
        $driver = DB::connection()->getDriverName();
        $labels = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        $occurrences = $this->weekdayOccurrenceDates($context);
        $currentByDow = $rows->groupBy(fn ($row) => $this->normalizePeakHoursDow((int) $row->dow_raw, $driver));
        $priorByDow = $priorRows->groupBy(fn ($row) => $this->normalizePeakHoursDow((int) $row->dow_raw, $driver));
        $agentsByDow = $agentRows->groupBy(fn ($row) => $this->normalizePeakHoursDow((int) $row->dow_raw, $driver));

        return collect(range(0, 6))->map(function (int $dow) use ($labels, $occurrences, $currentByDow, $priorByDow, $agentsByDow, $targetCurrency) {
            $currentRows = collect($currentByDow->get($dow, collect()));
            $priorRows = collect($priorByDow->get($dow, collect()));
            $agentRows = collect($agentsByDow->get($dow, collect()));
            $current = $this->normalizedSummaryForRows($currentRows, $targetCurrency);
            $prior = $this->normalizedSummaryForRows($priorRows, $targetCurrency);
            $activeDates = $currentRows
                ->filter(fn ($row) => (float) $row->amount > 0)
                ->pluck('local_date')
                ->filter()
                ->map(fn ($date) => (string) $date)
                ->unique()
                ->values();
            $weekdayDates = $occurrences[$dow] ?? [];
            $gapDates = collect($weekdayDates)
                ->reject(fn (string $date) => $activeDates->contains($date))
                ->values()
                ->all();

            return [
                'dow' => $dow,
                'label' => $labels[$dow],
                'value' => $current['normalized_total'],
                'payments_count' => $current['payments_count'],
                'average_ticket' => $current['average_ticket'],
                'source_breakdown' => $current['source_breakdown'],
                'normalization_meta' => $current['normalization_meta'],
                'occurrences' => count($weekdayDates),
                'active_days' => $activeDates->count(),
                'gap_count' => count($gapDates),
                'gap_dates' => array_slice($gapDates, 0, 6),
                'baseline' => [
                    'value' => $prior['normalized_total'],
                    'payments_count' => $prior['payments_count'],
                    'average_ticket' => $prior['average_ticket'],
                    'source_breakdown' => $prior['source_breakdown'],
                    'normalization_meta' => $prior['normalization_meta'],
                ],
                'delta_percent' => $this->percentDelta($current['normalized_total'], $prior['normalized_total']),
                'trend_direction' => $this->trendDirection($current['normalized_total'], $prior['normalized_total']),
                'top_agent' => $this->topWeekdayAgent($agentRows, $targetCurrency),
                'top_country' => $this->topWeekdayCountry($currentRows, $targetCurrency),
            ];
        })->all();
    }

    private function normalizedSummaryForRows(Collection $rows, string $targetCurrency): array
    {
        $normalized = $this->reportingCurrencyService->normalizeEventRows($rows, $targetCurrency, false);
        $paymentsCount = (int) $rows->sum('payments_count');
        $total = (float) ($normalized['normalized_total'] ?? 0);

        return [
            'normalized_total' => $total,
            'payments_count' => $paymentsCount,
            'average_ticket' => $paymentsCount > 0 ? round($total / $paymentsCount, 2) : 0.0,
            'source_breakdown' => $normalized['source_breakdown'] ?? [],
            'normalization_meta' => $normalized['normalization_meta'] ?? null,
        ];
    }

    private function topWeekdayAgent(Collection $rows, string $targetCurrency): ?array
    {
        $top = $rows
            ->groupBy('agent_id')
            ->map(function (Collection $group) use ($targetCurrency) {
                $summary = $this->normalizedSummaryForRows($group, $targetCurrency);
                $first = $group->first();

                return [
                    'id' => (int) $first->agent_id,
                    'name' => (string) $first->agent_name,
                    'role' => (string) $first->agent_role,
                    'value' => $summary['normalized_total'],
                    'payments_count' => $summary['payments_count'],
                    'average_ticket' => $summary['average_ticket'],
                    'source_breakdown' => $summary['source_breakdown'],
                ];
            })
            ->sortByDesc(fn (array $agent) => [(float) $agent['value'], (int) $agent['payments_count']])
            ->first();

        return $top && ((float) $top['value'] > 0 || (int) $top['payments_count'] > 0) ? $top : null;
    }

    private function topWeekdayCountry(Collection $rows, string $targetCurrency): ?array
    {
        $top = $rows
            ->groupBy(fn ($row) => (string) ($row->platform_country ?: 'Unassigned'))
            ->map(function (Collection $group, string $country) use ($targetCurrency) {
                $summary = $this->normalizedSummaryForRows($group, $targetCurrency);

                return [
                    'country' => $country,
                    'value' => $summary['normalized_total'],
                    'payments_count' => $summary['payments_count'],
                    'average_ticket' => $summary['average_ticket'],
                    'source_breakdown' => $summary['source_breakdown'],
                ];
            })
            ->sortByDesc(fn (array $country) => [(float) $country['value'], (int) $country['payments_count']])
            ->first();

        return $top && ((float) $top['value'] > 0 || (int) $top['payments_count'] > 0) ? $top : null;
    }

    private function weekdayOccurrenceDates(array $context): array
    {
        $timezone = CarbonTimeZone::create((string) config('ceo.peak_hours_timezone', 'Africa/Nairobi'));
        $from = $context['from']->copy()->setTimezone($timezone)->startOfDay();
        $to = $context['to']->copy()->setTimezone($timezone)->startOfDay();
        $dates = array_fill(0, 7, []);
        $cursor = $from->copy();

        while ($cursor->lte($to)) {
            $dow = ((int) $cursor->dayOfWeek + 6) % 7;
            $dates[$dow][] = $cursor->toDateString();
            $cursor->addDay();
        }

        return $dates;
    }

    private function trendDirection(float $current, ?float $prior): string
    {
        if ($prior === null || $prior == 0.0) {
            return $current > 0 ? 'new' : 'flat';
        }

        if (abs($current - $prior) < 0.01) {
            return 'flat';
        }

        return $current > $prior ? 'increasing' : 'decreasing';
    }

    public function recentPayments(Request $request): array
    {
        $context = $this->context($request);
        $limit = $this->resolveRecentPaymentLimit($request);
        $channelFilter = $this->resolveChannelFilter($request);
        $agentFilter = $this->resolveRecentPaymentAgentFilter($request);
        $productFilter = (string) $request->query('product', 'all');
        $productFilter = isset(self::RECENT_PAYMENT_PRODUCTS[$productFilter]) ? $productFilter : 'all';
        $baseQuery = Payment::query()
            ->businessVisible()
            ->where(fn (Builder $query) => $query->whereNull('purpose')->orWhere('purpose', '!=', Payment::PURPOSE_WALLET_TOPUP))
            ->when($productFilter === 'subscription', fn (Builder $query) => $query->subscriptionRevenue())
            ->when(! in_array($productFilter, ['all', 'subscription'], true), fn (Builder $query) => $query->whereIn('purpose', self::RECENT_PAYMENT_PRODUCTS[$productFilter]))
            ->where('status', 'completed')
            ->when($context['platform_id'], fn (Builder $query, int $platformId) => $query->where('platform_id', $platformId))
            ->when($channelFilter !== 'all', fn (Builder $query) => $this->applyPaymentChannelFilter($query, $channelFilter));

        $agents = $this->recentPaymentAgentOptions(clone $baseQuery);

        if ($agentFilter !== null) {
            $this->applyRecentPaymentAgentFilter($baseQuery, $agentFilter);
        }

        $payments = $baseQuery
            ->with([
                'client:id,name',
                'platform:id,name,country,currency_code',
                'product:id,name',
                'deal.assignedAgent:id,name,role',
                'confirmedBy:id,name,role',
                'routingDecisions:id,payment_id,provider_type_key,execution_mode,environment,created_at',
                'providerTransactions:id,payment_id,provider_type_key,created_at,last_status_at',
                'manualSubmission:id,payment_id,manual_method_key,review_decision,reviewed_at',
                'loveGift.client',
                'contentPurchase.client',
                'contentPurchase.allocations.client',
            ])
            ->orderByRaw('COALESCE(completed_at, created_at) desc')
            ->limit($limit)
            ->get();

        return [
            'window' => $this->serializeWindow($context),
            'limit' => $limit,
            'channel_filter' => $channelFilter,
            'agent_filter' => $agentFilter,
            'product_filter' => $productFilter,
            'agents' => $agents,
            'payments' => $payments->map(function (Payment $payment) use ($context) {
                $eventDate = $payment->completed_at ?: $payment->created_at;
                $currency = strtoupper((string) ($payment->currency ?: $payment->platform?->currency_code ?: $context['target_currency']));
                $normalized = $this->reportingCurrencyService->normalizeEventRows([
                    (object) [
                        'event_date' => $eventDate?->toDateString() ?: now()->toDateString(),
                        'currency' => $currency,
                        'amount' => (float) $payment->amount,
                        'platform_id' => $payment->platform_id,
                        'platform_country' => $payment->platform?->country,
                        'platform_name' => $payment->platform?->name,
                    ],
                ], $context['target_currency'], false);

                // Gift and content buyers are anonymous visitors; name the advertiser they paid for.
                $recipients = $payment->client
                    ? [['id' => (int) $payment->client->id, 'name' => $payment->client->name]]
                    : ($this->paymentPresenter->visitorProduct($payment)['recipients'] ?? []);

                return [
                    'id' => (int) $payment->id,
                    'occurred_at' => optional($eventDate)->toIso8601String(),
                    'client' => $recipients ? [
                        'id' => (int) $recipients[0]['id'],
                        'name' => implode(', ', array_column($recipients, 'name')),
                    ] : null,
                    'visitor_paid' => $payment->isVisitorPayment(),
                    'product_key' => $this->recentPaymentProductKey($payment),
                    'market' => $payment->platform ? $this->serializePlatform($payment->platform) : null,
                    'product' => match ($payment->purpose) {
                        Payment::PURPOSE_VISITOR_CONTACT_UNLOCK => 'Contact unlock',
                        Payment::PURPOSE_PREMIUM_CONTENT_SALE => 'Content sale',
                        Payment::PURPOSE_SEND_LOVE => 'Gift',
                        Payment::PURPOSE_TOUR_PASS => 'Tour pass',
                        Payment::PURPOSE_MONETIZE_PASS => 'Content pass',
                        default => $payment->product?->name,
                    },
                    'amount' => (float) $payment->amount,
                    'currency' => $currency,
                    'normalized_total' => $normalized['normalized_total'],
                    'normalized_currency' => $normalized['normalized_currency'],
                    'normalization_meta' => $normalized['normalization_meta'],
                    'method' => $this->paymentMethod($payment),
                    'channel' => $this->paymentChannel($payment),
                    'agent' => $payment->deal?->assignedAgent ? [
                        'id' => (int) $payment->deal->assignedAgent->id,
                        'name' => $payment->deal->assignedAgent->name,
                        'role' => $payment->deal->assignedAgent->role,
                    ] : ($payment->confirmedBy ? [
                        'id' => (int) $payment->confirmedBy->id,
                        'name' => $payment->confirmedBy->name,
                        'role' => $payment->confirmedBy->role,
                    ] : null),
                ];
            })->all(),
        ];
    }

    private function recentPaymentProductKey(Payment $payment): string
    {
        foreach (self::RECENT_PAYMENT_PRODUCTS as $key => $purposes) {
            if (in_array($payment->purpose ?? Payment::PURPOSE_SUBSCRIPTION, $purposes, true)) {
                return $key;
            }
        }

        return 'other';
    }

    private function resolveRecentPaymentAgentFilter(Request $request): ?int
    {
        $raw = trim((string) $request->query('agent_id', ''));

        return ctype_digit($raw) && (int) $raw > 0 ? (int) $raw : null;
    }

    private function applyRecentPaymentAgentFilter(Builder $query, int $agentId): void
    {
        $query->where(function (Builder $builder) use ($agentId) {
            $builder->whereHas('deal', function (Builder $dealQuery) use ($agentId) {
                $dealQuery->where('assigned_to', $agentId);
            })->orWhere(function (Builder $fallbackQuery) use ($agentId) {
                $fallbackQuery
                    ->where('confirmed_by', $agentId)
                    ->whereDoesntHave('deal', function (Builder $dealQuery) {
                        $dealQuery->whereNotNull('assigned_to');
                    });
            });
        });
    }

    private function recentPaymentAgentOptions(Builder $baseQuery): array
    {
        $dealAgentIds = (clone $baseQuery)
            ->whereHas('deal', function (Builder $dealQuery) {
                $dealQuery->whereNotNull('assigned_to');
            })
            ->with('deal:id,assigned_to')
            ->get(['id', 'deal_id'])
            ->pluck('deal.assigned_to');

        $confirmedAgentIds = (clone $baseQuery)
            ->whereNotNull('confirmed_by')
            ->whereDoesntHave('deal', function (Builder $dealQuery) {
                $dealQuery->whereNotNull('assigned_to');
            })
            ->pluck('confirmed_by');

        $agentIds = $dealAgentIds
            ->merge($confirmedAgentIds)
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        if ($agentIds->isEmpty()) {
            return [];
        }

        return User::query()
            ->whereIn('id', $agentIds)
            ->orderBy('name')
            ->get(['id', 'name', 'role'])
            ->map(fn (User $agent) => [
                'id' => (int) $agent->id,
                'name' => $agent->name,
                'role' => $agent->role,
            ])
            ->values()
            ->all();
    }

    public function agentPerformance(Request $request): array
    {
        $context = $this->context($request);
        $agents = User::query()
            ->where('status', 'active')
            ->whereIn('role', ['sales', 'field_sales', 'sub_admin'])
            ->with('platforms:id,name,country')
            ->orderBy('name')
            ->get();

        $rows = $this->agentRevenueRows($context['from'], $context['to'], $context['platform_id'], $context['target_currency']);
        $priorRows = $this->agentRevenueRows($context['prior_from'], $context['prior_to'], $context['platform_id'], $context['target_currency']);
        $renewals = $this->agentRenewalRows($context['from'], $context['to'], $context['platform_id']);
        $activations = $this->agentActivationRows($context['from'], $context['to'], $context['platform_id']);
        $targets = $this->agentRevenueTargets($agents, $context);

        $payload = $agents->map(function (User $agent) use ($rows, $priorRows, $renewals, $activations, $targets, $context) {
            $currentGroup = $rows->where('agent_id', $agent->id)->values();
            $priorGroup = $priorRows->where('agent_id', $agent->id)->values();
            $currentRevenue = $this->reportingCurrencyService->normalizeEventRows($currentGroup, $context['target_currency'], false);
            $priorRevenue = $this->reportingCurrencyService->normalizeEventRows($priorGroup, $context['target_currency'], false);
            $sparkline = $this->bucketRows($currentGroup, $context['from'], $context['to'], 'day')
                ->map(fn (Collection $bucketRows, string $label) => [
                    'label' => $label,
                    'value' => $this->reportingCurrencyService->normalizeEventRows($bucketRows, $context['target_currency'], false)['normalized_total'] ?? 0,
                ])
                ->values()
                ->all();
            $renewal = $renewals->get((int) $agent->id, ['recovered' => 0, 'due' => 0]);
            $activation = (int) ($activations->get((int) $agent->id) ?? 0);
            $target = $targets[(int) $agent->id] ?? null;
            $targetAmount = $target ? (float) $target['target'] : null;
            $currentToTarget = (float) ($currentRevenue['normalized_total'] ?? 0);

            return [
                'id' => (int) $agent->id,
                'name' => $agent->name,
                'role' => $agent->role,
                'markets' => $agent->platforms->map(fn (Platform $platform) => $this->serializePlatform($platform))->values()->all(),
                'revenue' => [
                    'source_breakdown' => $currentRevenue['source_breakdown'],
                    'normalized_total' => $currentRevenue['normalized_total'],
                    'normalized_currency' => $currentRevenue['normalized_currency'],
                    'delta_percent' => $this->percentDelta($currentRevenue['normalized_total'], $priorRevenue['normalized_total']),
                ],
                'renewals' => [
                    'recovered' => (int) $renewal['recovered'],
                    'due' => (int) $renewal['due'],
                    'renewal_payments' => (int) ($renewal['renewal_payments'] ?? $renewal['recovered']),
                    'due_window_base' => (int) ($renewal['due_window_base'] ?? $renewal['due']),
                    'overflow_recoveries' => (int) ($renewal['overflow_recoveries'] ?? 0),
                    'rate' => (int) $renewal['due'] > 0 ? round(((int) $renewal['recovered'] / (int) $renewal['due']) * 100, 1) : null,
                ],
                'target' => $target ? [
                    'period' => $target['period'],
                    'target' => $targetAmount,
                    'target_currency' => $target['target_currency'],
                    'target_display' => $target['target_currency'].' '.number_format($targetAmount, 2),
                    'current' => $currentToTarget,
                    'current_display' => $target['target_currency'].' '.number_format($currentToTarget, 2),
                    'percentage' => $targetAmount && $targetAmount > 0 ? (int) min(100, round(($currentToTarget / $targetAmount) * 100)) : 0,
                ] : null,
                'activations' => [
                    'count' => $activation,
                ],
                'sparkline' => $sparkline,
            ];
        })
            ->sortByDesc(fn (array $agent) => (float) ($agent['revenue']['normalized_total'] ?? array_sum($agent['revenue']['source_breakdown'] ?? [])))
            ->take(max(1, min(100, (int) $request->query('limit', 100))))
            ->values();

        return [
            'window' => $this->serializeWindow($context),
            'agents' => $payload->all(),
        ];
    }

    public function marketHealth(Request $request): array
    {
        $platforms = Platform::query()
            ->orderBy('name')
            ->get();

        $platformIds = $platforms->pluck('id')->map(fn ($id) => (int) $id)->all();
        $clientCounts = empty($platformIds)
            ? collect()
            : Client::query()
                ->selectRaw('platform_id, COUNT(*) as total')
                ->whereIn('platform_id', $platformIds)
                ->groupBy('platform_id')
                ->pluck('total', 'platform_id');
        $queue = $this->clientSyncRunService->queueReadiness();

        return [
            'summary' => $this->marketHealthService->summarize($platforms),
            'sync_queue_available' => (bool) ($queue['available'] ?? false),
            'sync_queue' => $queue,
            'markets' => $platforms
                ->map(fn (Platform $platform) => $this->serializeMarketHealthRow(
                    $platform,
                    (int) ($clientCounts[(int) $platform->id] ?? 0),
                    $queue
                ))
                ->values()
                ->all(),
        ];
    }

    public function marketHealthRow(Platform $platform): array
    {
        $queue = $this->clientSyncRunService->queueReadiness();

        return $this->serializeMarketHealthRow(
            $platform,
            (int) Client::query()->where('platform_id', (int) $platform->id)->count(),
            $queue
        );
    }

    public function context(Request $request): array
    {
        $targetCurrency = $this->reportingCurrencyService->resolveTargetCurrency($request->query('reporting_currency'));
        $horizon = (string) $request->query('horizon', '30d');
        $today = now()->endOfDay();

        if (in_array($horizon, ['today', 'day'], true)) {
            return $this->singleDayContext($request, $targetCurrency);
        }

        if ($horizon === 'custom' && $request->query('from') && $request->query('to')) {
            $from = Carbon::parse((string) $request->query('from'))->startOfDay();
            $to = Carbon::parse((string) $request->query('to'))->endOfDay();
        } elseif ($horizon === 'ytd') {
            $from = now()->startOfYear();
            $to = $today;
        } elseif ($horizon === '90d') {
            $from = now()->subDays(89)->startOfDay();
            $to = $today;
        } elseif ($horizon === '7d') {
            $from = now()->subDays(6)->startOfDay();
            $to = $today;
        } else {
            $horizon = '30d';
            $from = now()->subDays(29)->startOfDay();
            $to = $today;
        }

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        $days = max(1, $from->diffInDays($to) + 1);
        $priorTo = $from->copy()->subSecond();
        $priorFrom = $priorTo->copy()->subDays($days - 1)->startOfDay();
        $platformId = $request->query('platform_id') ? (int) $request->query('platform_id') : null;
        $platform = $platformId ? Platform::query()->find($platformId) : null;

        return [
            'horizon' => $horizon,
            'from' => $from,
            'to' => $to,
            'prior_from' => $priorFrom,
            'prior_to' => $priorTo,
            'days' => $days,
            'bucket' => $days <= 31 ? 'day' : ($days <= 100 ? 'week' : 'month'),
            'platform_id' => $platform?->id ? (int) $platform->id : null,
            'platform' => $platform,
            'target_currency' => $targetCurrency,
            'is_single_day' => false,
        ];
    }

    /**
     * Single-day ("Today" toggle / date stepper) window.
     *
     * The day boundary is anchored to the reporting timezone (Africa/Nairobi) so the CEO
     * sees a Nairobi calendar day, while the from/to Carbons handed to SQL are converted to
     * UTC — matching how payment timestamps are stored and how every other window behaves.
     *
     * When the selected day is today the day is still in progress, so `to` is capped at "now"
     * and the prior window is yesterday up to the *same elapsed time* (same-time-yesterday),
     * never a full yesterday — otherwise every partial day reads as a collapse.
     */
    private function singleDayContext(Request $request, string $targetCurrency): array
    {
        $tz = $this->reportingTimezone();
        $nowLocal = now()->setTimezone($tz);
        $todayLocal = $nowLocal->copy()->startOfDay();

        $requested = trim((string) $request->query('date', ''));
        $dayLocal = $requested !== ''
            ? Carbon::parse($requested, $tz)->startOfDay()
            : $todayLocal->copy();

        if ($dayLocal->gt($todayLocal)) {
            $dayLocal = $todayLocal->copy();
        }

        $isToday = $dayLocal->isSameDay($todayLocal);
        $fromLocal = $dayLocal->copy();
        $toLocal = $isToday ? $nowLocal->copy() : $dayLocal->copy()->endOfDay();
        $elapsedSeconds = $fromLocal->diffInSeconds($toLocal);

        $priorFromLocal = $fromLocal->copy()->subDay();
        $priorToLocal = $priorFromLocal->copy()->addSeconds($elapsedSeconds);

        $platformId = $request->query('platform_id') ? (int) $request->query('platform_id') : null;
        $platform = $platformId ? Platform::query()->find($platformId) : null;

        return [
            'horizon' => 'today',
            // Query bounds in UTC (payment timestamps are stored UTC).
            'from' => $fromLocal->copy()->utc(),
            'to' => $toLocal->copy()->utc(),
            'prior_from' => $priorFromLocal->copy()->utc(),
            'prior_to' => $priorToLocal->copy()->utc(),
            'days' => 1,
            'bucket' => 'hour',
            'platform_id' => $platform?->id ? (int) $platform->id : null,
            'platform' => $platform,
            'target_currency' => $targetCurrency,
            // Single-day extras consumed by the hourly trend + window serializer.
            'is_single_day' => true,
            'is_today' => $isToday,
            'timezone' => $tz,
            'day_date' => $dayLocal->toDateString(),
            'prior_day_date' => $priorFromLocal->toDateString(),
            'current_hour' => $isToday ? (int) $nowLocal->format('G') : 23,
            'day_start' => $fromLocal->copy()->utc(),
            'day_end' => $dayLocal->copy()->endOfDay()->utc(),
            'prior_day_start' => $priorFromLocal->copy()->utc(),
            'prior_day_end' => $priorFromLocal->copy()->endOfDay()->utc(),
        ];
    }

    private function reportingTimezone(): string
    {
        return (string) config('ceo.peak_hours_timezone', 'Africa/Nairobi');
    }

    public function deterministicHeadline(array $summary): array
    {
        $delta = data_get($summary, 'metrics.collected_revenue.delta_percent');
        if ($delta !== null && (float) $delta != 0.0) {
            $value = (float) $delta;

            return [
                'headline' => sprintf('Collected revenue is %s%s%% vs. the prior window.', $value > 0 ? '+' : '', number_format($value, 1)),
                'accent' => $value > 0 ? 'positive' : 'warning',
                'key' => 'cash_velocity',
            ];
        }

        $newShare = data_get($summary, 'customer_mix.buckets.new_active.share_percent');
        $existingShare = data_get($summary, 'customer_mix.buckets.existing_active.share_percent');
        if ($newShare !== null || $existingShare !== null) {
            return [
                'headline' => sprintf(
                    'Existing users contribute %s%% vs. %s%% from new users.',
                    number_format((float) ($existingShare ?? 0), 1),
                    number_format((float) ($newShare ?? 0), 1)
                ),
                'accent' => (float) ($existingShare ?? 0) >= (float) ($newShare ?? 0) ? 'positive' : 'warning',
                'key' => 'customer_mix',
            ];
        }

        $leadingMarket = collect((array) data_get($summary, 'insights', []))
            ->firstWhere('key', 'top_market');
        if ($leadingMarket && ! empty($leadingMarket['message'])) {
            return [
                'headline' => (string) $leadingMarket['message'],
                'accent' => 'neutral',
                'key' => 'top_market',
            ];
        }

        return [
            'headline' => 'Dashboard metrics are ready for the selected window.',
            'accent' => 'neutral',
            'key' => 'fallback',
        ];
    }

    private function resolveTrendBucket(Request $request, string $fallback): string
    {
        $bucket = strtolower(trim((string) $request->query('bucket', $fallback)));

        return in_array($bucket, ['day', 'week', 'month'], true) ? $bucket : $fallback;
    }

    private function resolveRecentPaymentLimit(Request $request): int
    {
        $limit = (int) $request->query('limit', 10);

        return in_array($limit, [10, 20, 30], true) ? $limit : 10;
    }

    private function resolveChannelFilter(Request $request): string
    {
        $filter = strtolower(trim((string) $request->query('channel', 'all')));

        return in_array($filter, ['all', 'self_service', 'manual', 'other'], true) ? $filter : 'all';
    }

    private function revenueTotal(Carbon $from, Carbon $to, ?int $platformId, string $targetCurrency): array
    {
        $query = $this->baseCollectedPayments($from, $to, $platformId);
        $normalized = $this->reportingCurrencyService->normalizePaymentQuery(clone $query, $targetCurrency, false);

        return [
            'source_breakdown' => $normalized['source_breakdown'],
            'normalized_total' => $normalized['normalized_total'],
            'normalized_currency' => $normalized['normalized_currency'],
            'normalization_meta' => $normalized['normalization_meta'],
            'payments_count' => (int) (clone $query)->count(),
        ];
    }

    private function baseCollectedPayments(Carbon $from, Carbon $to, ?int $platformId = null): Builder
    {
        return $this->collectedRevenueQuery->builder($from, $to, $platformId);
    }

    private function activeClientSnapshot(Carbon $date, ?int $platformId): array
    {
        $query = ClientActiveSnapshot::query()
            ->whereDate('date', '<=', $date->toDateString())
            ->when($platformId, fn (Builder $builder, int $id) => $builder->where('platform_id', $id))
            ->orderBy('platform_id')
            ->orderByDesc('date');

        $rows = $query->get()->unique('platform_id')->values();
        $asOf = $rows->pluck('date')->filter()->map(fn ($value) => Carbon::parse($value)->toDateString())->unique()->values()->all();

        return [
            'count' => (int) $rows->sum('count'),
            'as_of' => count($asOf) === 1 ? $asOf[0] : null,
            'approximate' => count($asOf) !== 1 || ($asOf[0] ?? null) !== $date->toDateString(),
        ];
    }

    private function activeClientSnapshotHistory(array $context): array
    {
        $toDate = $this->contextDisplayDate($context, 'to');
        $fromDate = $this->contextDisplayDate($context, 'from');

        $items = [
            'current' => [
                'label' => 'Now',
                'date' => $toDate,
            ],
            'yesterday' => [
                'label' => 'Yesterday',
                'date' => $toDate->copy()->subDay(),
            ],
            'seven_days_ago' => [
                'label' => '7 days ago',
                'date' => $toDate->copy()->subDays(7),
            ],
            'thirty_days_ago' => [
                'label' => '30 days ago',
                'date' => $toDate->copy()->subDays(30),
            ],
            'range_start' => [
                'label' => 'Range start',
                'date' => $fromDate,
            ],
            'range_end' => [
                'label' => 'Range end',
                'date' => $toDate,
            ],
        ];

        $history = [];
        foreach ($items as $key => $item) {
            $snapshot = $this->activeClientSnapshot($item['date']->copy()->endOfDay(), $context['platform_id']);
            $history[$key] = [
                'key' => $key,
                'label' => $item['label'],
                'date' => $item['date']->toDateString(),
                ...$snapshot,
            ];
        }

        $history['range_change'] = [
            'label' => 'Range change',
            'from_date' => $history['range_start']['date'],
            'to_date' => $history['range_end']['date'],
            'change' => (int) $history['range_end']['count'] - (int) $history['range_start']['count'],
            'percent' => $this->percentDelta($history['range_end']['count'], $history['range_start']['count']),
        ];

        return $history;
    }

    private function contextDisplayDate(array $context, string $edge): Carbon
    {
        if ((bool) ($context['is_single_day'] ?? false)) {
            return Carbon::parse((string) ($context['day_date'] ?? now()->toDateString()))->startOfDay();
        }

        $value = $edge === 'from' ? $context['from'] : $context['to'];

        return $value instanceof Carbon
            ? $value->copy()->startOfDay()
            : Carbon::parse((string) $value)->startOfDay();
    }

    private function customerRevenueMix(Carbon $from, Carbon $to, ?int $platformId, string $targetCurrency): array
    {
        $baseQuery = $this->baseCollectedPayments($from, $to, $platformId);
        $bucketKeys = CustomerMixSegments::keys();
        $buckets = [];

        foreach ($bucketKeys as $bucketKey) {
            $bucketQuery = $this->applyCustomerMixBucketScope(clone $baseQuery, $bucketKey, $from, $to);
            $normalized = $this->reportingCurrencyService->normalizePaymentQuery(clone $bucketQuery, $targetCurrency, false);
            $countQuery = clone $bucketQuery;

            $buckets[$bucketKey] = [
                'key' => $bucketKey,
                'payments_count' => (int) (clone $bucketQuery)->count(),
                'clients_count' => \App\Services\Revenue\PaymentAttributionQuery::clientsCount($countQuery),
                'source_breakdown' => $normalized['source_breakdown'],
                'normalized_amount' => $normalized['normalized_total'],
                'normalized_currency' => $normalized['normalized_currency'],
                'normalization_meta' => $normalized['normalization_meta'],
                'share_percent' => 0.0,
            ];
        }

        $total = (float) array_sum(array_map(
            static fn (array $bucket) => (float) ($bucket['normalized_amount'] ?? 0),
            $buckets
        ));

        foreach ($buckets as $bucketKey => $bucket) {
            $amount = (float) ($bucket['normalized_amount'] ?? 0);
            $buckets[$bucketKey]['share_percent'] = $total > 0 ? round(($amount / $total) * 100, 1) : 0.0;
        }

        return [
            'total' => $total,
            'target_currency' => $targetCurrency,
            'buckets' => $buckets,
        ];
    }

    private function applyCustomerMixBucketScope(Builder $query, string $bucketKey, ?Carbon $from, Carbon $to): Builder
    {
        return CustomerMixSegments::apply($query, $bucketKey, $from, $to);
    }

    /**
     * Hourly revenue trend for the single-day view: today's running curve (00:00–now, Nairobi)
     * overlaid on the *full* prior day as a "pace to beat" ghost. Hours after the current hour
     * are flagged `future` so the frontend can break the line instead of drawing a drop to zero.
     */
    private function hourlyRevenueTrend(array $context): array
    {
        $current = $this->hourlyBuckets(
            $context['day_start'],
            $context['day_end'],
            $context['platform_id'],
            $context['target_currency'],
            (int) ($context['current_hour'] ?? 23)
        );
        $prior = $this->hourlyBuckets(
            $context['prior_day_start'],
            $context['prior_day_end'],
            $context['platform_id'],
            $context['target_currency'],
            23
        );

        $points = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $cur = $current[$hour];
            $pri = $prior[$hour];
            $label = sprintf('%02d:00', $hour);

            $points[] = [
                'label' => $label,
                'value' => $cur['value'],
                'payments_count' => $cur['payments_count'],
                'average_ticket' => $cur['average_ticket'],
                'source_breakdown' => $cur['source_breakdown'],
                'future' => $cur['future'],
                'prior_label' => $label,
                'prior_value' => $pri['value'],
                'prior_payments_count' => $pri['payments_count'],
                'prior_average_ticket' => $pri['average_ticket'],
                'prior_source_breakdown' => $pri['source_breakdown'],
                'delta_percent' => $cur['future'] ? null : $this->percentDelta($cur['value'], $pri['value']),
            ];
        }

        return [
            'window' => $this->serializeWindow($context),
            'bucket' => 'hour',
            'points' => $points,
        ];
    }

    /**
     * Indexed 0–23 by reporting-timezone hour, every hour seeded.
     *
     * @return array<int,array{value:float,payments_count:int,average_ticket:float,source_breakdown:array,future:bool}>
     */
    private function hourlyBuckets(Carbon $dayStart, Carbon $dayEnd, ?int $platformId, string $targetCurrency, int $maxHour): array
    {
        $rows = $this->baseCollectedPayments($dayStart, $dayEnd, $platformId)
            ->leftJoin('platforms', 'platforms.id', '=', 'payments.platform_id')
            ->selectRaw($this->hourExpression().' as hour')
            ->selectRaw($this->dateExpression().' as event_date')
            ->selectRaw('payments.platform_id as platform_id')
            ->selectRaw('platforms.name as platform_name')
            ->selectRaw('platforms.country as platform_country')
            ->selectRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}') as currency")
            ->selectRaw('SUM(payments.amount) as amount')
            ->selectRaw('COUNT(*) as payments_count')
            ->groupByRaw($this->hourExpression())
            ->groupByRaw($this->dateExpression())
            ->groupBy('payments.platform_id', 'platforms.name', 'platforms.country')
            ->groupByRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}')")
            ->get();

        $buckets = [];
        for ($hour = 0; $hour < 24; $hour++) {
            $buckets[$hour] = [
                'value' => 0.0,
                'payments_count' => 0,
                'average_ticket' => 0.0,
                'source_breakdown' => [],
                'future' => $hour > $maxHour,
            ];
        }

        foreach (collect($rows)->groupBy(fn ($row) => (int) $row->hour) as $hour => $hourRows) {
            $hour = (int) $hour;
            if ($hour < 0 || $hour > 23) {
                continue;
            }

            // Carry platform context + the payment's own UTC event date so the currency
            // canonicaliser can disambiguate context-dependent codes (e.g. CFA → XOF/XAF) and
            // FX resolves on the same date basis as the Collected Revenue card. Without this the
            // whole hour normalises to null (partial) and collapses to zero.
            $eventRows = $hourRows->map(fn ($row) => (object) [
                'event_date' => (string) $row->event_date,
                'currency' => strtoupper((string) $row->currency),
                'amount' => (float) $row->amount,
                'platform_id' => $row->platform_id,
                'platform_country' => $row->platform_country,
                'platform_name' => $row->platform_name,
            ]);
            $normalized = $this->reportingCurrencyService->normalizeEventRows($eventRows, $targetCurrency, false);
            $count = (int) $hourRows->sum('payments_count');
            $value = (float) ($normalized['normalized_total'] ?? 0);

            $buckets[$hour] = [
                'value' => $value,
                'payments_count' => $count,
                'average_ticket' => $count > 0 ? round($value / $count, 2) : 0.0,
                'source_breakdown' => $normalized['source_breakdown'] ?? [],
                'future' => $hour > $maxHour,
            ];
        }

        return $buckets;
    }

    private function bucketedRevenue(Carbon $from, Carbon $to, ?int $platformId, string $targetCurrency, string $bucket): array
    {
        $rows = $this->baseCollectedPayments($from, $to, $platformId)
            ->leftJoin('platforms', 'platforms.id', '=', 'payments.platform_id')
            ->selectRaw($this->dateExpression().' as event_date')
            ->selectRaw('payments.platform_id')
            ->selectRaw('platforms.name as platform_name')
            ->selectRaw('platforms.country as platform_country')
            ->selectRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}') as currency")
            ->selectRaw('SUM(payments.amount) as amount')
            ->selectRaw('COUNT(*) as payments_count')
            ->groupByRaw($this->dateExpression())
            ->groupBy('payments.platform_id', 'platforms.name', 'platforms.country')
            ->groupByRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}')")
            ->get();

        return $this->bucketRows($rows, $from, $to, $bucket)
            ->map(function (Collection $bucketRows, string $label) use ($targetCurrency) {
                $normalized = $this->reportingCurrencyService->normalizeEventRows($bucketRows, $targetCurrency, false);

                return [
                    'label' => $label,
                    'value' => $normalized['normalized_total'] ?? 0,
                    'payments_count' => (int) $bucketRows->sum('payments_count'),
                    'average_ticket' => (int) $bucketRows->sum('payments_count') > 0
                        ? round((float) ($normalized['normalized_total'] ?? 0) / (int) $bucketRows->sum('payments_count'), 2)
                        : 0,
                    'source_breakdown' => $normalized['source_breakdown'],
                    'normalization_meta' => $normalized['normalization_meta'],
                ];
            })
            ->all();
    }

    private function agentRevenueRows(Carbon $from, Carbon $to, ?int $platformId, string $targetCurrency): Collection
    {
        return $this->baseCollectedPayments($from, $to, $platformId)
            ->join('deals', 'deals.id', '=', 'payments.deal_id')
            ->leftJoin('platforms', 'platforms.id', '=', 'payments.platform_id')
            ->whereNotNull('deals.assigned_to')
            ->selectRaw('deals.assigned_to as agent_id')
            ->selectRaw($this->dateExpression().' as event_date')
            ->selectRaw('payments.platform_id')
            ->selectRaw('platforms.name as platform_name')
            ->selectRaw('platforms.country as platform_country')
            ->selectRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}') as currency")
            ->selectRaw('SUM(payments.amount) as amount')
            ->groupBy('deals.assigned_to', 'payments.platform_id', 'platforms.name', 'platforms.country')
            ->groupByRaw($this->dateExpression())
            ->groupByRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}')")
            ->get();
    }

    private function agentRevenueTargets(Collection $agents, array $context): array
    {
        $period = $this->goalPeriodForContext($context);
        $periods = $this->goalPeriodPreference($period);
        $targetCurrency = strtoupper((string) $context['target_currency']);
        $agentIds = $agents->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (empty($agentIds)) {
            return [];
        }

        $defaults = AgentGoal::query()
            ->where('metric', 'revenue')
            ->whereIn('period', $periods)
            ->where(function ($query) use ($targetCurrency) {
                $query->whereNull('target_currency')
                    ->orWhere('target_currency', $targetCurrency);
            })
            ->when($context['platform_id'], fn (Builder $query, int $id) => $query->where(function (Builder $scope) use ($id) {
                $scope->whereNull('platform_id')
                    ->orWhere('platform_id', $id);
            }))
            ->get(['platform_id', 'role_scope', 'target', 'target_currency', 'period']);

        $overrides = AgentGoalOverride::query()
            ->where('metric', 'revenue')
            ->whereIn('period', $periods)
            ->whereIn('user_id', $agentIds)
            ->where(function ($query) use ($targetCurrency) {
                $query->whereNull('target_currency')
                    ->orWhere('target_currency', $targetCurrency);
            })
            ->when($context['platform_id'], fn (Builder $query, int $id) => $query->where('platform_id', $id))
            ->get(['user_id', 'platform_id', 'target', 'target_currency', 'period']);

        $targets = [];

        foreach ($agents as $agent) {
            $agentPlatforms = $agent->platforms->pluck('id')->map(fn ($id) => (int) $id)->all();
            $effective = [];
            $candidates = [];

            foreach ($defaults as $goal) {
                $goalPlatformId = $goal->platform_id ? (int) $goal->platform_id : null;

                if (! $this->goalRoleScopeMatchesAgent((string) $goal->role_scope, (string) $agent->role)) {
                    continue;
                }

                if ($goalPlatformId !== null && ! in_array($goalPlatformId, $agentPlatforms, true)) {
                    continue;
                }

                $candidates[] = [
                    'specificity' => 1,
                    'period_rank' => array_search((string) $goal->period, $periods, true),
                    'key' => $goalPlatformId === null ? 'all' : (string) $goalPlatformId,
                    'target' => (float) $goal->target,
                    'target_currency' => strtoupper((string) ($goal->target_currency ?: $targetCurrency)),
                    'period' => (string) $goal->period,
                ];
            }

            foreach ($overrides->where('user_id', $agent->id) as $override) {
                $candidates[] = [
                    'specificity' => 0,
                    'period_rank' => array_search((string) $override->period, $periods, true),
                    'key' => (string) ((int) $override->platform_id),
                    'target' => (float) $override->target,
                    'target_currency' => strtoupper((string) ($override->target_currency ?: $targetCurrency)),
                    'period' => (string) $override->period,
                ];
            }

            usort($candidates, fn (array $left, array $right) => [$left['period_rank'], $left['specificity']] <=> [$right['period_rank'], $right['specificity']]);

            foreach ($candidates as $candidate) {
                $effective[$candidate['key']] ??= [
                    'target' => $candidate['target'],
                    'target_currency' => $candidate['target_currency'],
                    'period' => $candidate['period'],
                ];
            }

            if (empty($effective)) {
                continue;
            }

            $targets[(int) $agent->id] = [
                'target' => array_sum(array_column($effective, 'target')),
                'target_currency' => $targetCurrency,
                'period' => $effective[array_key_first($effective)]['period'],
            ];
        }

        return $targets;
    }

    private function goalPeriodPreference(string $period): array
    {
        return $period === 'weekly'
            ? ['weekly', 'monthly']
            : ['monthly', 'weekly'];
    }

    private function goalPeriodForContext(array $context): string
    {
        $days = $context['from']->diffInDays($context['to']) + 1;

        return $days <= 7 ? 'weekly' : 'monthly';
    }

    private function goalRoleScopeMatchesAgent(string $roleScope, string $role): bool
    {
        if ($roleScope === 'all') {
            return in_array($role, ['sales', 'marketing', 'sub_admin'], true);
        }

        return $roleScope === $role;
    }

    private function agentRenewalRows(Carbon $from, Carbon $to, ?int $platformId): Collection
    {
        $recovered = $this->baseCollectedPayments($from, $to, $platformId)
            ->join('deals', 'deals.id', '=', 'payments.deal_id')
            ->whereNotNull('deals.assigned_to')
            ->where(function (Builder $query) {
                $query->where('payments.subscription_lifecycle', 'renewal')
                    ->orWhere('deals.subscription_lifecycle', 'renewal');
            })
            ->selectRaw('deals.assigned_to as agent_id')
            ->selectRaw('COUNT(*) as recovered')
            ->groupBy('deals.assigned_to')
            ->pluck('recovered', 'agent_id');

        $due = Deal::query()
            ->whereNotNull('assigned_to')
            ->whereBetween('expires_at', [$from, $to])
            ->when($platformId, fn (Builder $query, int $id) => $query->where('platform_id', $id))
            ->selectRaw('assigned_to as agent_id')
            ->selectRaw('COUNT(*) as due')
            ->groupBy('assigned_to')
            ->pluck('due', 'agent_id');

        return $due->keys()
            ->merge($recovered->keys())
            ->unique()
            ->mapWithKeys(function ($agentId) use ($recovered, $due) {
                $paymentsRecovered = (int) ($recovered[$agentId] ?? 0);
                $dueWindowBase = (int) ($due[$agentId] ?? 0);
                $rateBase = max($dueWindowBase, $paymentsRecovered);

                return [(int) $agentId => [
                    'recovered' => min($paymentsRecovered, $rateBase),
                    'renewal_payments' => $paymentsRecovered,
                    'due' => $rateBase,
                    'due_window_base' => $dueWindowBase,
                    'overflow_recoveries' => max(0, $paymentsRecovered - $dueWindowBase),
                ]];
            });
    }

    private function agentActivationRows(Carbon $from, Carbon $to, ?int $platformId): Collection
    {
        return Deal::query()
            ->whereNotNull('assigned_to')
            ->whereNotNull('activated_at')
            ->whereBetween('activated_at', [$from, $to])
            ->when($platformId, fn (Builder $query, int $id) => $query->where('platform_id', $id))
            ->selectRaw('assigned_to as agent_id')
            ->selectRaw('COUNT(*) as activations')
            ->groupBy('assigned_to')
            ->pluck('activations', 'agent_id');
    }

    private function bucketRows(Collection $rows, Carbon $from, Carbon $to, string $bucket): Collection
    {
        $labels = collect();
        $cursor = $this->bucketStart($from, $bucket);
        $end = $this->bucketStart($to, $bucket);

        while ($cursor->lte($end)) {
            $labels->put($this->bucketLabel($cursor, $bucket), collect());
            $cursor = match ($bucket) {
                'month' => $cursor->copy()->addMonth(),
                'week' => $cursor->copy()->addWeek(),
                default => $cursor->copy()->addDay(),
            };
        }

        foreach ($rows as $row) {
            $date = Carbon::parse((string) $row->event_date);
            $label = $this->bucketLabel($this->bucketStart($date, $bucket), $bucket);
            if ($labels->has($label)) {
                $labels->put($label, $labels->get($label)->push($row));
            }
        }

        return $labels;
    }

    private function bucketStart(Carbon $date, string $bucket): Carbon
    {
        return match ($bucket) {
            'month' => $date->copy()->startOfMonth(),
            'week' => $date->copy()->startOfWeek(),
            default => $date->copy()->startOfDay(),
        };
    }

    private function bucketLabel(Carbon $date, string $bucket): string
    {
        return match ($bucket) {
            'month' => $date->format('Y-m'),
            'week' => $date->format('Y-\WW'),
            default => $date->toDateString(),
        };
    }

    /**
     * Leading market for the insight strip — the market with the highest normalized revenue and
     * its share of the window total. A lightweight cousin of marketPie() with no channel
     * classification or relation eager-loads, so summary() stops re-running the full pie.
     *
     * @return array{platform_id:int,name:string,share_percent:float}|null
     */
    private function topMarketForInsight(array $context): ?array
    {
        $targetCurrency = $context['target_currency'];
        $rows = $this->baseCollectedPayments($context['from'], $context['to'], $context['platform_id'])
            ->leftJoin('platforms', 'platforms.id', '=', 'payments.platform_id')
            ->selectRaw($this->dateExpression().' as event_date')
            ->selectRaw('payments.platform_id as platform_id')
            ->selectRaw('platforms.name as platform_name')
            ->selectRaw('platforms.country as platform_country')
            ->selectRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}') as currency")
            ->selectRaw('SUM(payments.amount) as amount')
            ->groupByRaw($this->dateExpression())
            ->groupBy('payments.platform_id', 'platforms.name', 'platforms.country')
            ->groupByRaw("COALESCE(payments.currency, platforms.currency_code, '{$targetCurrency}')")
            ->get();

        if ($rows->isEmpty()) {
            return null;
        }

        $perMarket = $rows
            ->groupBy('platform_id')
            ->map(function (Collection $group) use ($targetCurrency) {
                $normalized = $this->reportingCurrencyService->normalizeEventRows($group, $targetCurrency, false);

                return [
                    'platform_id' => (int) $group->first()->platform_id,
                    'name' => (string) ($group->first()->platform_name ?: 'Unassigned market'),
                    'value' => (float) ($normalized['normalized_total'] ?? 0),
                ];
            })
            ->values();

        $total = (float) $perMarket->sum('value');
        $top = $perMarket->sortByDesc('value')->first();

        if (! $top || $total <= 0) {
            return null;
        }

        return [
            'platform_id' => (int) $top['platform_id'],
            'name' => $top['name'],
            'share_percent' => round(($top['value'] / $total) * 100, 1),
        ];
    }

    /**
     * Top producer for the insight strip — highest normalized revenue by assigned agent. Reuses
     * agentRevenueRows() but skips the targets/activations/bucketing that agentPerformance() does.
     *
     * @return array{id:int,name:string}|null
     */
    private function topAgentForInsight(array $context): ?array
    {
        $targetCurrency = $context['target_currency'];
        $rows = $this->agentRevenueRows($context['from'], $context['to'], $context['platform_id'], $targetCurrency);

        if ($rows->isEmpty()) {
            return null;
        }

        $top = $rows
            ->groupBy('agent_id')
            ->map(function (Collection $group) use ($targetCurrency) {
                $normalized = $this->reportingCurrencyService->normalizeEventRows($group, $targetCurrency, false);

                return [
                    'agent_id' => (int) $group->first()->agent_id,
                    'value' => (float) ($normalized['normalized_total'] ?? 0),
                ];
            })
            ->sortByDesc('value')
            ->first();

        if (! $top || $top['value'] <= 0) {
            return null;
        }

        $name = User::query()->whereKey($top['agent_id'])->value('name');

        if (! $name) {
            return null;
        }

        return [
            'id' => (int) $top['agent_id'],
            'name' => (string) $name,
        ];
    }

    private function insights(?array $topMarket, ?array $topAgent, array $currentRevenue, array $priorRevenue, array $visitorRevenue, array $priorVisitorRevenue, array $context): array
    {
        $avgDaily = $this->averageDailyInsight($currentRevenue, $priorRevenue, $context);

        return array_values(array_filter([
            $topMarket ? [
                'key' => 'top_market',
                'tone' => 'market',
                'label' => 'Leading market',
                'message' => sprintf('%s holds %s%% of collected revenue.', $topMarket['name'], number_format((float) $topMarket['share_percent'], 1)),
                'platform_id' => $topMarket['platform_id'],
            ] : null,
            $topAgent ? [
                'key' => 'top_agent',
                'tone' => 'agent',
                'label' => 'Top producer',
                'message' => sprintf('%s leads the floor this period.', $topAgent['name']),
                'agent_id' => $topAgent['id'],
            ] : null,
            $avgDaily,
            $this->visitorRevenueInsight($visitorRevenue, $priorVisitorRevenue),
        ]));
    }

    /**
     * Visitor contact-unlock revenue. Deliberately its own line on the CEO strip: it is collected
     * on the same payment rails but is NOT advertiser subscription revenue, so it never rolls into
     * Collected Revenue (baseCollectedPayments() excludes the purpose outright).
     */
    private function visitorRevenueInsight(array $current, array $prior): array
    {
        $currency = strtoupper((string) ($current['normalized_currency'] ?? 'USD'));
        $total = $current['normalized_total'];
        $payments = (int) ($current['payments_count'] ?? 0);
        $delta = $this->percentDelta($total, $prior['normalized_total'] ?? null);

        if ($total === null || $payments < 1) {
            return [
                'key' => 'visitor_revenue',
                'tone' => 'default',
                'label' => 'Visitor unlock revenue',
                'message' => 'No visitor contact unlocks sold in this window.',
                'badge' => 'Separate books',
                'href' => '/visitors',
            ];
        }

        $message = sprintf(
            '%s from %s paid unlocks%s',
            sprintf('%s %s', $currency, number_format((float) $total, 2)),
            number_format($payments),
            $delta === null ? '.' : sprintf(', %s%s%% vs. prior window.', $delta > 0 ? '+' : '', number_format($delta, 1))
        );

        return [
            'key' => 'visitor_revenue',
            'tone' => $delta !== null && $delta < 0 ? 'warning' : 'positive',
            'label' => 'Visitor unlock revenue',
            'message' => $message,
            'badge' => 'Separate books',
            'href' => '/visitors',
        ];
    }

    /**
     * Visitor contact-unlock revenue for a window. Separate books from subscription revenue.
     */
    private function visitorUnlockRevenue(Carbon $from, Carbon $to, ?int $platformId, string $targetCurrency): array
    {
        $query = Payment::query()
            ->contactUnlockRevenue()
            ->whereIn('payments.status', Payment::SUCCESSFUL_STATUSES)
            ->whereRaw('COALESCE(payments.completed_at, payments.created_at) >= ?', [$from->toDateTimeString()])
            ->whereRaw('COALESCE(payments.completed_at, payments.created_at) <= ?', [$to->toDateTimeString()])
            ->when($platformId, fn (Builder $builder, int $id) => $builder->where('payments.platform_id', $id));

        $normalized = $this->reportingCurrencyService->normalizePaymentQuery(clone $query, $targetCurrency, false);

        return [
            'source_breakdown' => $normalized['source_breakdown'],
            'normalized_total' => $normalized['normalized_total'],
            'normalized_currency' => $normalized['normalized_currency'],
            'normalization_meta' => $normalized['normalization_meta'],
            'payments_count' => (int) (clone $query)->count(),
        ];
    }

    /**
     * Average collected revenue per day — replaces the old "Cash velocity" card, which merely
     * restated the Collected Revenue delta. Dividing by days normalises for window length, so
     * a 30d vs 30d comparison is honest even when the two windows differ.
     *
     * The current window's in-progress final day is excluded from the divisor (average over
     * *completed* days); the prior window is fully elapsed so it divides by its full length.
     */
    private function averageDailyInsight(array $currentRevenue, array $priorRevenue, array $context): array
    {
        $days = max(1, (int) ($context['days'] ?? 1));
        $isSingleDay = (bool) ($context['is_single_day'] ?? false);
        $endsToday = $isSingleDay
            ? (bool) ($context['is_today'] ?? false)
            : $context['to']->copy()->utc()->isSameDay(now());

        $currentDivisor = max(1, $days - ($endsToday ? 1 : 0));
        $priorDivisor = $days;

        $currentTotal = (float) ($currentRevenue['normalized_total'] ?? 0);
        $priorTotal = (float) ($priorRevenue['normalized_total'] ?? 0);
        $currentAvg = $currentTotal / $currentDivisor;
        $priorAvg = $priorTotal / $priorDivisor;

        $currency = strtoupper((string) ($context['target_currency'] ?? 'USD'));
        $delta = $this->percentDelta($currentAvg, $priorAvg);
        $priorLabel = $isSingleDay ? 'yesterday' : 'prior window';

        if ($currentAvg <= 0) {
            $message = $isSingleDay
                ? 'No collected revenue yet today.'
                : 'No collected revenue to average yet.';
        } else {
            $message = $delta === null
                ? sprintf('Averaging %s %s/day.', $currency, number_format($currentAvg, 0))
                : sprintf(
                    'Averaging %s %s/day, %s%s%% vs %s.',
                    $currency,
                    number_format($currentAvg, 0),
                    $delta >= 0 ? '+' : '',
                    number_format($delta, 1),
                    $priorLabel
                );
        }

        return [
            'key' => 'avg_daily',
            'tone' => ($delta ?? 0) >= 0 ? 'positive' : 'warning',
            'label' => 'Avg daily',
            'message' => $message,
        ];
    }

    /**
     * The currency the window can legitimately be reported in natively, or null.
     *
     * Native sums are comparable only when nothing converted and every market shares one
     * currency — a single-market or FX-off deployment, where reporting in that currency is
     * correct. If any market did convert, or currencies are mixed, there is no common
     * native unit and unconverted markets must be excluded from the arithmetic instead.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $markets
     */
    private function nativeReportingBasis(Collection $markets): ?string
    {
        if ($markets->isEmpty() || $markets->contains(fn (array $market) => $market['normalized_total'] !== null)) {
            return null;
        }

        $currencies = [];

        foreach ($markets as $market) {
            foreach (array_keys($market['source_breakdown'] ?? []) as $currency) {
                $currencies[$currency] = true;
            }
        }

        return count($currencies) === 1 ? (string) array_key_first($currencies) : null;
    }

    private function summarizeChannels(Collection $rows, string $targetCurrency, float $total, Collection $markets): array
    {
        // Sum the per-market values behind $total instead of normalizing each channel as a
        // whole: one unconvertible payment nulls the entire channel and empties its slice.
        $values = $markets
            ->reject(fn (array $market) => $market['fx_unresolved'])
            ->flatMap(fn (array $market) => $market['channels'])
            ->groupBy('key')
            ->map(fn (Collection $channels) => round((float) $channels->sum('value'), 2));

        return $rows
            ->groupBy('channel_key')
            ->map(function (Collection $channelRows) use ($targetCurrency, $total, $values) {
                $channel = $this->paymentChannelFromKey((string) $channelRows->first()->channel_key);
                $normalized = $this->reportingCurrencyService->normalizeEventRows($channelRows, $targetCurrency, false);
                $value = $values->get($channel['key']);
                $breakdown = [];

                foreach ($channelRows as $row) {
                    $currency = strtoupper((string) $row->currency);
                    $breakdown[$currency] = ($breakdown[$currency] ?? 0.0) + (float) $row->amount;
                }

                return [
                    'key' => $channel['key'],
                    'label' => $channel['label'],
                    'description' => $channel['description'],
                    'source_breakdown' => $breakdown,
                    'normalized_total' => $normalized['normalized_total'],
                    'normalized_currency' => $normalized['normalized_currency'],
                    'payments_count' => (int) $channelRows->sum('payments_count'),
                    'value' => $value ?? 0.0,
                    'fx_unresolved' => $value === null,
                    'share_percent' => ($value !== null && $total > 0) ? round(($value / $total) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc(fn (array $channel) => (float) ($channel['normalized_total'] ?? array_sum($channel['source_breakdown'] ?? [])))
            ->values()
            ->all();
    }

    private function applyPaymentChannelFilter(Builder $query, string $channel): void
    {
        if ($channel === 'manual') {
            $this->whereManualChannel($query);

            return;
        }

        if ($channel === 'self_service') {
            $this->whereSelfServiceChannel($query);

            return;
        }

        if ($channel === 'other') {
            $query->where(function (Builder $builder) {
                $builder->whereDoesntHave('manualSubmission')
                    ->whereNull('manual_payment_bundle_id')
                    ->whereRaw("LOWER(COALESCE(provider_key, '')) NOT LIKE ?", ['%manual%'])
                    ->whereRaw("LOWER(COALESCE(source, '')) NOT LIKE ?", ['%manual%'])
                    ->whereRaw("LOWER(COALESCE(match_confidence, '')) != ?", ['manual'])
                    ->whereNull('confirmed_by')
                    ->whereDoesntHave('routingDecisions', function (Builder $decisionQuery) {
                        $decisionQuery->whereNotNull('provider_type_key')
                            ->whereRaw("LOWER(COALESCE(provider_type_key, '')) NOT LIKE ?", ['%manual%']);
                    })
                    ->whereDoesntHave('providerTransactions')
                    ->where(function (Builder $providerBuilder) {
                        $providerBuilder->whereNull('provider_key')
                            ->orWhere('provider_key', '');
                    })
                    ->where(function (Builder $sourceBuilder) {
                        $sourceBuilder->whereNull('source')
                            ->orWhereNotIn('source', ['hosted_checkout', 'payment_link', 'checkout', 'self_service', 'self_checkout']);
                    });
            });
        }
    }

    private function whereManualChannel(Builder $query): void
    {
        $query->where(function (Builder $builder) {
            $builder->whereHas('manualSubmission')
                ->orWhereNotNull('manual_payment_bundle_id')
                ->orWhereRaw("LOWER(COALESCE(provider_key, '')) LIKE ?", ['%manual%'])
                ->orWhereRaw("LOWER(COALESCE(source, '')) LIKE ?", ['%manual%'])
                ->orWhereRaw("LOWER(COALESCE(match_confidence, '')) = ?", ['manual'])
                ->orWhere(function (Builder $legacyAgentEntry) {
                    $legacyAgentEntry->whereDoesntHave('routingDecisions')
                        ->whereDoesntHave('providerTransactions')
                        ->where(function (Builder $providerBuilder) {
                            $providerBuilder->whereNull('provider_key')
                                ->orWhere('provider_key', '');
                        })
                        ->where(function (Builder $referenceBuilder) {
                            $referenceBuilder->whereRaw("UPPER(COALESCE(transaction_reference, '')) LIKE ?", ['UE%'])
                                ->orWhereRaw("UPPER(COALESCE(reference_number, '')) LIKE ?", ['UE%']);
                        });
                });
        });
    }

    private function whereSelfServiceChannel(Builder $query): void
    {
        $query
            ->whereDoesntHave('manualSubmission')
            ->whereNull('manual_payment_bundle_id')
            ->whereRaw("LOWER(COALESCE(provider_key, '')) NOT LIKE ?", ['%manual%'])
            ->whereRaw("LOWER(COALESCE(source, '')) NOT LIKE ?", ['%manual%'])
            ->whereRaw("LOWER(COALESCE(match_confidence, '')) != ?", ['manual'])
            ->where(function (Builder $builder) {
                $builder->whereHas('routingDecisions', function (Builder $decisionQuery) {
                    $decisionQuery->whereNotNull('provider_type_key')
                        ->whereRaw("LOWER(COALESCE(provider_type_key, '')) NOT LIKE ?", ['%manual%']);
                })
                    ->orWhereHas('providerTransactions')
                    ->orWhere(function (Builder $providerBuilder) {
                        $providerBuilder->whereNotNull('provider_key')
                            ->where('provider_key', '!=', '')
                            ->whereRaw("LOWER(COALESCE(provider_key, '')) NOT LIKE ?", ['%manual%']);
                    })
                    ->orWhereIn('source', ['hosted_checkout', 'payment_link', 'checkout', 'self_service', 'self_checkout']);
            });
    }

    private function dateExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? 'date(COALESCE(payments.completed_at, payments.created_at))'
            : 'DATE(COALESCE(payments.completed_at, payments.created_at))';
    }

    private function localDateExpression(): string
    {
        $offsets = $this->peakHoursOffsets();

        return DB::connection()->getDriverName() === 'sqlite'
            ? "date(COALESCE(payments.completed_at, payments.created_at), '{$offsets['sqlite']}')"
            : "DATE(CONVERT_TZ(COALESCE(payments.completed_at, payments.created_at), '+00:00', '{$offsets['mysql']}'))";
    }

    private function hourExpression(): string
    {
        $offsets = $this->peakHoursOffsets();

        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%H', COALESCE(payments.completed_at, payments.created_at), '{$offsets['sqlite']}')"
            : "HOUR(CONVERT_TZ(COALESCE(payments.completed_at, payments.created_at), '+00:00', '{$offsets['mysql']}'))";
    }

    private function dowExpressionRaw(): string
    {
        $offsets = $this->peakHoursOffsets();

        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%w', COALESCE(payments.completed_at, payments.created_at), '{$offsets['sqlite']}')"
            : "DAYOFWEEK(CONVERT_TZ(COALESCE(payments.completed_at, payments.created_at), '+00:00', '{$offsets['mysql']}'))";
    }

    private function peakHoursOffsets(): array
    {
        $timezone = CarbonTimeZone::create((string) config('ceo.peak_hours_timezone', 'Africa/Nairobi'));
        $offsetSeconds = $timezone->getOffset(now());
        $sign = $offsetSeconds < 0 ? '-' : '+';
        $absolute = abs($offsetSeconds);
        $hours = intdiv($absolute, 3600);
        $minutes = intdiv($absolute % 3600, 60);
        $totalMinutes = intdiv($absolute, 60);

        return [
            'mysql' => sprintf('%s%02d:%02d', $sign, $hours, $minutes),
            'sqlite' => $minutes === 0
                ? sprintf('%s%d hours', $sign, $hours)
                : sprintf('%s%d minutes', $sign, $totalMinutes),
        ];
    }

    private function normalizePeakHoursDow(int $raw, string $driver): int
    {
        return $driver === 'sqlite'
            ? ($raw + 6) % 7
            : ($raw + 5) % 7;
    }

    private function paymentMethod(Payment $payment): array
    {
        return $this->paymentPresenter->paymentMethod($payment);
    }

    private function paymentChannel(Payment $payment): array
    {
        return $this->paymentPresenter->paymentChannel($payment);
    }

    private function paymentChannelFromKey(string $key): array
    {
        return $this->paymentPresenter->paymentChannelFromKey($key);
    }

    private function serializeWindow(array $context): array
    {
        $isSingleDay = (bool) ($context['is_single_day'] ?? false);

        return [
            'horizon' => $context['horizon'],
            // For single-day the query bounds are UTC instants of a Nairobi day; surface the
            // Nairobi calendar date for display so the label doesn't slip to the prior UTC date.
            'from' => $isSingleDay ? $context['day_date'] : $context['from']->toDateString(),
            'to' => $isSingleDay ? $context['day_date'] : $context['to']->toDateString(),
            'prior_from' => $isSingleDay ? $context['prior_day_date'] : $context['prior_from']->toDateString(),
            'prior_to' => $isSingleDay ? $context['prior_day_date'] : $context['prior_to']->toDateString(),
            'days' => $context['days'],
            'bucket' => $context['bucket'],
            'target_currency' => $context['target_currency'],
            'is_single_day' => $isSingleDay,
            'is_today' => (bool) ($context['is_today'] ?? false),
            'timezone' => $context['timezone'] ?? null,
            'day_date' => $context['day_date'] ?? null,
            'prior_day_date' => $context['prior_day_date'] ?? null,
        ];
    }

    private function serializePlatform(Platform $platform): array
    {
        return [
            'id' => (int) $platform->id,
            'name' => $platform->name,
            'country' => $platform->country,
            'currency_code' => $platform->currency_code,
        ];
    }

    private function serializeMarketHealthRow(Platform $platform, int $profilesTotal, array $queue): array
    {
        $hasCredentials = filled($platform->wp_api_url)
            && filled($platform->wp_api_user)
            && filled($platform->wp_api_password);
        $status = $platform->health_status ?: MarketHealthService::STATUS_UNCONFIGURED;

        return [
            'id' => (int) $platform->id,
            'name' => $platform->name,
            'country' => $platform->country,
            'domain' => $platform->domain,
            'url' => $this->marketRootUrl($platform),
            'is_active' => (bool) $platform->is_active,
            'credentials_ready' => $hasCredentials,
            'health_status' => $status,
            'health_error' => $platform->health_error,
            'health_latency_ms' => $platform->health_latency_ms !== null ? (int) $platform->health_latency_ms : null,
            'health_checked_at' => optional($platform->health_checked_at)->toDateTimeString(),
            'health_down_since_at' => optional($platform->health_down_since_at)->toDateTimeString(),
            'health_consecutive_failures' => (int) ($platform->health_consecutive_failures ?? 0),
            'is_down' => $this->marketHealthService->isDown($status),
            'sync_last_synced_at' => optional($platform->sync_last_synced_at)->toDateTimeString(),
            'sync_last_status' => $platform->sync_last_status,
            'sync_queue_available' => (bool) ($queue['available'] ?? false),
            'profiles_total' => $profilesTotal,
        ];
    }

    private function marketRootUrl(Platform $platform): ?string
    {
        $domain = trim((string) ($platform->domain ?: ''));
        if ($domain !== '') {
            return preg_match('#^https?://#i', $domain) ? rtrim($domain, '/') : 'https://'.rtrim($domain, '/');
        }

        $apiUrl = trim((string) ($platform->wp_api_url ?: ''));
        if ($apiUrl === '') {
            return null;
        }

        return preg_replace('#/wp-json/.*$#', '', rtrim($apiUrl, '/')) ?: rtrim($apiUrl, '/');
    }

    private function percentDelta($current, $prior): ?float
    {
        if ($current === null || $prior === null || (float) $prior == 0.0) {
            return null;
        }

        return round((((float) $current - (float) $prior) / abs((float) $prior)) * 100, 1);
    }
}
