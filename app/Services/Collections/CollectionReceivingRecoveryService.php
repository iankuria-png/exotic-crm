<?php

namespace App\Services\Collections;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionDevice;
use App\Models\Collections\CollectionEvent;
use App\Models\Collections\CollectionReceivingIncident as Incident;
use App\Models\Collections\CollectionReceivingNoticeDismissal as Dismissal;
use App\Models\User;
use App\Services\MarketAuthorizationService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CollectionReceivingRecoveryService
{
    public const FORMAT = 'payment_filter_format_drift';

    public const RECOVERABLE = [self::FORMAT, 'sim_inventory_changed', 'sim_or_recipient_mismatch', 'sim_inventory_unavailable'];

    public function enabled(): bool
    {
        return config('collection.receiving_recovery_enabled', false)
            && Schema::hasTable('collection_receiving_incidents')
            && Schema::hasTable('collection_receiving_notice_dismissals')
            && Schema::hasTable('collection_receiving_operation_authorizations');
    }

    public function severity(string $reason): int
    {
        return match ($reason) {
            'sim_inventory_unavailable' => 0,
            self::FORMAT => 20,
            'receiving_parser_drift' => 50,
            'sim_inventory_changed', 'sim_or_recipient_mismatch' => 70,
            'transport_id_conflict' => 90,
            default => 100,
        };
    }

    /** Called under the existing device/account serialization; never acquires a device lock. */
    public function signal(CollectionAccount $account, string $reason, ?CollectionDevice $device = null, ?CollectionEvent $event = null, ?string $signalKey = null, bool $project = true): void
    {
        DB::transaction(function () use ($account, $reason, $device, $event, $signalKey, $project) {
            $account = CollectionAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $severity = $this->severity($reason);
            if ($project && $severity > 0 && (! $account->suspended_at || $severity > $this->severity((string) $account->suspension_reason))) {
                $account->update(['suspended_at' => $account->suspended_at ?? now(), 'suspension_reason' => $reason]);
            }
            if (! $this->enabled()) {
                return;
            }
            $subject = $device ? 'device:'.$device->id : 'account:'.$account->id;
            $row = Incident::where('account_id', $account->id)->where('subject_key', $subject)->where('reason', $reason)->where('active_slot', 1)->lockForUpdate()->first();
            $newEpisode = ! $row || ! $row->last_signal_active || ($signalKey !== null && $row->signal_key !== null && $signalKey !== $row->signal_key);
            if (! $row) {
                $row = new Incident(['id' => (string) Str::uuid(), 'account_id' => $account->id, 'device_id' => $device?->id,
                    'subject_key' => $subject, 'reason' => $reason, 'severity' => $severity, 'revision' => 1,
                    'active_slot' => 1, 'first_observed_at' => $event?->ingested_at ?? now(), 'first_event_id' => $event?->id]);
            } elseif ($newEpisode) {
                $row->revision++;
            }
            $row->fill(['last_signal_active' => true, 'last_observed_at' => $event?->ingested_at ?? now(),
                'last_failure_at' => $event?->ingested_at ?? now(), 'last_event_id' => $event?->id ?? $row->last_event_id,
                'first_event_id' => $row->first_event_id ?? $event?->id, 'signal_key' => $signalKey ?? $row->signal_key])->save();
            if ($newEpisode && $severity > 0) {
                Incident::where('account_id', $account->id)->where('active_slot', 1)->update(['manual_until' => null, 'manual_approved_revision_set' => null]);
            }
        }, 3);
    }

    public function signalDevice(CollectionDevice $device, string $reason, ?CollectionEvent $event = null, ?string $signalKey = null): void
    {
        foreach (CollectionAccount::whereIn('id', DB::table('collection_sim_bindings')->where('device_id', $device->id)->whereNull('valid_until')->select('account_id'))->orderBy('id')->get() as $account) {
            $this->signal($account, $reason, $device, $event, $signalKey);
        }
    }

    /** Observe signal clearance without silently releasing an account suspension. */
    public function observe(CollectionDevice $device, CollectionEvent $event): void
    {
        if (! $this->enabled() || $event->source_kind !== 'live' || $event->event_kind !== 'system:ping'
            || ! app(CollectionDeviceHealthService::class)->freshCaptureObservation($device, $event->normalized ?? [])) {
            return;
        }
        $cap = $event->normalized['capture'] ?? [];
        if (($cap['formatDrift'] ?? null) === true) {
            $this->signalDevice($device, self::FORMAT, $event, hash('sha256', (string) ($cap['formatDriftAt'] ?? 'legacy')));
        }
        foreach (Incident::where('device_id', $device->id)->where('active_slot', 1)->get() as $row) {
            $clear = $row->reason === self::FORMAT ? ($cap['formatDrift'] ?? null) === false
                : (in_array($row->reason, ['sim_inventory_changed', 'sim_or_recipient_mismatch', 'sim_inventory_unavailable'], true)
                    && ($cap['simVerified'] ?? null) === true && app(CollectionDeviceHealthService::class)->measuredBindingsMatch($device, $cap));
            if ($clear) {
                // Account lock serializes this with parser/finance/recovery; no reverse device locking.
                DB::transaction(function () use ($row, $event) {
                    CollectionAccount::whereKey($row->account_id)->lockForUpdate()->firstOrFail();
                    $fresh = Incident::whereKey($row->id)->lockForUpdate()->firstOrFail();
                    if ($fresh->active_slot !== 1) {
                        return;
                    }
                    $fresh->fill(['last_signal_active' => false, 'last_clear_event_id' => $event->id, 'last_observed_at' => $event->ingested_at]);
                    if ($fresh->severity === 0) {
                        $fresh->fill(['active_slot' => null, 'resolved_at' => now()]);
                    }
                    $fresh->save();
                });
            }
        }
    }

    public function active(string $accountId, bool $current = false): Collection
    {
        return $this->enabled() ? CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(Incident::where('account_id', $accountId)->where('active_slot', 1)->orderByDesc('severity')->orderBy('id'), $current)->get()) : collect();
    }

    public function revisionSet(Collection $rows): array
    {
        $set = $rows->filter(fn ($r) => $r->severity > 0)->mapWithKeys(fn ($r) => [$r->id => $r->revision])->all();
        ksort($set);

        return $set;
    }

    public function accountInScope(User $actor, string $accountId): CollectionAccount
    {
        $account = app(CollectionAccessService::class)->account($actor, $accountId);
        $allowed = app(CollectionAccessService::class)->accountIds($actor);
        $devices = DB::table('collection_sim_bindings')->where('account_id', $accountId)->whereNull('valid_until')->pluck('device_id');
        abort_if(DB::table('collection_sim_bindings')->whereIn('device_id', $devices)->whereNull('valid_until')->whereNotIn('account_id', $allowed)->exists(), 404);

        return $account;
    }

    public function scopedIncident(User $actor, string $id): Incident
    {
        abort_unless($this->enabled(), 404);
        $row = Incident::findOrFail($id);
        $this->accountInScope($actor, $row->account_id);

        return $row;
    }

    public function noticeKey(Incident $row, ?string $healthState = null): string
    {
        $epoch = in_array($healthState, ['no_recent_contact', 'awaiting_check_in'], true) && $row->device_id ? CollectionDevice::find($row->device_id)?->last_seen_at?->toIso8601String() : '';
        $state = $row->manual_until ? ($row->manual_until->isFuture() ? 'manual' : 'expired') : 'open';

        return hash('sha256', implode('|', [$row->id, $row->revision, $state, $healthState ?? '', $epoch]));
    }

    public function present(Incident $row, User $actor, string $healthState): array
    {
        $key = $this->noticeKey($row, $healthState);
        $hidden = Dismissal::where('user_id', $actor->id)->where('incident_id', $row->id)->where('notice_key', $key)->exists();

        return ['id' => $row->id, 'account_id' => $row->account_id, 'revision' => $row->revision, 'reason' => $row->reason,
            'first_observed_at' => $row->first_observed_at->toIso8601String(), 'notice_key' => $key, 'dismissed' => $hidden,
            'health_state' => $healthState, 'manual_until' => $row->manual_until?->toIso8601String(),
            'allowed_actions' => app(MarketAuthorizationService::class)->isManager($actor) ? ['dismiss', 'preview_recovery'] : ['dismiss'],
            'sample_available' => $row->reason !== self::FORMAT, 'last_signal_active' => $row->last_signal_active];
    }

    public function dismiss(User $actor, string $id, int $revision, string $noticeKey, string $healthState): array
    {
        $row = $this->scopedIncident($actor, $id);

        return DB::transaction(function () use ($row, $actor, $revision, $noticeKey, $healthState) {
            CollectionAccount::whereKey($row->account_id)->lockForUpdate()->firstOrFail();
            $row = Incident::whereKey($row->id)->lockForUpdate()->firstOrFail();
            $device = $row->device_id ? CollectionDevice::find($row->device_id) : null;
            $actual = $device ? app(CollectionDeviceHealthService::class)->inspect($device)['state'] : 'account_review';
            if ($row->active_slot !== 1 || $row->revision !== $revision || $actual !== $healthState || ! hash_equals($this->noticeKey($row, $actual), $noticeKey)) {
                throw new CollectionException('receiving_notice_changed');
            }
            Dismissal::updateOrCreate(['user_id' => $actor->id, 'incident_id' => $row->id],
                ['incident_revision' => $revision, 'notice_key' => $noticeKey, 'dismissed_at' => now()]);

            return ['dismissed' => true, 'incident_revision' => $revision];
        });
    }

    /** Current claim reads use NOWAIT: never block behind a device held by ingest. */
    public function proof(CollectionAccount $account, bool $manual, bool $current = false): array
    {
        $checks = [];
        $bindings = CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(DB::table('collection_sim_bindings')->where('account_id', $account->id)->whereNull('valid_until')->where('valid_from', '<=', now())->orderBy('id'), $current)->get());
        $devices = CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(CollectionDevice::whereIn('id', $bindings->pluck('device_id'))->orderBy('id'), $current)->get());
        if ($devices->isEmpty()) {
            return [['key' => 'phone_check_in_required', 'label' => 'An enrolled receiving phone is required.', 'ok' => false]];
        }
        $failure = $this->active($account->id, $current)->filter(fn ($r) => $r->severity > 0 && (! $manual || $r->reason !== self::FORMAT))->max('last_failure_at');
        $health = app(CollectionDeviceHealthService::class);
        foreach ($devices as $device) {
            $pings = CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(CollectionEvent::where('device_id', $device->id)->where('event_kind', 'system:ping')->where('source_kind', 'live')->orderByDesc('id')->limit(3), $current)->get())->reverse()->values();
            $ok = app(CollectionSimIdentityService::class)->mode($device) === 'android_subscription_v1' && ! $device->revoked_at && $device->cutover_at && $device->inbox_cursor && $pings->count() === 3;
            $previous = null;
            foreach ($pings as $ping) {
                $cap = $ping->normalized['capture'] ?? [];
                $observed = $this->time($cap['observedAt'] ?? null);
                $format = ($cap['formatDrift'] ?? null) === true;
                $stateOk = $ping->state === 'heartbeat' || ($manual && $ping->state === 'quarantined' && $ping->quarantine_reason === self::FORMAT);
                $ok = $ok && $stateOk && $health->freshCaptureObservation($device, $ping->normalized ?? [])
                    && $ping->ingested_at->between(now()->subSeconds($health->freshnessSeconds()), now()->addSeconds(30))
                    && $observed && (! $previous || $observed->gt($previous)) && (! $failure || $observed->gt($failure))
                    && ($cap['running'] ?? null) === true && ($cap['smsPermission'] ?? null) === true
                    && ($cap['simVerified'] ?? null) === true && $health->measuredBindingsMatch($device, $cap, $current)
                    && ($cap['filterVersion'] ?? null) === data_get($device->acceptance, 'filter_version')
                    && is_string(data_get($device->acceptance, 'filter_version'))
                    && (! $format || ($manual && ! array_key_exists('formatDriftAt', $cap)))
                    && is_bool($cap['formatDrift'] ?? false);
                $previous = $observed;
            }
            $ok = $ok && $pings->last()?->ingested_at->gte(now()->subSeconds(120));
            $checks[] = ['key' => 'fresh_verified_phone', 'label' => $device->label.': three fresh, distinct check-ins match the enrolled SIM.', 'ok' => (bool) $ok];
        }

        return $checks;
    }

    private function time(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/(?:Z|[+-]\d{2}:\d{2})$/D', $value)) {
            return null;
        }
        try {
            return Carbon::parse($value)->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    public function preview(User $actor, string $id, int $revision, string $mode, bool $current = false): array
    {
        app(MarketAuthorizationService::class)->ensureManager($actor);
        $row = $this->scopedIncident($actor, $id);
        if ($current) {
            $row = CollectionReceivingCurrentRead::find(Incident::class, $id);
        }
        if ($row->revision !== $revision || $row->active_slot !== 1) {
            throw new CollectionException('receiving_incident_changed');
        }
        $account = CollectionReceivingCurrentRead::find(CollectionAccount::class, $row->account_id, $current);
        $active = $this->active($account->id, $current);
        $blocking = $active->filter(fn ($r) => $r->severity > 0);
        $manual = $mode === 'manual_24h';
        $reasonsOk = $manual ? $blocking->isNotEmpty() && $blocking->every(fn ($r) => $r->reason === self::FORMAT)
            : $blocking->isNotEmpty() && $blocking->every(fn ($r) => in_array($r->reason, self::RECOVERABLE, true));
        $projectionOk = $account->suspended_at && $blocking->contains('reason', $account->suspension_reason);
        $checks = [
            ['key' => 'automation_must_be_paused', 'label' => 'Automatic activation is paused.', 'ok' => ! (bool) data_get($account->policy, 'automation_enabled', false)],
            ['key' => 'legacy_evidence_review_required', 'label' => 'Retained finance, delivery and unreadable-message evidence has no unresolved legacy blocker.', 'ok' => $this->legacyBlockers($account, $current) === []],
            ['key' => 'specialist_review_required', 'label' => 'No finance, parser, transport or changed account blocker needs specialist review.', 'ok' => $reasonsOk && $projectionOk],
            ...$this->proof($account, $manual, $current),
        ];

        return ['incident_id' => $row->id, 'mode' => $mode, 'expected_revision' => $row->revision, 'expected_revision_set' => $this->revisionSet($active),
            'eligible' => ! collect($checks)->contains(fn ($c) => ! $c['ok']), 'checks' => $checks,
            'blocked_reasons' => collect($checks)->filter(fn ($c) => ! $c['ok'])->pluck('key')->values()->all(),
            'effects' => $manual ? ['Staff may confirm validated receipts for 24 hours.', 'Automatic activation remains paused.', 'The phone format alert stays unresolved; discarded messages cannot be recovered.']
                : ['Resolve the reviewed receiving suspension.', 'Keep automatic activation paused.', 'No receipts will be activated or retried by this action.']];
    }

    public function recover(User $actor, string $id, array $input): array
    {
        app(MarketAuthorizationService::class)->ensureManager($actor);
        $incident = $this->scopedIncident($actor, $id);
        $accountId = $incident->account_id;
        $body = ['mode' => $input['mode'], 'revision' => $input['expected_revision'], 'revisions' => $input['expected_revision_set'], 'note' => trim($input['note'])];
        ksort($body['revisions']);
        $digest = hash('sha256', json_encode($body, JSON_THROW_ON_ERROR));
        $key = 'receiving:'.hash('sha256', $actor->id.'|'.$accountId.'|'.$id.'|'.$input['idempotency_key']);

        return DB::transaction(function () use ($actor, $incident, $input, $accountId, $digest, $key) {
            $deviceIds = DB::table('collection_sim_bindings')->where('account_id', $accountId)->whereNull('valid_until')->orderBy('device_id')->pluck('device_id')->unique()->all();
            CollectionDevice::whereIn('id', $deviceIds)->orderBy('id')->lockForUpdate()->get();
            $account = CollectionAccount::whereKey($accountId)->lockForUpdate()->firstOrFail();
            $this->accountInScope($actor, $accountId);
            if ($prior = DB::table('collection_audit')->where('dedupe_key', $key)->first()) {
                $saved = json_decode($prior->context, true);
                if (! hash_equals($saved['digest'], $digest)) {
                    throw new CollectionException('receiving_request_key_reused');
                }

                return $saved['result'];
            }
            $rows = Incident::where('account_id', $accountId)->where('active_slot', 1)->orderBy('id')->lockForUpdate()->get();
            if ($this->revisionSet($rows) !== $input['expected_revision_set']) {
                // JSON object order is not significant.
                $expected = $input['expected_revision_set'];
                ksort($expected);
                if ($this->revisionSet($rows) !== $expected) {
                    throw new CollectionException('receiving_incident_changed');
                }
            }
            $preview = $this->preview($actor, $incident->id, (int) $input['expected_revision'], $input['mode'], true);
            if (! $preview['eligible']) {
                throw new CollectionException($preview['blocked_reasons'][0] ?? 'receiving_recovery_not_ready', 422);
            }
            $previous = ['suspended_at' => $account->suspended_at?->toIso8601String(), 'suspension_reason' => $account->suspension_reason];
            $until = $input['mode'] === 'manual_24h' ? now()->addHours(24) : null;
            foreach ($rows as $row) {
                $row->fill(['review_note' => trim($input['note']), 'recovered_by' => $actor->id]);
                if ($until) {
                    $row->fill(['manual_approved_at' => now(), 'manual_until' => $until, 'manual_approved_revision_set' => $this->revisionSet($rows)]);
                } else {
                    $row->fill(['active_slot' => null, 'resolved_at' => now(), 'resolved_by' => $actor->id]);
                }
                $row->save();
            }
            if (! $until) {
                $account->update(['suspended_at' => null, 'suspension_reason' => null]);
            }
            $result = ['result' => $until ? 'manual_available' : 'resumed', 'account_id' => $accountId,
                'manual_until' => $until?->toIso8601String(), 'automation_changed' => false, 'activated_receipts' => 0];
            DB::table('collection_audit')->insert(['account_id' => $accountId, 'receipt_id' => null, 'actor_id' => $actor->id,
                'action' => $until ? 'receiving_manual_continuation_approved' : 'account_suspension_cleared', 'dedupe_key' => $key,
                'context' => json_encode(['digest' => $digest, 'previous' => $previous, 'note' => trim($input['note']), 'revisions' => $preview['expected_revision_set'], 'checks' => $preview['checks'], 'result' => $result], JSON_THROW_ON_ERROR), 'created_at' => now()]);

            return $result;
        }, 3);
    }

    /** Legacy writers could overwrite stronger blockers before incidents existed. Fail closed on retained evidence. */
    public function legacyBlockers(CollectionAccount $account, bool $current = false): array
    {
        $clear = CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(DB::table('collection_audit')->where('account_id', $account->id)->where('action', 'account_suspension_cleared')->orderByDesc('id'), $current)->first());
        $since = $clear?->created_at ?? '1970-01-01 00:00:00';
        $reasons = [];
        if (CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(DB::table('collection_audit')->where('account_id', $account->id)->where('action', 'finance_reversal_recorded')->where('id', '>', $clear?->id ?? 0)->limit(1), $current)->get())->isNotEmpty()) {
            $reasons[] = 'finance_reversal_recorded';
        }
        $deviceIds = CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(DB::table('collection_sim_bindings')->where('account_id', $account->id)->whereNull('valid_until')->orderBy('id'), $current)->get())->pluck('device_id');
        if (CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(DB::table('collection_event_conflicts as c')->join('collection_events as e', 'e.id', '=', 'c.event_id')->whereIn('e.device_id', $deviceIds)->where('c.created_at', '>=', $since)->limit(1), $current)->get())->isNotEmpty()) {
            $reasons[] = 'transport_id_conflict';
        }
        $events = CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(CollectionEvent::where('account_id', $account->id)->where('state', 'quarantined')->where('ingested_at', '>=', $since)
            ->whereNotIn('quarantine_reason', ['reversal_or_hold', 'reversal_revoked'])->orderByDesc('id')->limit(201), $current)->get());
        if ($events->count() > 200) {
            $reasons[] = 'legacy_evidence_review_required';
        }
        $parser = app(CollectionParserRegistry::class)->forAccount($account);
        foreach ($events->take(200) as $event) {
            if ($event->event_kind !== 'sms:received') {
                continue;
            }
            $message = (string) ($event->normalized['message'] ?? '');
            $observation = $parser?->parse((string) ($event->normalized['sender'] ?? ''), $message);
            if (($observation['kind'] ?? '') === 'hold' || ($observation['reason'] ?? '') === 'reversal_revoked') {
                continue;
            }
            if (($parser && method_exists($parser, 'looksLikeCredit') && $parser->looksLikeCredit($message))
                || preg_match('/^\S+\s+(?:confirmed|imethibitishwa).*?(?:received|Umepokea|Receive)/is', $message)) {
                $reasons[] = 'receiving_parser_drift';
                break;
            }
        }

        return array_values(array_unique($reasons));
    }

    /** A permit is not operation authority. Callers must also hold an explicit staff/operation context. */
    public function manualPermit(CollectionAccount $account, bool $current = false): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $account = CollectionReceivingCurrentRead::find(CollectionAccount::class, $account->id, $current);
        if (! $account->suspended_at || $account->suspension_reason !== self::FORMAT || data_get($account->policy, 'automation_enabled', false) || $this->legacyBlockers($account, $current) !== []) {
            return null;
        }
        $rows = $this->active($account->id, $current)->filter(fn ($r) => $r->severity > 0);
        $set = $this->revisionSet($rows);
        if ($rows->isEmpty() || $rows->contains(fn ($r) => $r->reason !== self::FORMAT || ! $r->manual_until?->isFuture()
            || $r->manual_approved_revision_set !== $set)) {
            return null;
        }
        if (collect($this->proof($account, true, $current))->contains(fn ($c) => ! $c['ok'])) {
            return null;
        }

        return ['revisions' => $set, 'until' => $rows->min('manual_until'), 'approved_at' => $rows->max('manual_approved_at')];
    }
}
