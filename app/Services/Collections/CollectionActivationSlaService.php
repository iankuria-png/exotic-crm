<?php

namespace App\Services\Collections;

use App\Models\Collections\CollectionReceipt;
use App\Models\Payment;
use App\Models\TimelineEvent;
use App\Services\SubscriptionActivationAuditService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Read-only receipt-cohort report. No provider calls or payment/entitlement writes. */
class CollectionActivationSlaService
{
    public const MAX_RECEIPTS = 50000;

    public function report(array $accountIds, array $input): array
    {
        $now = CarbonImmutable::now('Africa/Nairobi');
        $period = $input['period'] ?? 'today';
        $from = match ($period) {
            'week' => $now->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $now->startOfMonth(),
            'custom' => CarbonImmutable::parse($input['date_from'], 'Africa/Nairobi')->startOfDay(),
            default => $now->startOfDay(),
        };
        $to = $period === 'custom' ? CarbonImmutable::parse($input['date_to'], 'Africa/Nairobi')->startOfDay()->addDay() : $now;
        if ($from->greaterThan($now) || ($period === 'custom' && substr($input['date_to'], 0, 10) > $now->toDateString())) {
            throw ValidationException::withMessages(['date_to' => 'Choose dates up to today in EAT.']);
        }
        $to = $to->min($now);
        $query = CollectionReceipt::whereIn('account_id', $accountIds);
        $upperId = (int) ((clone $query)->max('id') ?? 0);
        $query->where('id', '<=', $upperId)
            ->whereRaw('COALESCE(provider_at, first_received_at, created_at) >= ?', [$from->utc()])
            ->whereRaw('COALESCE(provider_at, first_received_at, created_at) < ?', [$to->utc()]);
        $captured = (clone $query)->count();
        if ($captured > self::MAX_RECEIPTS) {
            throw ValidationException::withMessages(['period' => 'This period contains more than 50,000 receipts. Choose a shorter period or one receiving market. No partial SLA was calculated.']);
        }
        $durations = ['all' => [], 'automatic' => [], 'staff' => [], 'unknown' => []];
        $excluded = array_fill_keys(['historical', 'funds_not_available', 'conflicting_evidence', 'incomplete_reference_lookup', 'incomplete_payment_evidence', 'missing_payment_time', 'missing_activation_time', 'invalid_timing'], 0);
        $waiting = $overdue = $oldest = 0;
        $bases = ['provider' => 0, 'phone_arrival' => 0];
        $query->with(['allocation.effects', 'sale'])->chunkById(100, function ($receipts) use (&$durations, &$excluded, &$waiting, &$overdue, &$oldest, &$bases, $now) {
            $usage = app(CollectionReceiptStatusService::class)->forReceipts($receipts);
            // Do not invoke the shared resolver's legacy per-payment fallback for a report.
            $owned = $receipts->filter(fn ($r) => $r->allocation || $r->sale)->values();
            $activations = app(CollectionActivationAttribution::class)->forReceipts($owned, []);
            $recorded = $this->recordedActivations($receipts, $usage);
            foreach ($receipts as $receipt) {
                $status = $usage[$receipt->id] ?? [];
                $reason = $receipt->historical_only ? 'historical'
                    : (! in_array($receipt->funds_state, ['observed', 'statement_verified'], true) ? 'funds_not_available'
                        : (! empty($receipt->conflicts) || ($status['state'] ?? null) === 'conflict' ? 'conflicting_evidence'
                            : (empty($status['complete']) ? 'incomplete_reference_lookup' : null)));
                // Saturated lookups take precedence over their advisory conflict status.
                if (! $reason || $reason === 'conflicting_evidence') {
                    if (empty($status['complete'])) {
                        $reason = 'incomplete_reference_lookup';
                    }
                }
                $reason ??= $receipt->principal_minor > 0 && $receipt->currency ? null : 'incomplete_payment_evidence';
                $paid = $receipt->provider_at ?? $receipt->first_received_at;
                $reason ??= $paid ? null : 'missing_payment_time';
                if ($reason) {
                    $excluded[$reason]++;

                    continue;
                }
                $activation = $activations[$receipt->id] ?? $recorded[$receipt->id] ?? null;
                $completed = $activation && ! $activation['pending'];
                $at = $this->confirmedTime($receipt, $activation);
                if ($completed && ! $at) {
                    $excluded['missing_activation_time']++;

                    continue;
                }
                // Already-recorded subscriptions without timing are unknown, never new waiting work.
                if (! $activation && ($status['state'] ?? null) === 'already_recorded') {
                    $excluded['missing_activation_time']++;

                    continue;
                }
                $paidAt = CarbonImmutable::instance($paid);
                $seconds = $completed ? $paidAt->diffInSeconds($at, false) : $paidAt->diffInSeconds($now, false);
                if ($seconds < 0 || ($at && $at->greaterThan($now))) {
                    $excluded['invalid_timing']++;

                    continue;
                }
                $bases[$receipt->provider_at ? 'provider' : 'phone_arrival']++;
                if ($completed) {
                    $kind = in_array($activation['kind'], ['automatic', 'staff'], true) ? $activation['kind'] : 'unknown';
                    $durations['all'][] = $seconds;
                    $durations[$kind][] = $seconds;
                } else {
                    $waiting++;
                    $overdue += $seconds > 120 ? 1 : 0;
                    $oldest = max($oldest, $seconds);
                }
            }
        });
        $groups = array_map(fn ($values) => $this->summarize($values), $durations);

        return [
            'timezone' => 'Africa/Nairobi', 'as_of' => $now->toIso8601String(), 'period' => $period,
            'window' => ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String()],
            'receipt_id_watermark' => $upperId, 'target_seconds' => 120,
            'summary' => $groups['all'] + ['captured' => $captured, 'waiting' => $waiting, 'waiting_overdue' => $overdue, 'oldest_waiting_seconds' => $waiting ? $oldest : null],
            'groups' => $groups, 'coverage' => ['excluded' => $excluded, 'timing_basis' => $bases],
            'definitions' => [
                'scope' => 'All captured incoming office payment receipts in this period and receiving market. Online checkout payments without a captured receipt are outside this report.',
                'cohort' => 'Selected by provider paid time, otherwise phone arrival; record creation is used only to count receipts with missing timing evidence. Custom dates include the whole end date up to now. Weeks start Monday. All dates use EAT.',
                'timing' => 'Provider paid time (otherwise phone arrival) to confirmed activation. Waiting age is measured at the report refresh time, including for past payment periods.',
                'rate' => 'Within two minutes divided by measured completed activations. Waiting payments are shown separately and are not passes. Exactly 120 seconds meets the target.',
                'coverage' => 'Historical imports, unavailable funds, conflicting or incomplete reference evidence, missing times and invalid timing are excluded from SLA calculations. Unknown actors with confirmed timing remain in the measured total.',
                'historical_attribution' => 'Already-recorded payments use exact retained activation snapshots or their exact linked deal time. Other legacy audit evidence is not reconstructed by this report.',
            ],
        ];
    }

    private function confirmedTime(CollectionReceipt $receipt, ?array $activation): ?CarbonImmutable
    {
        if (! $activation || $activation['pending']) {
            return null;
        }
        if ($receipt->allocation && ! data_get($receipt->allocation->purchase_snapshot, 'receipt_link')) {
            $at = $receipt->allocation->effects->filter(fn ($e) => ! $e->superseded_at && $e->state === 'succeeded'
                && in_array($e->effect_kind, ['primary_paid', 'target_paid', 'verification_only'], true) && $e->verified_at)->sortBy('verified_at')->first()?->verified_at;
        } elseif ($receipt->sale && ! $receipt->allocation) {
            $at = $receipt->sale->confirmed_at;
        } else {
            $at = $activation['at'] ?? null;
        }

        try {
            return $at ? CarbonImmutable::parse($at) : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /** Exact retained evidence, in fixed queries per chunk; never calls the per-payment legacy resolver. */
    private function recordedActivations(Collection $receipts, array $usage): array
    {
        $ids = $receipts->filter(fn ($r) => ! $r->allocation && ! $r->sale && ($usage[$r->id]['complete'] ?? false)
            && ($usage[$r->id]['state'] ?? null) === 'already_recorded')
            ->map(fn ($r) => $usage[$r->id]['matches'][0]['payment_id'])->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }
        $payments = Payment::with('deal')->whereIn('id', $ids)->get()->keyBy('id');
        $events = TimelineEvent::where('entity_type', 'deal')->where('event_type', SubscriptionActivationAuditService::EVENT)
            ->whereIn('entity_id', $payments->pluck('deal_id')->filter()->unique()->values())
            ->whereIn('content->payment_id', $ids)->orderBy('id')->get()
            ->filter(fn ($event) => ($p = $payments[(int) data_get($event->content, 'payment_id')] ?? null)
                && (int) $event->entity_id === (int) $p->deal_id && (int) $event->platform_id === (int) $p->platform_id)
            ->unique(fn ($e) => (int) data_get($e->content, 'payment_id'))->keyBy(fn ($e) => (int) data_get($e->content, 'payment_id'));
        $out = [];
        foreach ($receipts as $r) {
            $payment = $payments[$usage[$r->id]['matches'][0]['payment_id'] ?? 0] ?? null;
            if (! $payment) {
                continue;
            }
            $event = $events[$payment->id] ?? null;
            $execution = data_get($event?->content, 'execution');
            $out[$r->id] = ['kind' => $execution === 'automatic' ? 'automatic' : ($execution === 'staff' ? 'staff' : 'unknown'),
                'pending' => false, 'at' => $event ? data_get($event->content, 'activated_at')
                    : ((int) $payment->deal?->payment_id === (int) $payment->id ? $payment->deal?->activated_at : null)];
        }

        return $out;
    }

    private function summarize(array $values): array
    {
        sort($values, SORT_NUMERIC);
        $count = count($values);
        $within = count(array_filter($values, fn ($v) => $v <= 120));
        $middle = intdiv($count, 2);

        return ['activated' => $count, 'within_target' => $within, 'over_target' => $count - $within,
            'within_target_percent' => $count ? round(100 * $within / $count, 1) : null,
            'median_seconds' => $count ? ($count % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2) : null,
            'max_seconds' => $count ? $values[$count - 1] : null];
    }
}
