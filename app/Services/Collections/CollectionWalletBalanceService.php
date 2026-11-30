<?php

namespace App\Services\Collections;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionEvent;
use App\Models\Collections\CollectionReceipt;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Receiving-wallet balances as reported by the provider's own credit SMS. Each value is the balance the
 * message stated after that credit; nothing is computed or inferred, and unverifiable messages are ignored.
 */
class CollectionWalletBalanceService
{
    /** @return array<int, array{minor: int, currency: string, at: ?string}> receipt id => balance after that payment */
    public function forReceipts(Collection $receipts): array
    {
        if ($receipts->isEmpty()) {
            return [];
        }
        $parser = app(CollectionParserRegistry::class);
        $byId = $receipts->keyBy('id');
        $events = CollectionEvent::whereIn('receipt_id', $byId->keys())->where('state', 'parsed')->where('event_kind', 'sms:received')
            ->orderBy('sms_received_at')->orderBy('id')->limit(400)->get();
        $out = [];
        foreach ($events as $event) {
            $receipt = $byId[$event->receipt_id] ?? null;
            if (! $receipt || $event->account_id !== $receipt->account_id) {
                continue;
            }
            $balance = $this->verified($parser, $event, $receipt->reference_norm, $receipt->currency, $receipt->principal_minor);
            if ($balance !== null) {
                // Paired messages for one payment report the same balance; keep the latest statement.
                $out[$receipt->id] = ['minor' => $balance, 'currency' => $receipt->currency, 'at' => $event->sms_received_at?->toIso8601String()];
            }
        }

        return $out;
    }

    /** Existing CRM consumers receive only accounts with an actual stated balance. */
    public function latest(array $accountIds): array
    {
        return array_values(array_filter($this->coverage($accountIds), fn (array $row): bool => $row['minor'] !== null));
    }

