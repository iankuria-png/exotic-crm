<?php

namespace App\Services\Mcp;

use App\Models\LoveGift;
use App\Models\Payment;
use App\Models\User;
use App\Models\VisitorContentPurchase;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * One compact report per revenue stream. Money uses the same eligible collections as the exact
 * revenue tools; buyer-to-seller streams also show what the seller was credited.
 */
final class RevenueStreamReport
{
    /** stream => [payment purposes, collection categories, model recording the seller's credit] */
    private const STREAMS = [
        'subscriptions' => [['subscription'], ['subscription', 'renewal'], null],
        'contact_unlocks' => [['visitor_contact_unlock'], ['contact_unlock'], null],
        'content_sales' => [['premium_content_sale'], ['premium_content_sale'], VisitorContentPurchase::class],
        'gifts' => [['send_love'], ['send_love'], LoveGift::class],
        'passes' => [['tour_pass', 'monetize_pass'], ['tour_pass', 'monetize_pass'], null],
    ];

    public const OPTIONS = ['all', 'subscriptions', 'contact_unlocks', 'content_sales', 'gifts', 'passes'];

    private const STATES = ['successful', 'pending', 'failed', 'needs_review', 'refunded_or_reversed'];

    public function __construct(private readonly RevenueReportingService $collections) {}

    public function report(array $arguments, User $user): array
    {
        $stream = $arguments['stream'];
        $bucket = $arguments['bucket'] ?? null;
        if (! in_array($stream, self::OPTIONS, true)) {
            throw McpProtocolException::rpc(-32602, 'Unknown revenue stream. Use '.implode(', ', self::OPTIONS).'.', 'invalid_params', 422);
        }
        if ($bucket !== null && ! in_array($bucket, ['day', 'week', 'month'], true)) {
            throw McpProtocolException::rpc(-32602, 'Stream reports support day, week or month buckets.', 'invalid_params', 422);
        }
        $window = RevenueReportingWindow::fromArguments($arguments);
        $sites = $this->collections->platforms($arguments, $user)->orderBy('id')->get(['id', 'name', 'country', 'domain'])
            ->each(fn ($site) => $site->country = $this->country($site->country))->keyBy('id');
        if (isset($arguments['country'])) {
            $wanted = mb_strtolower($this->country((string) $arguments['country']));
            $sites = $sites->filter(fn ($site) => mb_strtolower($site->country) === $wanted);
            if ($sites->isEmpty()) {
                throw McpProtocolException::rpc(-32602, 'Country is unknown or outside this account scope.', 'invalid_params', 422);
            }
        }
        $streams = $stream === 'all' ? self::STREAMS : [$stream => self::STREAMS[$stream]];
        $categories = collect($streams)->flatMap(fn ($definition) => $definition[1])->all();
        $settled = $this->collections->rows($sites->keys(), $window, $categories);
        $attempts = $this->unsettled($sites->keys(), $window, collect($streams)->flatMap(fn ($definition) => $definition[0])->all());

        $reports = [];
        foreach ($streams as $key => [$purposes, $categories, $settlement]) {
            $rows = $this->classify($settled->whereIn('category', $categories), $settlement)
                ->concat($attempts->whereIn('purpose', $purposes));
            $figures = fn (Collection $group) => $this->figures($group, $settlement !== null);
            $reports[] = ['stream' => $key, ...$figures($rows),
                'countries' => $rows->groupBy(fn ($row) => $sites[$row->platform_id]->country)
                    ->map(fn ($group, $country) => ['country' => $country, ...$figures($group),
                        'websites' => $group->groupBy('platform_id')->sortKeys()->map(fn ($items, $id) => [
                            'platform_id' => $id, 'website' => $this->website($sites[$id]), ...$figures($items),
                        ])->values()->all()])
                    ->sortByDesc(fn ($row) => $row['gross_sales']['usd'] ?? -1)->values()->all(),
                ...($bucket === null ? [] : ['periods' => $rows->groupBy(fn ($row) => $this->period($row->occurred_at, $bucket, $window->timezone))
                    ->sortKeys()->map(fn ($group, $period) => ['period' => $period, ...$figures($group)])->values()->all()]),
            ];
        }
        // Only aggregates leave the server, so only they count towards the daily row budget.
        $count = array_sum(array_map(fn ($report) => count($report['countries']), $reports));
        $partial = $settled->contains(fn ($row) => $row->normalized_minor === null || $row->disposition !== 'included' || $row->funding === 'unknown');

        $included = $settled->where('disposition', 'included');

        return ['window' => $window->serialize() + ['bucket' => $bucket], 'exchange_rates' => $this->collections->exchangeRates($included), 'streams' => $reports, '_report_meta' => [
            'result_state' => $count === 0 ? 'no_data' : ($partial ? 'partial' : 'complete'),
            'row_count' => $count,
            'caveats' => [
                'gross_sales is new money received from customers, before payment-provider fees. Purchases made with wallet credit are counted as successful but valued separately as paid_from_wallet.',
                'For content_sales and gifts, exotic_commission is gross_sales minus seller_earnings. Sellers are credited in Exotic wallet credit, so what they later spend on Exotic appears as paid_from_wallet in the stream they spend it on. Other streams have no seller share.',
                'Successful payments are dated by completion; pending and failed payments by when they were started. Pending subscriptions include payment links nobody has paid.',
                'exchange_rates shows the source and date behind every usd figure. basis=official is the central bank; fallback is a market rate used because no official rate was available; market is the rate in use before December 2026. carried_forward_days above 0 means the latest published rate was used for later payments.',
                'A null usd means a rate is missing, and null seller figures mean a sale has no settlement record. Neither means zero.',
            ],
        ]];
    }

