<?php

namespace App\Services;

use App\Models\Platform;
use App\Models\User;
use App\Services\Mcp\McpProtocolException;
use App\Services\Mcp\McpServer;
use App\Services\Mcp\RevenueReportingService;
use App\Services\Mcp\RevenueReportingWindow;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Additive CRM presenter; eligibility, receipt deduplication and FX remain MCP-owned. */
final class IntradayRevenueReportService
{
    public const CATEGORIES = ['subscription', 'renewal', 'contact_unlock', 'premium_content_sale', 'send_love', 'tour_pass', 'monetize_pass', 'other_paid_service'];

    public function __construct(private readonly RevenueReportingService $reporting, private readonly MarketAuthorizationService $markets) {}

    public function report(array $arguments, User $user): array
    {
        // The legacy exception is declared in McpServer.php, outside its PSR path.
        class_exists(McpServer::class);
        try {
            return $this->build($arguments, $user);
        } catch (McpProtocolException $exception) {
            throw ValidationException::withMessages(['report' => $exception->getMessage()]);
        }
    }

    private function build(array $arguments, User $user): array
    {
        $window = RevenueReportingWindow::fromArguments($arguments + ['timezone' => 'Africa/Nairobi']);
        $duration = $window->from->diffInSeconds($window->to);
        if ($duration > 366 * 86400) {
            throw ValidationException::withMessages(['to' => 'Choose a reporting window of at most 366 days.']);
        }
        $from = $window->from->setTimezone('Africa/Nairobi');
        $windows = [['key' => 'selected', 'from' => $from, 'to' => $window->to->setTimezone('Africa/Nairobi')]];
        foreach ($arguments['compare_dates'] ?? [] as $index => $date) {
            $start = CarbonImmutable::parse($date, 'Africa/Nairobi')->setTime($from->hour, $from->minute, $from->second);
            $windows[] = ['key' => 'comparison_'.($index + 1), 'from' => $start, 'to' => $start->addSeconds($duration)];
        }

        $results = [];
        $methods = collect();
        $employees = collect();
        foreach ($windows as $bounds) {
            if ($bounds['to']->gt(CarbonImmutable::now('Africa/Nairobi'))) {
                throw ValidationException::withMessages(['to' => 'Report and comparison end times must not be in the future.']);
            }
            $base = $this->reporting->report(array_filter([
                'from' => $bounds['from']->toIso8601String(), 'to' => $bounds['to']->toIso8601String(),
                'timezone' => 'Africa/Nairobi', 'platform_id' => $arguments['platform_id'] ?? null,
                'country' => $arguments['country'] ?? null,
            ], fn ($value) => $value !== null && $value !== ''), $user);
            $rows = $this->attribute($base['_rows']);
            $methods = $methods->merge($rows->pluck('method'));
            $employees = $employees->merge($rows->filter(fn ($row) => $row->employee_id !== null)
                ->map(fn ($row) => ['id' => $row->employee_id, 'name' => $row->employee_name]));
            $rows = $rows->filter(fn ($row) => (empty($arguments['employee_id']) || $row->employee_id === (int) $arguments['employee_id'])
                && (empty($arguments['method']) || $row->method === $arguments['method'])
                && (empty($arguments['category']) || $row->category === $arguments['category'])
            )->values();

            $results[] = [
                'key' => $bounds['key'], 'window' => $base['window'], ...$this->totals($rows),
                'subscription_revenue' => $this->totals($rows->whereIn('category', ['subscription', 'renewal'])),
                'visitor_unlocks' => $this->totals($rows->where('category', 'contact_unlock')),
                'countries' => $this->groups($rows, fn ($row) => mb_strtolower(trim($row->country)), fn ($group) => ['country' => $group->first()->country]),
                'platforms' => $this->groups($rows, fn ($row) => $row->platform_id, function ($group) use ($base) {
                    $platform = collect($base['platforms'])->firstWhere('platform_id', $group->first()->platform_id);

                    return ['platform_id' => (int) $group->first()->platform_id, 'name' => $platform['platform_label'] ?? 'Unassigned'];
                }),
                'employees' => $this->groups($rows->whereIn('category', ['subscription', 'renewal']), fn ($row) => $row->employee_id ?? 'unassigned', fn ($group) => ['employee_id' => $group->first()->employee_id, 'name' => $group->first()->employee_name]),
                'categories' => $this->groups($rows, fn ($row) => $row->category, fn ($group) => ['category' => $group->first()->category]),
                'methods' => $this->groups($rows, fn ($row) => $row->method, fn ($group) => ['method' => $group->first()->method]),
                'coverage' => [
                    'included_service_payment_records' => $rows->count(),
                    'fx_missing_payment_count' => $rows->whereNull('normalized_minor')->count(),
                    'fx_stale_payment_count' => $rows->where('fx_stale', true)->count(),
                    'missing_reference_count' => $rows->filter(fn ($row) => ! $row->receipt_key)->count(),
                    'missing_account_scope_count' => $rows->whereNull('account_key')->count(),
                    'unknown_funding_count' => $rows->where('funding', 'unknown')->count(),
                    'ambiguous_receipts_before_detail_filters' => $base['coverage']['ambiguous_receipt_records'],
                ],
            ];
        }
        $selectedCash = $results[0]['new_cash']['normalized_total'];
        foreach ($results as &$result) {
            $comparedCash = $result['new_cash']['normalized_total'];
            $result['selected_cash_change_percent'] = $result['key'] !== 'selected' && $selectedCash !== null && $comparedCash !== null && $comparedCash > 0
                ? round(100 * ($selectedCash - $comparedCash) / $comparedCash, 2) : null;
        }
        unset($result);

        return [
            'timezone' => 'Africa/Nairobi', 'as_of' => CarbonImmutable::now('Africa/Nairobi')->toIso8601String(),
            'filters' => $arguments, 'windows' => $results,
            'options' => [
                'platforms' => Platform::query()->when(is_array($scope = $this->markets->resolveAccessiblePlatformIds($user)), fn ($query) => $query->whereIn('id', $scope))->orderBy('name')->get(['id', 'name', 'country'])->all(),
                'methods' => $methods->unique()->sort()->values()->all(),
                'employees' => $employees->unique('id')->sortBy('name')->values()->all(),
                'categories' => self::CATEGORIES,
            ],
            'definitions' => [
                'new_cash' => 'Successful included external cash, excluding wallet redemptions, unknown funding and wallet top-ups; not settlement certification.',
                'earned_services' => 'Successful service-payment value, including wallet spending and unknown funding; excludes wallet top-ups. This is not accrual-accounting recognition.',
                'employee' => 'Current assigned employee on the payment-linked deal; subscription/renewal payments only. Not proof of historical collector or receipt-entry staff.',
                'method' => 'Recorded provider key, falling back to payment source; operator detail may not be retained.',
                'comparisons' => 'Same EAT start time and elapsed duration, including overnight or multi-day windows. Start inclusive, end exclusive.',
                'coverage' => 'CRM-recorded only. Missing USD remains unavailable; native currencies retained. Ambiguous receipt coverage is before employee/method/category filtering.',
            ],
        ];
    }

