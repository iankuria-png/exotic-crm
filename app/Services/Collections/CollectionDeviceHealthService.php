<?php

namespace App\Services\Collections;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionDevice;
use App\Models\Collections\CollectionEvent;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class CollectionDeviceHealthService
{
    public function forActor(User $actor, ?int $platformId = null): array
    {
        $accountIds = app(CollectionAccessService::class)->accountIds($actor);
        $allAllowed = $accountIds;
        if ($platformId !== null) {
            app(\App\Services\MarketAuthorizationService::class)->ensureUserCanAccessPlatform($actor, $platformId);
            $accountIds = array_values(array_intersect($accountIds, DB::table('collection_account_platforms')
                ->where('platform_id', $platformId)->pluck('account_id')->all()));
        }
        $bindings = DB::table('collection_sim_bindings')->whereNull('valid_until')->whereIn('account_id', $accountIds)->get();
        // A phone shared with an inaccessible account must not disclose its identity or health.
        $devices = CollectionDevice::whereIn('id', $bindings->pluck('device_id'))->whereNotExists(fn ($q) => $q->selectRaw('1')
            ->from('collection_sim_bindings as b')->whereColumn('b.device_id', 'collection_devices.id')
            ->whereNull('b.valid_until')->whereNotIn('b.account_id', $allAllowed))->orderBy('label')->get();
        $accounts = CollectionAccount::whereIn('id', $accountIds)->get()->keyBy('id');
        $rows = $devices->map(function ($device) use ($bindings, $accounts, $actor) {
            $linked = $bindings->where('device_id', $device->id)->pluck('account_id')->unique();
            $health = $this->inspect($device);
            $nativeState = $health['state'];
            if ($linked->contains(fn ($id) => $accounts->get($id)?->suspended_at)) {
                $health['state'] = 'account_review';
                $health['capture_ready'] = false;
            }

            $recovery = app(CollectionReceivingRecoveryService::class);
            $incidents = $linked->flatMap(fn ($id) => $recovery->active($id))->unique('id');
            $permits = $linked->mapWithKeys(fn ($id) => [$id => $recovery->manualPermit($accounts->get($id))]);
            $manual = $permits->filter()->isNotEmpty() && $linked->every(fn ($id) => ! $accounts->get($id)?->suspended_at || $permits->get($id));
            $diagnosis = $linked->map(fn ($id) => $accounts->get($id)?->suspension_reason)->concat($incidents->pluck('reason'))->filter()
                ->sortByDesc(fn ($reason) => $recovery->severity($reason))->first() ?? $nativeState;
            $details = ['connection_state' => $device->last_seen_at && $device->last_seen_at->between(now()->subSeconds($this->freshnessSeconds()), now()->addSeconds(30)) ? 'connected' : 'stale',
                'capture_state' => $nativeState, 'diagnosis' => $diagnosis, 'manual_processing_available' => $manual,
                'manual_until' => $manual ? $permits->filter()->map(fn ($p) => $p['until'])->min()?->toIso8601String() : null,
                'last_receipt_at' => CollectionEvent::where('device_id', $device->id)->where('event_kind', 'sms:received')->where('state', 'parsed')->max('ingested_at'),
                'incidents' => $incidents->map(fn ($r) => $recovery->present($r, $actor, $r->device_id ? $nativeState : 'account_review'))->values()->all(),
                'recovery_enabled' => $recovery->enabled()];

            return ['id' => $device->id, 'label' => $device->label, 'account_labels' => $linked->map(fn ($id) => $accounts->get($id)?->label)->filter()->values()->all(),
                ...$health, ...$details];
        })->all();
        foreach ($accounts as $account) {
            if ($account->provider_key === \App\Services\Collections\Kopokopo\KopokopoFeedService::PROVIDER) {
                $feed = \App\Models\Collections\CollectionProviderFeed::where('account_id', $account->id)->first();
                $health = $feed ? app(\App\Services\Collections\Kopokopo\KopokopoFeedService::class)->health($feed) : ['state' => 'not_enrolled', 'capture_ready' => false, 'source' => 'kopokopo'];
                $rows[] = ['id' => $feed?->id, 'label' => $account->label, 'account_labels' => [$account->label], ...$health];

                continue;
            }
            if (! $bindings->contains('account_id', $account->id)) {
                $rows[] = ['id' => null, 'label' => $account->label, 'account_labels' => [$account->label],
                    'state' => 'not_enrolled', 'capture_ready' => false, 'last_contact_at' => null, 'last_check_in_at' => null];
            }
        }

        return ['devices' => $rows, 'needs_attention' => count(array_filter($rows, fn ($row) => ! $row['capture_ready'])),
            'checked_at' => now()->toIso8601String(), 'stale_after_seconds' => $this->freshnessSeconds()];
    }

    public function accountReady(string $accountId): bool
    {
        if (\Illuminate\Support\Facades\Schema::hasTable('collection_provider_feeds') && ($feed = \App\Models\Collections\CollectionProviderFeed::where('account_id', $accountId)->first())) {
            return app(\App\Services\Collections\Kopokopo\KopokopoFeedService::class)->health($feed)['capture_ready'];
        }
        $devices = CollectionDevice::whereIn('id', DB::table('collection_sim_bindings')->where('account_id', $accountId)
            ->whereNull('valid_until')->where('valid_from', '<=', now())->select('device_id'))->get();

        return $devices->contains(fn ($device) => $this->inspect($device)['capture_ready']);
    }

    public function inspect(CollectionDevice $device): array
    {
        $ping = CollectionEvent::where('device_id', $device->id)->where('event_kind', 'system:ping')
            ->where('source_kind', 'live')->orderByDesc('id')->first();
        $result = ['capture_ready' => false, 'last_contact_at' => $device->last_seen_at?->toIso8601String(),
            'last_check_in_at' => $ping?->ingested_at?->toIso8601String()];
        $state = 'awaiting_check_in';
        if ($device->revoked_at) {
            $state = 'revoked';
        } elseif (! $device->last_seen_at || $device->last_seen_at->lt(now()->subSeconds($this->freshnessSeconds()))) {
            $state = $device->last_seen_at ? 'no_recent_contact' : 'awaiting_check_in';
        } elseif (! $device->cutover_at || ! $device->inbox_cursor) {
            $state = 'not_enrolled';
        } elseif ($ping && $ping->state === 'heartbeat' && $ping->ingested_at->lte(now()->addSeconds(30)) && $ping->ingested_at->gte(now()->subSeconds($this->freshnessSeconds()))
            && $ping->ingested_at->gte($device->cutover_at)) {
            $capture = data_get($ping->normalized, 'capture');
            $pinnedFilter = data_get($device->acceptance, 'filter_version');
            $state = match (true) {
                ! $this->freshCaptureObservation($device, $ping->normalized) => 'capture_unverified',
                ($capture['running'] ?? null) !== true => 'app_stopped',
                ($capture['smsPermission'] ?? null) !== true => 'sms_permission_needed',
                ! is_string($pinnedFilter) || $pinnedFilter === '' || ($capture['filterVersion'] ?? null) !== $pinnedFilter => 'filter_review',
                ($capture['simVerified'] ?? null) !== true || ! $this->measuredBindingsMatch($device, $capture) => 'sim_review',
                ($capture['formatDrift'] ?? false) !== false => 'format_review',
                default => 'ready',
            };
        } else {
            $state = 'capture_unverified';
        }

        return [...$result, 'state' => $state, 'capture_ready' => $state === 'ready'];
    }

    public function freshnessSeconds(): int
    {
        return max(60, min(900, (int) config('collection.device_stale_seconds', 300)));
    }

    public function freshCaptureObservation(CollectionDevice $device, array $payload): bool
    {
        $observed = $this->observationTime(data_get($payload, 'capture.observedAt'));

        return $observed && $device->cutover_at && $observed->gte($device->cutover_at)
            && $observed->gte(now()->subSeconds($this->freshnessSeconds())) && $observed->lte(now()->addSeconds(30));
    }

    public function measuredBindingsMatch(CollectionDevice $device, array $capture, bool $current = false): bool
    {
        $identity = app(CollectionSimIdentityService::class);
        if ($identity->mode($device) === 'iccid_v1') {
            return true;
        }
        if ($identity->mode($device) !== 'android_subscription_v1' || ! is_array($capture['simBindings'] ?? null)) {
            return false;
        }
        $bindings = CollectionReceivingCurrentRead::read(fn () => CollectionReceivingCurrentRead::query(DB::table('collection_sim_bindings')->where('device_id', $device->id)->whereNull('valid_until')->orderBy('id'), $current)->get());
        if ($bindings->isEmpty()) {
            return false;
        }
        foreach ($bindings as $binding) {
            $cards = collect($capture['simBindings'])->where('simNumber', $binding->sim_number);
            if ($cards->count() !== 1 || ! is_array($cards->first()) || ! $identity->inventoryMatches($device, $binding, $cards->first())) {
                return false;
            }
        }

        return true;
    }

    private function observationTime(mixed $value): ?Carbon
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
}