    /**
     * Authorized-account coverage for MCP. A recent SMS snapshot is not a live provider balance.
     * Never derive a receiving balance from collections, PawaPay payments or wallet redemptions.
     */
    public function coverage(array $accountIds): array
    {
        $registry = app(CollectionParserRegistry::class);
        $rows = [];
        foreach (CollectionAccount::whereIn('id', $accountIds)->orderBy('label')->get() as $account) {
            $parser = $registry->forAccount($account);
            $events = CollectionEvent::where('account_id', $account->id)->where('event_kind', 'sms:received')
                ->whereIn('source_kind', ['live', 'historical'])
                ->orderByDesc('sms_received_at')->orderByDesc('id')->limit(501)->get();
            $truncated = $events->count() > 500;
            $complete = ! $truncated;
            $events = $events->take(500);
            $receipts = CollectionReceipt::where('account_id', $account->id)
                ->whereIn('id', $events->pluck('receipt_id')->filter())->get()->keyBy('id');
            $conflicts = DB::table('collection_event_conflicts')->whereIn('event_id', $events->pluck('id'))
                ->pluck('event_id')->flip();
            $best = null;
            $candidates = [];
            $statements = [];
            $balanceConflicts = [];
            $validEventIds = [];
            foreach ($events as $event) {
                $receipt = $receipts->get($event->receipt_id);
                if (! $parser || $event->state !== 'parsed' || ! $receipt || $conflicts->has($event->id)
                    || ! empty($receipt->conflicts) || ! $event->sms_received_at
                    || $event->sms_received_at->gt(now()->addMinutes(2))) {
                    continue;
                }
                $data = $event->normalized ?? [];
                $credit = $parser->parse((string) ($data['sender'] ?? ''), (string) ($data['message'] ?? ''));
                if (($credit['kind'] ?? '') !== 'credit' || ($credit['reference'] ?? null) !== $receipt->reference_norm
                    || ($credit['currency'] ?? null) !== $account->currency || $receipt->currency !== $account->currency
                    || ($credit['principal_minor'] ?? null) !== $receipt->principal_minor) {
                    continue;
                }
                $balance = $parser->balanceMinor((string) ($data['message'] ?? ''));
                if ($balance === null) {
                    continue;
                }
                // Provider time wins over delivery time, so delayed/redelivered old credits cannot refresh age.
                $providerAt = ! empty($credit['provider_at']) ? CarbonImmutable::parse($credit['provider_at'], 'UTC') : null;
                if ($providerAt && (! $receipt->provider_at || abs($providerAt->diffInSeconds($receipt->provider_at)) > 120)) {
                    continue;
                }
                $paired = ($credit['time_source'] ?? '') === 'paired_view' && $receipt->provider_at;
                $at = $providerAt ?? ($paired ? CarbonImmutable::instance($receipt->provider_at) : CarbonImmutable::instance($event->sms_received_at));
                if ($at->gt(now()->addMinutes(2)) || $at->gt($event->sms_received_at->copy()->addMinutes(2))) {
                    continue;
                }
                $validEventIds[] = $event->id;
                $candidate = ['minor' => $balance, 'at' => $at->toIso8601String(), 'received_at' => $event->sms_received_at->toIso8601String(),
                    'ingested_at' => $event->ingested_at?->toIso8601String(), 'receipt_id' => (int) $receipt->id,
                    'time_basis' => $providerAt ? 'provider_statement' : ($paired ? 'paired_provider_statement' : 'original_sms_received'),
                    'source_kind' => $event->source_kind, 'event_id' => $event->id,
                    'view_priority' => ($credit['family'] ?? '') === 'till_momopay' ? 1 : 0];
                $key = $receipt->id.':'.$at->timestamp;
                $candidate['statement_key'] = $key;
                foreach ($statements[$key] ?? [] as $prior) {
                    $roundedPair = $account->provider_key === 'mtn_momopay_ug'
                        && $prior['view_priority'] !== $candidate['view_priority']
                        && ($prior['view_priority'] === 0 ? $prior['minor'] : $candidate['minor']) % 100 === 0
                        && abs($prior['minor'] - $candidate['minor']) < 100;
                    if ($prior['minor'] !== $candidate['minor'] && ! $roundedPair) {
                        $balanceConflicts[$key] = true;
                    }
                }
                $statements[$key][] = $candidate;
                $candidates[] = $candidate;
            }
            foreach ($candidates as $candidate) {
                if (isset($balanceConflicts[$candidate['statement_key']])) {
                    continue;
                }
                $at = CarbonImmutable::parse($candidate['at']);
                $receivedAt = CarbonImmutable::parse($candidate['received_at']);
                $sameStatement = $best && $best['receipt_id'] === $candidate['receipt_id'] && $at->eq(CarbonImmutable::parse($best['at']));
                $preferDetailed = $sameStatement && $candidate['view_priority'] > $best['view_priority'];
                $compareDelivery = ! $sameStatement || $candidate['view_priority'] === $best['view_priority'];
                if (! $best || $at->gt(CarbonImmutable::parse($best['at'])) || $preferDetailed
                    || ($compareDelivery && $at->eq(CarbonImmutable::parse($best['at']))
                        && ($receivedAt->gt(CarbonImmutable::parse($best['received_at']))
                            || ($receivedAt->eq(CarbonImmutable::parse($best['received_at'])) && $candidate['event_id'] > $best['event_id'])))) {
                    // Uganda's paired wallet view rounds cents; retain the detailed MoMoPay statement.
                    $best = $candidate;
                }
            }
            // Older unscanned SMS cannot contain a valid provider clock beyond receive time +2min.
            // Prove the newest snapshot without decrypting the account's entire historical inbox.
            if (! $complete && $best && $events->last()?->sms_received_at
                && CarbonImmutable::parse($best['at'])->gt($events->last()->sms_received_at->copy()->addMinutes(2))) {
                $complete = true;
            }
            $captureAt = DB::table('collection_sim_bindings as bindings')
                ->join('collection_devices as devices', 'devices.id', '=', 'bindings.device_id')
                ->where('bindings.account_id', $account->id)->whereNull('bindings.valid_until')->whereNull('devices.revoked_at')
                ->max('devices.last_seen_at');
            $captureAt = $captureAt ? CarbonImmutable::parse($captureAt, 'UTC') : null;
            $captureStatus = ! $captureAt ? 'unavailable' : ($captureAt->lt(now()->subMinutes(15)) ? 'stale' : 'recent_contact');
            $warnings = $balanceConflicts ? ['conflicting_sms_balance_statements'] : [];
            if ($captureStatus !== 'recent_contact') {
                $warnings[] = $captureAt ? 'receiving_device_contact_stale' : 'receiving_device_not_reporting';
            }
            if (! $complete) {
                $warnings[] = 'scan_limit_reached';
            }
            if ($account->suspended_at) {
                $warnings[] = 'receiving_capture_suspended';
            }
            if (! $parser) {
                $warnings[] = 'incoming_sms_balance_source_not_configured';
            }
            if ($events->contains(fn ($event) => ! $event->sms_received_at || $event->sms_received_at->gt(now()->addMinutes(2)))) {
                $warnings[] = 'invalid_observation_clock';
            }
            if ($best && $events->contains(fn ($event) => ! in_array($event->id, $validEventIds, true)
                && $event->sms_received_at && $event->sms_received_at->gte(CarbonImmutable::parse($best['received_at'])))) {
                // Includes newer parsed credits without balances, parser drift and quarantined observations.
                $warnings[] = 'newer_or_conflicting_sms_not_verified';
            }
            if (! $best) {
                $warnings[] = 'no_verified_sms_balance_in_search_window';
            }
            $rows[] = array_merge(['account_id' => $account->id, 'label' => $account->label, 'minor' => null,
                'currency' => $account->currency, 'at' => null, 'received_at' => null, 'ingested_at' => null,
                'receipt_id' => null, 'time_basis' => null, 'source_kind' => null], $best ?? [], [
                    'coverage_complete' => $complete, 'search_truncated' => $truncated, 'search_limit' => 500, 'warnings' => array_values(array_unique($warnings)),
                    'device_contact_status' => $captureStatus, 'device_last_seen_at' => $captureAt?->toIso8601String(),
                    'device_contact_stale_after_minutes' => 15,
                ]);
        }

        return $rows;
    }

    private function verified(CollectionParserRegistry $parser, CollectionEvent $event, string $reference, string $currency, int $principal): ?int
    {
        $data = $event->normalized ?? [];
        $body = (string) ($data['message'] ?? '');
        $credit = $parser->parse((string) ($data['sender'] ?? ''), $body);
        if (($credit['kind'] ?? '') !== 'credit' || ($credit['reference'] ?? null) !== $reference
            || ($credit['currency'] ?? null) !== $currency || ($credit['principal_minor'] ?? null) !== $principal) {
            return null;
        }

        return $parser->balanceMinor((string) ($data['sender'] ?? ''), $body);
    }
}