    private function attribute(Collection $rows): Collection
    {
        $attributes = collect();
        foreach ($rows->pluck('id')->chunk(1000) as $ids) {
            $attributes = $attributes->merge(DB::table('payments')->leftJoin('deals', 'deals.id', '=', 'payments.deal_id')
                ->leftJoin('users', 'users.id', '=', 'deals.assigned_to')->whereIn('payments.id', $ids)
                ->get(['payments.id', 'payments.provider_key', 'payments.source', 'users.id as employee_id', 'users.name as employee_name']));
        }
        $attributes = $attributes->keyBy('id');

        return $rows->map(function ($row) use ($attributes) {
            $details = $attributes->get($row->id);
            $isSubscription = in_array($row->category, ['subscription', 'renewal'], true);
            $row->employee_id = $isSubscription && $details?->employee_id !== null ? (int) $details->employee_id : null;
            $row->employee_name = $row->employee_id !== null ? $details->employee_name : 'Unassigned';
            $row->method = mb_strtolower(trim($details?->provider_key ?: ($details?->source ?: 'unknown')));

            return $row;
        });
    }

    private function groups(Collection $rows, callable $key, callable $labels): array
    {
        return $rows->groupBy($key)->map(fn ($group) => [...$labels($group), ...$this->totals($group)])->values()->all();
    }

    private function totals(Collection $rows): array
    {
        return [
            'new_cash' => $this->money($rows->where('funding', 'new_cash')),
            'earned_services' => $this->money($rows),
            'wallet_redemptions' => $this->money($rows->where('funding', 'wallet_redemption')),
            'unknown_funding' => $this->money($rows->where('funding', 'unknown')),
        ];
    }

    private function money(Collection $rows): array
    {
        return [
            'normalized_total' => $rows->contains(fn ($row) => $row->normalized_minor === null) ? null : $rows->sum('normalized_minor') / 100,
            'normalized_currency' => 'USD', 'payments_count' => $rows->count(),
            'source_breakdown' => $rows->groupBy('currency')->map(fn ($group) => $group->sum('native_minor') / 100)->sortKeys()->all(),
        ];
    }
}
