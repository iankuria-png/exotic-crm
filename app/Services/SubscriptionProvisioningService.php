<?php

namespace App\Services;

use App\Models\BillingRoutingDecision;
use App\Models\Client;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\Platform;
use App\Models\Product;
use App\Models\ProductPrice;
use App\Models\TimelineEvent;
use App\Support\WpSubscriptionExpiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class SubscriptionProvisioningService
{
    public function __construct(
        private readonly SubscriptionLifecycleService $subscriptionLifecycleService,
        private readonly ClientLifecycleMutationLock $lifecycleLock,
    ) {}

    /**
     * Deal ids whose WordPress activation committed during this request.
     *
     * A rollback after that point leaves the advertiser live on WordPress with
     * no CRM record, and the two outcomes are indistinguishable from the
     * exception alone — every one of the 426 logged activation failures read
     * identically whether WordPress had been touched or not. Callers consult
     * this in their catch block so an orphan can be named as an orphan.
     *
     * @var array<int, true>
     */
    private array $wordPressActivations = [];

    /** Whether this request already activated the deal on WordPress. */
    public function wordPressActivationCommitted(int $dealId): bool
    {
        return isset($this->wordPressActivations[$dealId]);
    }

    public function activateDeal(Deal $deal, array $options = []): Deal
    {
        if (($options['payment'] ?? null) instanceof Payment) {
            app(\App\Services\Collections\CollectionWriterGuard::class)->assertPayment($options['payment']);
        }
        if (($options['payment_method'] ?? '') === 'free_trial' || ($options['is_free_trial'] ?? false)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['free_trial' => 'Discretionary free trials must use the market approval workflow.']);
        }
        $clientId = (int) ($deal->client_id ?: $deal->client()->value('id'));
        if ($clientId <= 0) {
            throw new InvalidArgumentException('Deal has no associated client.');
        }

        return $this->lifecycleLock->run(
            $clientId,
            fn () => $this->activateDealUnlocked($deal, $options),
        );
    }

    /** Mirror only the subscription fields actually read back; a full profile sync remains separate. */
    public function cacheVerifiedCollectionSnapshot(int $clientId, array $snapshot): void
    {
        $meta = $snapshot['meta'];
        Client::whereKey($clientId)->update([
            'profile_status' => $snapshot['post_status'],
            'escort_expire' => app(\App\Services\Collections\CollectionEntitlementPolicy::class)->expiry($snapshot),
            'premium' => ($meta['premium'] ?? '') === '1',
            'premium_expire' => (int) ($meta['premium_expire'] ?? 0),
            'featured' => ($meta['featured'] ?? '') === '1',
            'featured_expire' => (int) ($meta['featured_expire'] ?? 0),
            'needs_payment' => ($meta['needs_payment'] ?? '') === '1',
            'notactive' => ($meta['notactive'] ?? '') === '1',
            'lifecycle_state' => \App\Support\ClientLifecycleState::normalize($meta['crm_lifecycle_state'] ?? null),
        ]);
    }

    /** Finalize a read-back-verified exact effect; external dispatch stays with the existing fulfillment owner. */
    public function recordVerifiedCollectionEffect(
        \App\Models\Collections\CollectionBenefitEffect $effect,
        \App\Models\Collections\CollectionAllocation $allocation
    ): void
    {
        if ($effect->state !== 'wp_verified' || ! $effect->verified_state || $effect->allocation_id !== $allocation->id) {
            throw new \LogicException('A verified collection effect is required.');
        }
        $deal = Deal::lockForUpdate()->findOrFail($effect->deal_id);
        $payment = Payment::lockForUpdate()->findOrFail($deal->payment_id);
        $free = in_array($effect->effect_kind, ['subsidiary_free', 'target_subsidiary'], true);
        $start = Carbon::createFromTimestamp($effect->contribution['start'], 'UTC');
        $end = Carbon::createFromTimestamp($effect->contribution['end'], 'UTC');
        $deal->update(['status' => 'active', 'activated_at' => now(), 'expires_at' => $end, 'is_free_trial' => $free]);
        $payment->update(['status' => 'completed', 'start_date' => $start, 'end_date' => $end,
            'completed_at' => $payment->completed_at ?? now(), 'reconciliation_state' => $free ? 'resolved' : 'manual_review',
            'payment_data' => array_merge($payment->payment_data ?? [], ['collection_effect_id' => $effect->id])]);
        app(SubscriptionActivationAuditService::class)->record($deal, $payment, null, 'manual', 'manual_collection_automation');
        if (! $free) {
            app(CommissionService::class)->recordActivationCommission($deal);
            app(CommissionService::class)->recordRenewalCommission($deal);
            app(\App\Services\Collections\CollectionIngestService::class)->outbox('benefits', $allocation->id, 'benefits:'.$effect->id);
        }
        TimelineEvent::create(['platform_id' => $effect->platform_id, 'entity_type' => 'client', 'entity_id' => $effect->client_id,
            'event_type' => $free ? 'subsidiary_trial_linked' : 'profile_activated', 'actor_id' => null,
            'content' => ['source' => 'manual_collection', 'operation_id' => $effect->parent_operation_id, 'effect_id' => $effect->id,
                'deal_id' => $deal->id, 'payment_id' => $payment->id, 'expires_at' => $end->toIso8601String(), 'review_needed' => ! $free], 'created_at' => now()]);
        app(\App\Services\Collections\CollectionPurchaseService::class)->audit($allocation->receipt, null, 'collection_effect_verified',
            ['effect_id' => $effect->id, 'deal_id' => $deal->id, 'kind' => $effect->effect_kind], 'effect:'.$effect->id);
    }

    /** Local bookkeeping only. The receipt worker has already verified the persisted WP operation. */
    public function recordVerifiedManualSaleItem(\App\Models\Collections\CollectionSalesItem $item, bool $captureConfirmation = false): void
    {
        $p = $item->purchase;
        $result = $item->operation_result;
        $snapshot = $result['snapshot'] ?? [];
        if ($item->state !== 'wp_verified' || ($result['state'] ?? '') !== 'succeeded' || ($result['operation_id'] ?? '') !== $item->operation_key
            || (int) ($snapshot['post_id'] ?? 0) !== (int) $p['wp_post_id'] || (int) ($snapshot['wp_user_id'] ?? 0) !== (int) $p['wp_user_id']
            || (int) data_get($snapshot, 'meta.crm_deal_id') !== (int) $item->deal_id
            || app(\App\Services\Collections\CollectionEntitlementPolicy::class)->tier($snapshot) !== $p['tier']
            || app(\App\Services\Collections\CollectionEntitlementPolicy::class)->expiry($snapshot) !== $item->expected_site['target']['target_expiry']) {
            throw new \LogicException('An exact verified receipt sale operation is required.');
        }
        $deal = Deal::lockForUpdate()->findOrFail($item->deal_id);
        $payment = Payment::lockForUpdate()->findOrFail($item->payment_id);
        if ((int) $deal->client_id !== (int) $item->client_id || (int) $payment->deal_id !== (int) $deal->id || (int) $payment->client_id !== (int) $item->client_id) {
            throw new \LogicException('Receipt sale financial ownership changed.');
        }
        $start = Carbon::createFromTimestamp($item->expected_site['target']['contribution']['start'], 'UTC');
        $end = Carbon::createFromTimestamp($item->expected_site['target']['target_expiry'], 'UTC');
        $actor = $item->session->actor_id;
        $deal->update(['status' => 'active', 'activated_at' => now(), 'expires_at' => $end, 'is_free_trial' => false]);
        $payment->update(['status' => 'completed', 'start_date' => $start, 'end_date' => $end,
            'completed_at' => $payment->completed_at ?? now(), 'confirmed_by' => $actor, 'confirmed_at' => now(),
            'match_confidence' => 'manual', 'reconciliation_state' => 'resolved']);
        if ($captureConfirmation) {
            $evidence = app(\App\Services\Ewms\PaymentConfirmationEvidence::class);
            $evidence->record($payment, (int) $actor, $evidence::STAFF_COLLECTION_SALE);
        }
        $this->cacheVerifiedCollectionSnapshot($item->client_id, $snapshot);
        app(SubscriptionActivationAuditService::class)->record($deal, $payment, $actor, 'manual', 'crm_receipt_manual_sale');
        $item->update(['state' => 'confirmed', 'verified_at' => now()]);
        app(CommissionService::class)->recordActivationCommission($deal);
        app(CommissionService::class)->recordRenewalCommission($deal);
        TimelineEvent::create(['platform_id' => $p['platform_id'], 'entity_type' => 'client', 'entity_id' => $item->client_id,
            'event_type' => 'profile_activated', 'actor_id' => $actor, 'content' => ['source' => 'receipt_manual_sale',
                'sales_item_id' => $item->id, 'deal_id' => $deal->id, 'payment_id' => $payment->id, 'expires_at' => $end->toIso8601String()], 'created_at' => now()]);
        app(\App\Services\Collections\CollectionPurchaseService::class)->audit($item->session->receipt, $actor, 'receipt_sale_item_verified',
            ['item_id' => $item->id, 'deal_id' => $deal->id, 'payment_id' => $payment->id], 'sale-verified:'.$item->id);
    }

    private function activateDealUnlocked(Deal $deal, array $options = []): Deal
    {
        // Cleared per invocation so a reused service instance cannot report a
        // previous request's activation as this one's.
        unset($this->wordPressActivations[(int) $deal->id]);

        $deal->loadMissing(['client.platform', 'product', 'platform']);

        $client = $deal->client;
        if (! $client) {
            throw new InvalidArgumentException('Deal has no associated client.');
        }

        $client->refresh();
        if ($client->profile_removal_requested_at !== null && (string) $deal->origin === 'seo_boost') {
            throw new \App\Exceptions\ClientLifecycleMutationException('SEO Boost cannot republish a profile with a removal request.', 'profile_removal_requested');
        }

        $payment = $options['payment'] ?? null;
        if ($payment !== null && ! $payment instanceof Payment) {
            throw new InvalidArgumentException('Provisioning payment must be a Payment model.');
        }

        if ((string) $deal->status === 'active') {
            $this->updateLinkedPayment($payment, $deal, $client, $options);
            app(ActiveSubscriptionProfileRepairService::class)->repairClient(
                $client,
                $deal,
                false,
                'subscription_activation_already_active',
                false
            );

            return $deal->fresh(['client', 'product', 'platform']);
        }

        $durationDays = $this->resolveDurationDaysForDeal(
            $deal,
            isset($options['duration_days']) ? (int) $options['duration_days'] : null
        );
        $paymentMethod = $this->normalizePaymentMethod($options['payment_method'] ?? null);
        $isFreeTrial = (bool) ($options['is_free_trial'] ?? false);
        $approvedBy = $options['free_trial_approved_by'] ?? null;
        $actorId = isset($options['actor_id']) ? (int) $options['actor_id'] : null;
        $fieldAgentId = isset($options['activated_by_field_agent']) ? (int) $options['activated_by_field_agent'] : null;

        $platform = $client->platform ?? Platform::findOrFail((int) $client->platform_id);
        $wpPostId = (int) ($client->wp_post_id ?? 0);
        if ($wpPostId <= 0) {
            throw new InvalidArgumentException('Client is not linked to a WordPress profile.');
        }

        $wpSync = WpSyncService::forPlatform((int) $client->platform_id);

        // An operator is waiting and the advertiser has paid. The health gate is
        // built for background work; here it can only turn a market that has
        // quietly recovered into a refused sale, so the caller may opt out and
        // let WordPress answer for itself.
        if (($options['bypass_market_health'] ?? false) === true) {
            $wpSync->bypassHealthGate();
        }

        $wpActivation = $payment && data_get($payment->payment_data, 'pricing_mode') === 'flexible'
            ? app(\App\Services\FlexibleAmounts\FlexibleFulfilmentService::class)->apply($payment, $deal, $client, $durationDays)
            : $wpSync->activateClient($wpPostId, (string) $deal->plan_type, $durationDays, (int) $deal->id);

        $this->wordPressActivations[(int) $deal->id] = true;

        // A fresh successful subscription is an explicit return to the site.
        // Routine sync and the already-active shortcut never lift removal holds.
        Client::query()->whereKey($client->id)->update([
            'profile_removal_requested_at' => null,
            'profile_reverted_at' => null,
        ]);


        // ---- The advertiser is now live on WordPress. ------------------------
        // There is no compensating call below this line, and three of this
        // method's callers — DealController::activate, FieldSalesController and
        // SubsidiaryTrialService — run the whole thing inside a DB transaction.
        // So anything that throws from here rolls the CRM's record back while
        // WordPress keeps the activation: a paid, published profile the CRM
        // believes nothing about.
        //
        // Everything below is therefore either essential local bookkeeping or
        // explicitly guarded. Nothing that merely refreshes a cache is allowed
        // to undo a completed activation.

        $activatedAt = isset($options['activated_at'])
            ? Carbon::parse($options['activated_at'])
            : now();

        // WordPress owns the expiry: it rounds to market-local end-of-day and
        // stacks onto any time the advertiser had left. Record what it reports
        // rather than recomputing, so the deal, the payment and the WP profile
        // cannot drift apart. Falls back to the local sum when a market still
        // runs a plugin build that does not report it.
        $expiresAt = WpSubscriptionExpiry::resolve(
            $wpActivation,
            $activatedAt->copy()->addDays($durationDays),
            ['deal_id' => (int) $deal->id, 'wp_post_id' => $wpPostId, 'source' => 'activate']
        );
        $expirySource = WpSubscriptionExpiry::reportedBy($wpActivation) ? 'wordpress' : 'crm_fallback';
        $paymentReference = $options['payment_reference']
            ?? $payment?->transaction_reference
            ?? $payment?->reference_number;
        $lifecycleAttributes = $this->resolveLifecycleAttributes($deal, $payment, $options);

        $deal->forceFill([
            'status' => 'active',
            'activated_at' => $activatedAt,
            'expires_at' => $expiresAt,
            'payment_id' => $payment?->id ?? $deal->payment_id,
            'payment_reference' => $paymentReference,
            'duration_days' => $durationDays,
            'is_free_trial' => $isFreeTrial,
            'free_trial_approved_by' => $isFreeTrial ? $approvedBy : null,
            'activated_by_field_agent' => $fieldAgentId ?: $deal->activated_by_field_agent,
        ] + $lifecycleAttributes)->save();

        if (! $isFreeTrial) {
            $commissionService = app(CommissionService::class);
            $commissionService->recordActivationCommission($deal);
            $commissionService->recordRenewalCommission($deal);
        }

        $this->updateLinkedPayment($payment, $deal, $client, array_merge($options, [
            'activated_at' => $activatedAt,
            'expires_at' => $expiresAt,
        ]));

        app(SubscriptionActivationAuditService::class)->record(
            $deal, $payment, $actorId, $paymentMethod,
            (string) ($options['activation_source'] ?? data_get($options, 'timeline_context.source') ?? 'subscription_provisioning'),
            $options['activation_reason'] ?? null,
        );

        $syncedClient = null;

        if (($options['sync_client'] ?? true) !== false) {
            // The only remote call left after the activation, and the one that
            // used to orphan it. syncOne is a WordPress read that refreshes the
            // CRM's cached copy of the profile; on a market that is down it
            // throws, and before this guard that exception propagated out of a
            // successful activation and rolled it back.
            //
            // Losing it costs nothing durable. The method returns
            // $deal->fresh(['client', ...]) further down, which re-reads the
            // client from the database regardless, and the next scheduled sync
            // picks the profile up. A slightly stale client row is not a reason
            // to un-activate a paying advertiser.
            try {
                $syncService = new ClientSyncService($platform);
                $syncedClient = $syncService->syncOne($wpPostId);
                $deal->setRelation('client', $syncedClient);
            } catch (\Throwable $exception) {
                Log::warning('Post-activation client sync failed; activation stands.', [
                    'deal_id' => (int) $deal->id,
                    'client_id' => (int) $client->id,
                    'wp_post_id' => $wpPostId,
                    'platform_id' => (int) $client->platform_id,
                    'error' => $exception->getMessage(),
                ]);
            }
        }

        $repairClient = $syncedClient ?? $client->fresh() ?? $client;
        app(ActiveSubscriptionProfileRepairService::class)->repairClient(
            $repairClient,
            $deal->fresh(),
            false,
            'subscription_activation',
            false
        );

        // The profile is live again, so put back the bio exactly as the advertiser
        // wrote it if a previous expiry had redacted contact details from it.
        // No-op unless an original was stored. Non-fatal: never block activation.
        app(ProfileBioScrubService::class)->restoreQuietly($repairClient, $actorId);

        $timelineContext = is_array($options['timeline_context'] ?? null)
            ? $options['timeline_context']
            : [];

        if (($options['emit_payment_received_timeline'] ?? false) && $payment) {
            TimelineEvent::create([
                'platform_id' => (int) $client->platform_id,
                'entity_type' => 'client',
                'entity_id' => (int) $client->id,
                'event_type' => 'payment_received',
                'actor_id' => $actorId,
                'content' => array_merge([
                    'payment_id' => (int) $payment->id,
                    'deal_id' => (int) $deal->id,
                    'amount' => (float) $payment->amount,
                    'currency' => $payment->currency ?: ($platform->currency_code ?: 'KES'),
                    'transaction_reference' => $payment->transaction_reference,
                ], $timelineContext),
                'created_at' => now(),
            ]);
        }

        if (($options['emit_profile_activated_timeline'] ?? true) === true) {
            TimelineEvent::create([
                'platform_id' => (int) $client->platform_id,
                'entity_type' => 'client',
                'entity_id' => (int) $client->id,
                'event_type' => 'profile_activated',
                'actor_id' => $actorId,
                'content' => array_merge([
                    'deal_id' => (int) $deal->id,
                    'plan_type' => (string) $deal->plan_type,
                    'duration_days' => $durationDays,
                    'expires_at' => $expiresAt->toDateTimeString(),
                    'expiry_source' => $expirySource,
                    'payment_method' => $paymentMethod,
                ], $timelineContext),
                'created_at' => now(),
            ]);
        }

        // Complimentary selling pass according to the market policy. Queued after
        // commit and isolated: a grant problem can never undo this activation.
        try {
            \App\Jobs\GrantNewSubscriptionPass::dispatch((int) $deal->id)->afterCommit();
        } catch (\Throwable $exception) {
            Log::warning('Free selling pass could not be queued; activation stands.', ['deal_id' => (int) $deal->id, 'error' => $exception->getMessage()]);
        }

        if (($options['emit_deal_activated_timeline'] ?? true) === true) {
            TimelineEvent::create([
                'platform_id' => (int) $client->platform_id,
                'entity_type' => 'deal',
                'entity_id' => (int) $deal->id,
                'event_type' => 'deal_activated',
                'actor_id' => $actorId,
                'content' => array_merge([
                    'payment_id' => $payment?->id,
                    'duration_days' => $durationDays,
                    'activated_at' => $activatedAt->toDateTimeString(),
                    'expires_at' => $expiresAt->toDateTimeString(),
                    'expiry_source' => $expirySource,
                    'payment_method' => $paymentMethod,
                ], $timelineContext),
                'created_at' => now(),
            ]);
        }

        return $deal->fresh(['client', 'product', 'platform']);
    }

    public function provisionCompletedPayment(Payment $payment, array $options = []): Deal
    {
        if ($payment->source === 'self_service_pay_link') throw new InvalidArgumentException('Pay-link subscriptions use their saved relative-day operation.');
        $payment->loadMissing(['client.platform', 'platform', 'product']);

        if ((string) $payment->status !== 'completed') {
            throw new InvalidArgumentException('Payment must be completed to create a subscription.');
        }

        if ($payment->purpose !== null && (string) $payment->purpose !== Payment::PURPOSE_SUBSCRIPTION) {
            throw new InvalidArgumentException('Only subscription payments can provision subscriptions.');
        }

        if ($this->isSandboxPayment($payment)) {
            throw new InvalidArgumentException('Sandbox payments cannot provision live subscriptions.');
        }

        $client = $options['client'] ?? $payment->client;
        if ($client !== null && ! $client instanceof Client) {
            throw new InvalidArgumentException('Provisioning client must be a Client model.');
        }

        if (! $client && $payment->client_id) {
            $client = Client::find((int) $payment->client_id);
        }

        if (! $client) {
            throw new InvalidArgumentException('Payment must be matched to a client first.');
        }

        $existingDeal = null;
        if ($payment->deal_id) {
            $existingDeal = Deal::find((int) $payment->deal_id);
        }

        if (! $existingDeal) {
            $existingDeal = Deal::query()
                ->where('payment_id', (int) $payment->id)
                ->latest('id')
                ->first();
        }

        if (! $existingDeal) {
            $product = $this->resolveProductForPayment($payment);
            $duration = $this->resolveDurationForPayment($payment, $product);
            $planType = $this->resolvePlanTypeFromProduct($product);

            $dealData = [
                'platform_id' => (int) $payment->platform_id,
                'client_id' => (int) $client->id,
                'payment_id' => (int) $payment->id,
                'product_id' => $product?->id,
                'product_price_id' => data_get($payment->payment_data, 'product_price_id'),
                'plan_type' => $planType,
                'amount' => (float) $payment->amount,
                'currency' => $product?->currency ?: ($payment->currency ?: ($payment->platform?->currency_code ?: 'KES')),
                'duration' => $duration,
                'duration_days' => data_get($payment->payment_data, 'duration_days'),
                'status' => 'pending',
                'assigned_to' => $options['assigned_to'] ?? $client->assigned_to,
                'payment_reference' => $payment->transaction_reference ?? $payment->reference_number,
            ] + $this->resolveLifecycleAttributes(null, $payment, $options);

            $incentive = data_get($payment->payment_data, 'self_service_incentive');
            if ($incentive && ! empty($incentive['original_amount']) && ! empty($incentive['percent'])) {
                $dealData['original_amount'] = (float) $incentive['original_amount'];
                $dealData['discount_percentage'] = (float) $incentive['percent'];
                $dealData['discount_source'] = 'self_service_incentive';
            }

            $existingDeal = Deal::create($dealData);
        }

        return $this->activateDeal($existingDeal, array_merge($options, [
            'payment' => $payment,
            'payment_method' => $options['payment_method'] ?? $this->normalizePaymentMethod(data_get($payment->raw_payload, 'method')),
            'duration_days' => $options['duration_days'] ?? $this->resolveDurationDaysForPayment($payment, $existingDeal),
            'payment_reference' => $options['payment_reference']
                ?? $payment->transaction_reference
                ?? $payment->reference_number,
            'emit_payment_received_timeline' => $options['emit_payment_received_timeline'] ?? true,
            'emit_profile_activated_timeline' => $options['emit_profile_activated_timeline'] ?? false,
            'emit_deal_activated_timeline' => $options['emit_deal_activated_timeline'] ?? true,
        ]));
    }

    private function updateLinkedPayment(?Payment $payment, Deal $deal, Client $client, array $options): void
    {
        if (! $payment) {
            return;
        }

        $payment->forceFill(array_filter([
            'status' => $options['payment_status'] ?? null,
            'client_id' => (int) $client->id,
            'deal_id' => (int) $deal->id,
            'start_date' => $options['activated_at'] ?? $deal->activated_at,
            'end_date' => $options['expires_at'] ?? $deal->expires_at,
            'completed_at' => $payment->completed_at ?? ($options['activated_at'] ?? now()),
            'match_confidence' => $options['match_confidence'] ?? $payment->match_confidence,
            'confirmed_by' => $options['confirmed_by'] ?? $payment->confirmed_by,
            'confirmed_at' => $options['confirmed_at'] ?? $payment->confirmed_at,
            'reconciliation_confidence' => $options['reconciliation_confidence'] ?? $payment->reconciliation_confidence,
            'reconciliation_state' => $options['reconciliation_state'] ?? $payment->reconciliation_state,
        ] + $this->resolveLifecycleAttributes($deal, $payment, $options), static fn ($value) => $value !== null))->save();
    }

    /**
     * @return array<string, string|null>
     */
    private function resolveLifecycleAttributes(?Deal $deal, ?Payment $payment, array $options): array
    {
        if (! empty($options['subscription_lifecycle'])) {
            return [
                'subscription_lifecycle' => $options['subscription_lifecycle'],
                'subscription_lifecycle_source' => $options['subscription_lifecycle_source'] ?? SubscriptionLifecycleService::SOURCE_PREDICTED,
                'subscription_lifecycle_reason' => $options['subscription_lifecycle_reason'] ?? null,
            ];
        }

        if ($deal && ! empty($deal->subscription_lifecycle)) {
            return [
                'subscription_lifecycle' => $deal->subscription_lifecycle,
                'subscription_lifecycle_source' => $deal->subscription_lifecycle_source,
                'subscription_lifecycle_reason' => $deal->subscription_lifecycle_reason,
            ];
        }

        if ($payment && ! empty($payment->subscription_lifecycle)) {
            return [
                'subscription_lifecycle' => $payment->subscription_lifecycle,
                'subscription_lifecycle_source' => $payment->subscription_lifecycle_source,
                'subscription_lifecycle_reason' => $payment->subscription_lifecycle_reason,
            ];
        }

        if ($payment) {
            $resolved = $this->subscriptionLifecycleService->resolveForPayment($payment);

            return $this->subscriptionLifecycleService->toPersistenceAttributes($resolved);
        }

        if ($deal) {
            $resolved = $this->subscriptionLifecycleService->resolveForDeal($deal);

            return $this->subscriptionLifecycleService->toPersistenceAttributes($resolved);
        }

        return [];
    }

    private function resolveDurationDaysForDeal(Deal $deal, ?int $explicitDurationDays = null): int
    {
        if ($explicitDurationDays !== null && $explicitDurationDays > 0) {
            return $explicitDurationDays;
        }

        if ((int) ($deal->duration_days ?? 0) > 0) {
            return (int) $deal->duration_days;
        }

        if ((int) ($deal->product_price_id ?? 0) > 0) {
            $catalogDays = ProductPrice::query()
                ->whereKey((int) $deal->product_price_id)
                ->where('product_id', (int) $deal->product_id)
                ->where('is_active', true)
                ->value('duration_days');

            if ($catalogDays && (int) $catalogDays > 0) {
                return (int) $catalogDays;
            }
        }

        $legacyToDurationKey = [
            'weekly' => '1_week',
            'biweekly' => '2_weeks',
            'monthly' => '1_month',
        ];

        $duration = (string) $deal->duration;
        $durationKey = $legacyToDurationKey[$duration] ?? null;

        if ($durationKey && $deal->product_id) {
            $catalogDays = ProductPrice::query()
                ->where('product_id', (int) $deal->product_id)
                ->where('duration_key', $durationKey)
                ->where('currency', strtoupper((string) ($deal->currency ?: '')))
                ->where('is_active', true)
                ->value('duration_days');

            if ($catalogDays && (int) $catalogDays > 0) {
                return (int) $catalogDays;
            }
        }

        return match ($duration) {
            'weekly' => 7,
            'biweekly' => 14,
            'monthly' => 30,
            default => 30,
        };
    }

    private function resolveDurationDaysForPayment(Payment $payment, Deal $deal): int
    {
        $paymentDurationDays = (int) data_get($payment->payment_data, 'duration_days', 0);
        if ($paymentDurationDays > 0) {
            return $paymentDurationDays;
        }

        if ($deal->duration) {
            return $this->resolveDurationDaysForDeal($deal);
        }

        return match ((string) $payment->duration) {
            'weekly' => 7,
            'biweekly' => 14,
            'monthly' => 30,
            default => 30,
        };
    }

    private function resolveDurationForPayment(Payment $payment, ?Product $product): string
    {
        $duration = (string) $payment->duration;
        if (in_array($duration, ['weekly', 'biweekly', 'monthly'], true)) {
            return $duration;
        }

        if ($product) {
            $amount = (float) $payment->amount;
            if ($product->weekly_price && abs((float) $product->weekly_price - $amount) < 0.01) {
                return 'weekly';
            }
            if ($product->biweekly_price && abs((float) $product->biweekly_price - $amount) < 0.01) {
                return 'biweekly';
            }
            if ($product->monthly_price && abs((float) $product->monthly_price - $amount) < 0.01) {
                return 'monthly';
            }
        }

        return 'monthly';
    }

    private function resolveProductForPayment(Payment $payment): ?Product
    {
        $product = $payment->product_id ? Product::find((int) $payment->product_id) : null;
        if ($product && (
            (int) $product->platform_id === 0
            || (int) $payment->platform_id === 0
            || (int) $product->platform_id === (int) $payment->platform_id
        )) {
            return $product;
        }

        return Product::query()
            ->where('is_active', true)
            ->when(
                ! empty($payment->platform_id),
                fn (Builder $builder) => $builder->where(function (Builder $platformScoped) use ($payment) {
                    $platformScoped->where('platform_id', (int) $payment->platform_id)
                        ->orWhereNull('platform_id');
                })
            )
            ->when(
                ! empty($payment->currency),
                fn (Builder $builder) => $builder->whereRaw('UPPER(currency) = ?', [strtoupper((string) $payment->currency)])
            )
            ->where(function (Builder $builder) use ($payment): void {
                $builder
                    ->where('monthly_price', (float) $payment->amount)
                    ->orWhere('biweekly_price', (float) $payment->amount)
                    ->orWhere('weekly_price', (float) $payment->amount);
            })
            ->first();
    }

    private function resolvePlanTypeFromProduct(?Product $product): string
    {
        if (! $product) {
            return 'basic';
        }

        $tier = strtolower(trim((string) ($product->tier ?? '')));
        if (in_array($tier, ['basic', 'premium', 'vip', 'vvip'], true)) {
            return $tier;
        }

        $name = strtolower((string) $product->name);
        if (str_contains($name, 'vvip')) {
            return 'vvip';
        }
        if (str_contains($name, 'vip')) {
            return 'vip';
        }
        if (str_contains($name, 'premium')) {
            return 'premium';
        }

        return 'basic';
    }

    private function normalizePaymentMethod(?string $method): string
    {
        $normalized = strtolower(trim((string) $method));

        return match ($normalized) {
            'manual', 'stk', 'link', 'free_trial', 'wallet' => $normalized,
            '', 'provider', 'callback', 'system' => 'provider',
            default => $normalized !== '' ? $normalized : 'provider',
        };
    }

    private function isSandboxPayment(Payment $payment): bool
    {
        return (bool) data_get($payment->payment_data, 'test_mode', false)
            || (
                strtolower(trim((string) $payment->source)) === 'gateway'
                && $this->resolveExecutionEnvironment($payment) === 'sandbox'
            );
    }

    private function resolveExecutionEnvironment(Payment $payment): string
    {
        $decision = $payment->relationLoaded('routingDecisions')
            ? $payment->routingDecisions
                ->sortByDesc(function (BillingRoutingDecision $decision) {
                    return optional($decision->created_at)->getTimestamp() ?? 0;
                })
                ->first()
            : $payment->routingDecisions()
                ->where('immutable_until_terminal_state', true)
                ->latest('id')
                ->first();

        if ($decision instanceof BillingRoutingDecision) {
            return strtolower(trim((string) ($decision->environment ?: 'production')));
        }

        return strtolower(trim((string) ($payment->provider_environment ?: 'production')));
    }
}