    /** Marks refunds and attaches each sale's seller credit from its settlement record. */
    private function classify(Collection $rows, ?string $settlement): Collection
    {
        $records = $settlement === null ? collect() : $rows->pluck('id')->chunk(1000)->flatMap(fn ($ids) => $settlement::query()
            ->whereIn('payment_id', $ids)->get(['payment_id', 'status', 'creator_credit_amount']))->keyBy('payment_id');

        return $rows->map(function ($row) use ($records) {
            $record = $records->get($row->id);
            $row->state = match (true) {
                $row->disposition !== 'included' => 'needs_review',
                $record?->status === 'refunded' => 'refunded_or_reversed',
                default => 'successful',
            };
            $row->seller_minor = $record === null ? null : (int) round((float) $record->creator_credit_amount * 100);

            return $row;
        });
    }

    /** Payments that did not become revenue. Eligible successes come from the shared collections query. */
    private function unsettled(Collection $platformIds, RevenueReportingWindow $window, array $purposes): Collection
    {
        $reversed = "'reversed','refunded','refund','chargeback'";
        $rows = Payment::query()->businessVisible()->whereIn('payments.platform_id', $platformIds)->where('payments.amount', '>', 0)
            ->where(fn ($q) => $q->whereIn('payments.purpose', $purposes)->when(in_array('subscription', $purposes, true), fn ($q) => $q->orWhereNull('payments.purpose')))
            ->where(fn ($q) => $q->whereNull('payments.source')->orWhereNotIn('payments.source', ['free_trial', 'complimentary']))
            ->where('payments.created_at', '>=', $window->from->format('Y-m-d H:i:s'))->where('payments.created_at', '<', $window->to->format('Y-m-d H:i:s'))
            ->selectRaw("payments.platform_id, COALESCE(payments.purpose, 'subscription') AS purpose, payments.created_at AS occurred_at")
            ->selectRaw("CASE WHEN payments.status = 'failed' THEN 'failed' WHEN payments.status = 'reversed' OR payments.resolution_code IN ($reversed) THEN 'refunded_or_reversed'
                WHEN payments.status IN ('initiated','pending') THEN 'pending' WHEN payments.reconciliation_state = 'manual_review' THEN 'needs_review' END AS state")
            ->toBase()->limit(50001)->get();
        if ($rows->count() > 50000) {
            throw McpProtocolException::rpc(-32602, 'Reporting window exceeds 50,000 payment records; narrow the interval.', 'report_limit', 422);
        }

        return $rows->whereNotNull('state')->values();
    }

    private function figures(Collection $rows, bool $hasSellers): array
    {
        $successful = $rows->where('state', 'successful');
        $cash = $successful->where('funding', 'new_cash');
        $counts = $rows->countBy('state');
        $figures = [
            'transactions' => collect(self::STATES)->mapWithKeys(fn ($state) => [$state => $counts[$state] ?? 0])->all(),
            'gross_sales' => $this->money($cash, fn ($row) => [$row->native_minor, $row->normalized_minor]),
        ];
        foreach (['wallet_redemption' => 'paid_from_wallet', 'unknown' => 'unconfirmed_funding'] as $funding => $label) {
            if (($other = $successful->where('funding', $funding))->isNotEmpty()) {
                $figures[$label] = $this->money($other, fn ($row) => [$row->native_minor, $row->normalized_minor]);
            }
        }
        if ($hasSellers) {
            $known = ! $cash->contains(fn ($row) => $row->seller_minor === null);
            // Seller and Exotic cents always add back to the sale's own converted cents.
            $seller = fn ($row) => [$row->seller_minor, $row->normalized_minor === null ? null : (int) round($row->normalized_minor * $row->seller_minor / $row->native_minor)];
            $figures['seller_earnings'] = $known ? $this->money($cash, $seller) : null;
            $figures['exotic_commission'] = $known ? $this->money($cash, fn ($row) => [$row->native_minor - $seller($row)[0], $row->normalized_minor === null ? null : $row->normalized_minor - $seller($row)[1]]) : null;
        }

        return $figures;
    }

    /** @param callable $minor returns [local minor units, USD cents or null] for one payment */
    private function money(Collection $rows, callable $minor): array
    {
        $amounts = $rows->map(fn ($row) => ['currency' => $row->currency, 'local' => $minor($row)[0], 'usd' => $minor($row)[1]]);

        return [
            'local' => (object) $amounts->groupBy('currency')->map(fn ($group) => $group->sum('local') / 100)->sortKeys()->all(),
            'usd' => $amounts->contains(fn ($row) => $row['usd'] === null) ? null : $amounts->sum('usd') / 100,
        ];
    }

    private function period(string $occurredAt, string $bucket, string $timezone): string
    {
        $date = CarbonImmutable::parse($occurredAt, 'UTC')->setTimezone($timezone);

        return (match ($bucket) {
            'week' => $date->startOfWeek(CarbonImmutable::MONDAY), 'month' => $date->startOfMonth(), default => $date,
        })->toDateString();
    }

    private function country(?string $country): string
    {
        $country = trim((string) $country);

        // The second Rwanda site stores its country as "RW".
        return strcasecmp($country, 'RW') === 0 ? 'Rwanda' : ($country ?: 'Unassigned');
    }

    private function website(object $site): string
    {
        return trim((string) preg_replace('#^https?://#i', '', (string) $site->domain), '/') ?: $site->name;
    }
}
