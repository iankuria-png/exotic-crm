<?php

namespace App\Services\Collections;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionDevice;
use App\Models\Collections\CollectionEvent;
use App\Models\Collections\CollectionReceipt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CollectionReceiptService
{
    public function process(int $eventId): ?CollectionReceipt
    {
        return DB::transaction(function () use ($eventId) {
            $event = CollectionEvent::lockForUpdate()->findOrFail($eventId);
            if ($event->state !== 'unparsed') {
                return $event->receipt_id ? CollectionReceipt::find($event->receipt_id) : null;
            }
            $account = CollectionAccount::whereKey($event->account_id)->lockForUpdate()->firstOrFail();
            // Intake order fixes first provenance even if outbox jobs are retried out of order.
            $first = CollectionEvent::where('account_id', $account->id)->where('state', 'unparsed')
                ->orderBy('ingested_at')->orderBy('id')->value('id');
            if ((int) $first !== (int) $event->id) {
                throw new CollectionException('earlier_intake_parse_pending');
            }
            $parser = app(CollectionParserRegistry::class)->forAccount($account);
            $observation = $parser?->parse($event->normalized['sender'], $event->normalized['message']) ?? ['kind' => 'unsupported', 'reason' => 'parser_not_available'];
            $event->parse_version = $parser ? $parser::VERSION : null;
            if (! in_array($observation['kind'], ['credit', 'hold']) || empty($observation['reference'])) {
                $event->fill(['state' => 'quarantined', 'quarantine_reason' => $observation['reason'] ?? 'reference_missing'])->save();
                if (($observation['kind'] ?? '') === 'hold') {
                    // Flag for staff; a reversal never stops the wallet (Ian, 11 Nov 2026).
                    DB::table('collection_audit')->insertOrIgnore(['receipt_id' => null, 'account_id' => $account->id, 'actor_id' => null,
                        'action' => 'unmatched_reversal_flagged', 'context' => json_encode(['event_id' => $event->id, 'reason' => $observation['reason'] ?? null]),
                        'dedupe_key' => 'unmatched-reversal:'.$event->id, 'created_at' => now()]);
                } elseif (($observation['reason'] ?? '') === 'reversal_revoked') {
                    // Provider restored a reversed credit; staff reconcile it, nothing is re-granted automatically.
                    DB::table('collection_audit')->insertOrIgnore(['receipt_id' => null, 'account_id' => $account->id, 'actor_id' => null,
                        'action' => 'reversal_revoked_flagged', 'context' => json_encode(['event_id' => $event->id, 'reference' => $observation['reference'] ?? null]),
                        'dedupe_key' => 'reversal-revoked:'.$event->id, 'created_at' => now()]);
                } elseif ($parser instanceof GhMtnMomoParser || $parser instanceof UgMtnMomoPayParser || $parser instanceof RwMtnMomoParser ? $parser->looksLikeCredit($event->normalized['message'] ?? '')
                    : preg_match('/^\S+\s+(?:confirmed|imethibitishwa).*?(?:received|Umepokea|Receive)/is', $event->normalized['message'] ?? '')) {
                    app(CollectionReceivingRecoveryService::class)->signal($account, 'receiving_parser_drift', null, $event);
                }

                return null;
            }
            $device = CollectionDevice::findOrFail($event->device_id);
            $providerAt = isset($observation['provider_at']) ? Carbon::parse($observation['provider_at'], 'UTC')
                // Layouts without a provider clock (Ghana MoMo) use the signed device receive time.
                : (($observation['time_source'] ?? null) === 'device_received' && $event->sms_received_at ? $event->sms_received_at->copy() : null);
            // Uganda's MoMoPay view has no clock; its paired wallet view supplies provider_at to the same receipt.
            // Its receive time only decides live vs historical, so arriving first never makes a live payment historical.
            $clock = $providerAt ?? (($observation['time_source'] ?? null) === 'paired_view' ? $event->sms_received_at : null);
            $historical = $event->source_kind !== 'live' || ! $device->cutover_at || ! $clock
                || $clock->lt($device->cutover_at) || ! $event->sms_received_at || $event->sms_received_at->lt($device->cutover_at);
            $receipt = CollectionReceipt::where('account_id', $account->id)->where('reference_norm', $observation['reference'])->lockForUpdate()->first();
            if (! $receipt) {
                $receipt = CollectionReceipt::create(['account_id' => $account->id, 'reference_raw' => $observation['reference_raw'] ?? $observation['reference'],
                    'reference_norm' => $observation['reference'], 'historical_only' => $historical,
                    'first_ingested_at' => $event->ingested_at, 'automation_epoch' => $event->automation_epoch,
                    'automation_eligible_at_ingest' => $event->automation_eligible_at_ingest,
                    'first_received_at' => $event->sms_received_at, 'last_received_at' => $event->sms_received_at,
                    'enrichment_deadline' => now()->addSeconds(config('collection.enrichment_seconds')),
                    'field_provenance' => [], 'conflicts' => []]);
            }
            $conflicts = $receipt->conflicts ?? [];
            $provenance = $receipt->field_provenance ?? [];
            if ($observation['kind'] === 'hold') {
                // Flag the payment for staff; the wallet keeps receiving and activating other payments.
                $receipt->funds_state = $observation['reason'] === 'reversal_completed' ? 'reversed' : 'disputed';
                DB::table('collection_audit')->insertOrIgnore(['receipt_id' => $receipt->id, 'account_id' => $account->id, 'actor_id' => null,
                    'action' => 'receipt_reversed_by_provider', 'context' => json_encode(['event_id' => $event->id, 'funds_state' => $receipt->funds_state]),
                    'dedupe_key' => 'provider-reversal:'.$receipt->id.':'.$receipt->funds_state, 'created_at' => now()]);
                $provenance['funds_state'][] = $event->id;
            } else {
                foreach (['principal_minor', 'currency', 'payer_phone'] as $field) {
                    $value = $observation[$field] ?? null;
                    if ($value === null) {
                        continue;
                    }
                    if ($receipt->$field !== null && (string) $receipt->$field !== (string) $value) {
                        $conflicts[] = $field.'_conflict';
                    } else {
                        $receipt->$field = $value;
                    }
                    $provenance[$field][] = $event->id;
                }
                if ($providerAt) {
                    if ($receipt->provider_at && abs($receipt->provider_at->diffInSeconds($providerAt, false)) > 120
                        || $receipt->provider_latest_at && abs($receipt->provider_latest_at->diffInSeconds($providerAt, false)) > 120) {
                        $conflicts[] = 'provider_time_conflict';
                    }
                    $receipt->provider_at = $receipt->provider_at ? min($receipt->provider_at, $providerAt) : $providerAt;
                    $receipt->provider_latest_at = $receipt->provider_latest_at ? max($receipt->provider_latest_at, $providerAt) : $providerAt;
                    $provenance['provider_at'][] = $event->id;
                    if ($providerAt->gt($event->sms_received_at->copy()->addMinutes(2))) {
                        $conflicts[] = 'provider_time_after_receive';
                    }
                }
                if ($receipt->currency !== $account->currency) {
                    $conflicts[] = 'account_currency_conflict';
                }
                if (! empty($observation['payer_identity'])) {
                    // Provider-stated payer identity (Ghana MoMo wallet name; Rwanda name + masked number suffix) keys learning and reviewed payer links.
                    $identity = app(CollectionPrivacy::class)->fingerprint($observation['payer_identity']);
                    if ($receipt->payer_fingerprint && ! hash_equals($receipt->payer_fingerprint, $identity)) {
                        $conflicts[] = 'payer_identity_conflict';
                    } else {
                        $receipt->payer_fingerprint = $identity;
                    }
                    $provenance['payer_fingerprint'][] = $event->id;
                } elseif ($receipt->payer_phone) {
                    $receipt->payer_fingerprint = app(CollectionPrivacy::class)->fingerprint($receipt->payer_phone);
                }
            }
            // Sticky historical classification, including an overlap discovered later.
            $receipt->historical_only = $receipt->historical_only || $historical;
            $receipt->last_received_at = $event->sms_received_at ? max($receipt->last_received_at ?? $event->sms_received_at, $event->sms_received_at) : $receipt->last_received_at;
            $receipt->conflicts = array_values(array_unique($conflicts));
            $receipt->field_provenance = $provenance;
            $receipt->version++;
            if ($conflicts || in_array($receipt->funds_state, ['reversed', 'disputed'])) {
                $receipt->decision_state = 'needs_review';
            }
            $receipt->save();
            $event->fill(['receipt_id' => $receipt->id, 'state' => 'parsed'])->save();
            app(CollectionIngestService::class)->outbox('decide', (string) $receipt->id, 'decide:'.$receipt->id.':'.$receipt->version);

            return $receipt;
        }, 3);
    }
}
