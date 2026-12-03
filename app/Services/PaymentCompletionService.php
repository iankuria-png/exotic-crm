<?php

namespace App\Services;

use App\Billing\Settlement\SettlementTolerancePolicy;
use App\Billing\Support\BillingProviderTransactionRecorder;
use App\Billing\Support\CanonicalPaymentStateReducer;
use App\Models\Client;
use App\Models\BillingRoutingDecision;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

class PaymentCompletionService
{
    public function __construct(
        private readonly SubscriptionProvisioningService $subscriptionProvisioningService,
        private readonly WalletService $walletService,
        private readonly WalletCheckoutService $walletCheckoutService,
        private readonly WalletSyncService $walletSyncService,
        private readonly WalletSettingsService $walletSettingsService,
        private readonly ContactUnlockFulfillmentService $contactUnlockFulfillmentService,
        private readonly CanonicalPaymentStateReducer $canonicalPaymentStateReducer,
        private readonly SettlementTolerancePolicy $settlementTolerancePolicy,
        private readonly BillingProviderTransactionRecorder $billingProviderTransactionRecorder
    ) {
    }

    public function complete(Payment $payment, array $providerPayload = [], array $options = []): array
    {
        if ($payment->source === 'self_service_pay_link') {
            $charge = \App\Models\PayLinkCharge::where('payment_id', $payment->id)->firstOrFail();
            // Callback payload is a signal; authoritative GET verification owns settlement.
            app(\App\Services\PayLink\ReconciliationService::class)->reconcile($charge->id);
            return ['payment' => $payment->fresh(), 'client' => $payment->client, 'deal' => $payment->deal,
                'provisioned' => $charge->fresh()->activation_state === 'applied'];
        }
        return match ((string) $payment->purpose) {
            Payment::PURPOSE_TOUR_PASS => app(\App\Services\Tours\FulfillmentService::class)->complete($payment, $providerPayload, $options),
            Payment::PURPOSE_SEND_LOVE => app(\App\Services\SendLove\FulfillmentService::class)->complete($payment, $providerPayload, $options),
            Payment::PURPOSE_PREMIUM_CONTENT_SALE => app(\App\Services\Monetization\FulfillmentService::class)->complete($payment, $providerPayload, $options),
            Payment::PURPOSE_WALLET_TOPUP => $this->completeTopupPayment($payment, $providerPayload, $options),
            Payment::PURPOSE_SUBSCRIPTION => $this->completeSubscriptionPayment($payment, $providerPayload, $options),
            Payment::PURPOSE_VISITOR_CONTACT_UNLOCK => $payment->provider_key === 'clickpesa'
                ? DB::transaction(function () use ($payment, $providerPayload, $options): array {
                    $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
                    if ($locked->status === 'completed' || $locked->completed_at) {
                        return ['payment' => $locked, 'replayed' => true];
                    }

                    return $this->completeContactUnlockPayment($locked, $providerPayload, $options);
                }, 3)
                : $this->completeContactUnlockPayment($payment, $providerPayload, $options),
            default => $payment->purpose === null
                ? $this->completeSubscriptionPayment($payment, $providerPayload, $options)
                : $this->completeGenericPayment($payment, $providerPayload, $options),
        };
    }

    public function completeTopupPayment(Payment $payment, array $providerPayload = [], array $options = []): array
    {
        $payment->loadMissing(['client.platform', 'platform']);
        if ($payment->purpose !== 'wallet_topup') {
            throw new InvalidArgumentException('Only wallet top-up payments can credit a wallet balance.');
        }

        if ($this->isSandboxPayment($payment)) {
            $alreadyCompleted = (string) $payment->status === 'completed'
                && (bool) data_get($payment->payment_data, 'test_mode', false);

            $payment = $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
                'payment_data' => $this->sandboxMetadata($payment, 'completed'),
            ]));

            app(\App\Services\Rebates\RebateGrantService::class)->afterSettlement($payment);

            return [
                'payment' => $payment,
                'credited' => false,
                'replayed' => $alreadyCompleted,
                'wallet' => $payment->client
                    ? $this->walletService->summary($payment->client, $this->walletRecentTransactionsLimit($payment))
                    : null,
            ];
        }

        if ($payment->wallet_transaction_id) {
            app(\App\Services\Rebates\RebateGrantService::class)->afterSettlement($payment);
            if ($payment->client) {
                $this->walletSyncService->syncClientBalance($payment->client);
            }

            return [
                'payment' => $payment->fresh(['platform', 'client']),
                'credited' => false,
                'replayed' => true,
                'wallet' => $payment->client
                    ? $this->walletService->summary($payment->client, $this->walletRecentTransactionsLimit($payment))
                    : null,
            ];
        }

        $settlementAssessment = $this->settlementTolerancePolicy->evaluate($payment, $providerPayload, $options);
        $this->billingProviderTransactionRecorder->recordSettlement($payment, $settlementAssessment, $providerPayload);

        if ($this->shouldHoldForSettlementReview($settlementAssessment)) {
            $payment = $this->markPaymentForSettlementReview($payment, $providerPayload, array_merge($options, [
                'payment_intent_status' => $this->settlementIntentStatus($settlementAssessment),
                'wallet_funding_status' => 'underpaid',
                'transition' => 'wallet_funding_settlement_review',
                'payment_data' => array_merge(
                    is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                    [
                    'settlement_assessment' => $settlementAssessment,
                    ]
                ),
            ]));

            return [
                'payment' => $payment,
                'credited' => false,
                'replayed' => false,
                'wallet' => $payment->client
                    ? $this->walletService->summary($payment->client, $this->walletRecentTransactionsLimit($payment))
                    : null,
            ];
        }

        $transactionReference = $this->resolveTransactionReference($payment, $providerPayload, $options);
        $resolvedProvider = $this->resolveProviderType($payment);
        $resolvedEnvironment = $this->resolveExecutionEnvironment($payment);

        $credit = $this->walletService->credit($payment->client, (string) $payment->currency, (float) $payment->amount, [
            'payment' => $payment,
            'reference_type' => 'wallet_topup',
            'reference_id' => (int) $payment->id,
            'idempotency_key' => 'wallet-topup-credit:' . (int) $payment->id,
            'description' => sprintf('Wallet top-up via %s', strtoupper($resolvedProvider)),
            'metadata' => [
                'provider' => $resolvedProvider,
                'provider_environment' => $resolvedEnvironment,
                'transaction_reference' => $transactionReference,
            ],
        ]);

        $payment = $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
            'transaction_reference' => $transactionReference,
            'wallet_funding_status' => 'credited',
            'transition' => 'wallet_credit_succeeded',
            'payment_data' => array_merge(
                is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                [
                    'settlement_assessment' => $settlementAssessment,
                    'settlement_review_required' => (bool) ($settlementAssessment['review_required'] ?? false),
                ]
            ),
        ]));

        app(\App\Services\Rebates\RebateGrantService::class)->afterSettlement($payment);

        $payment->refresh();
        $paymentData = is_array($payment->payment_data) ? $payment->payment_data : [];
        $autoSubscribe = is_array($paymentData['auto_subscribe'] ?? null) ? $paymentData['auto_subscribe'] : null;
        $autoSubscribeResult = null;

        if ($autoSubscribe && !empty($autoSubscribe['enabled'])) {
            try {
                $productId = (int) ($autoSubscribe['product_id'] ?? 0);
                $duration = (string) ($autoSubscribe['duration'] ?? '');
                $product = Product::query()
                    ->where('platform_id', (int) $payment->platform_id)
                    ->findOrFail($productId);

                $checkout = $this->walletCheckoutService->payForSubscriptionFromWallet(
                    $payment->client,
                    $product,
                    $duration,
                    'wallet-auto-subscribe:' . (int) $payment->id,
                    [
                        'environment' => $resolvedEnvironment,
                        'origin' => 'wallet_auto_subscribe',
                        'topup_payment_id' => (int) $payment->id,
                        'currency' => (string) ($autoSubscribe['currency'] ?? $payment->currency),
                    ]
                );

                $autoSubscribeResult = [
                    'status' => 'completed',
                    'subscription_payment_id' => (int) ($checkout['payment']->id ?? 0),
                    'deal_id' => (int) ($checkout['deal']?->id ?? 0),
                ];
            } catch (\Throwable $exception) {
                $autoSubscribeResult = [
                    'status' => 'failed',
                    'message' => mb_substr($exception->getMessage(), 0, 190),
                ];
            }
        }

        if ($autoSubscribeResult !== null) {
        $payment->forceFill([
            'payment_data' => array_merge($paymentData, [
                'auto_subscribe' => array_merge($autoSubscribe, [
                    'result' => $autoSubscribeResult,
                ]),
            ]),
        ])->save();
        }

        return [
            'payment' => $payment->fresh(['platform', 'client']),
            'credited' => true,
            'replayed' => false,
            'wallet' => $this->walletService->summary($credit['client'], $this->walletRecentTransactionsLimit($payment)),
            'auto_subscribe' => $autoSubscribeResult,
        ];
    }

    public function completeSubscriptionPayment(Payment $payment, array $providerPayload = [], array $options = []): array
    {
        if (data_get($payment->payment_data, 'pricing_mode') === 'flexible' && $payment->source !== 'self_service_pay_link' && empty($options['flexible_owned'])) {
            return app(\App\Services\FlexibleAmounts\FlexibleAttemptGuard::class)->owned($payment, function () use ($payment, $providerPayload, $options) {
                try {
                    $result = $this->completeSubscriptionPayment($payment, $providerPayload, $options + ['flexible_owned' => true]);
                } catch (\App\Exceptions\FlexibleFulfilmentException $e) {
                    $held = $this->markPaymentCompleted($payment->fresh(), $providerPayload, array_merge($options, [
                        'provisioning_status' => 'needs_review', 'reconciliation_state' => 'manual_review',
                        'transition' => 'flexible_activation_needs_review',
                    ]));
                    \App\Models\FlexibleCheckoutAttempt::where('payment_id', $payment->id)->update(['state' => 'needs_review']);
                    return ['payment' => $held, 'client' => $held->client, 'deal' => null, 'provisioned' => false];
                }
                if (($result['provisioned'] ?? false) || data_get($result, 'payment.payment_data.sandbox_suppressed') || data_get($result, 'payment.payment_data.provisioning_status') === 'suppressed_sandbox') {
                    app(\App\Services\FlexibleAmounts\FlexibleAttemptGuard::class)->finish($payment);
                    app(\App\Services\FlexibleAmounts\FlexibleReceiptService::class)->record($payment->fresh());
                }
                return $result;
            });
        }
        if ($payment->source === 'self_service_pay_link') return $this->complete($payment, $providerPayload, $options);
        app(\App\Services\Collections\CollectionWriterGuard::class)->assertPayment($payment);
        return DB::transaction(function () use ($payment, $providerPayload, $options) {
            $client = $options['client'] ?? $this->resolveClientForPayment($payment);
            $deal = null;
            $settlementAssessment = $this->settlementTolerancePolicy->evaluate($payment, $providerPayload, $options);
            $this->billingProviderTransactionRecorder->recordSettlement($payment, $settlementAssessment, $providerPayload);
            if (!empty($options['recovery_verification_method'])) {
                $decision = $payment->latestPinnedRoutingDecision();
                $transaction = data_get($providerPayload, 'data.reference') ?? data_get($providerPayload, 'data.id')
                    ?? data_get($providerPayload, 'data.attributes.resource.id') ?? data_get($providerPayload, 'reference')
                    ?? data_get($providerPayload, 'depositId') ?? data_get($providerPayload, 'id');
                $receiptAccepted = app(PaymentRecoveryEvidencePolicy::class)->observe($payment, $settlementAssessment, [
                    'account' => $decision?->provider_profile_id ? 'profile:'.$decision->provider_profile_id : 'legacy-market:'.$payment->platform_id.':provider:'.$payment->provider_key,
                    'environment' => $decision?->environment ?? $payment->provider_environment,
                    'transaction_id' => is_scalar($transaction) ? (string)$transaction : null,
                    'verification_method' => $options['recovery_verification_method'],
                    'payload_sha256' => hash('sha256', json_encode($providerPayload)),
                ]);
                if (!$receiptAccepted) {
                    $settlementAssessment['completion_policy'] = 'hold_for_review';
                    $settlementAssessment['review_required'] = true;
                    $settlementAssessment['disposition'] = 'receipt_evidence_conflict';
                }
            }

            if ($this->isSandboxPayment($payment)) {
                $payment = $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
                    'payment_data' => $this->sandboxMetadata($payment, 'completed'),
                    'provisioning_status' => 'suppressed_sandbox',
                    'sandbox_suppressed' => true,
                    'transition' => 'subscription_sandbox_succeeded',
                ]));

                app(\App\Services\Rebates\RebateGrantService::class)->afterSettlement($payment);

                return [
                    'payment' => $payment->fresh(['platform', 'client', 'deal', 'product']),
                    'client' => $client,
                    'deal' => null,
                    'provisioned' => false,
                ];
            }

            if ($this->shouldHoldForSettlementReview($settlementAssessment)) {
                $payment = $this->markPaymentForSettlementReview($payment, $providerPayload, array_merge($options, [
                    'payment_intent_status' => $this->settlementIntentStatus($settlementAssessment),
                    'provisioning_status' => $this->settlementProvisioningStatus($settlementAssessment),
                    'transition' => 'subscription_settlement_review',
                    'payment_data' => array_merge(
                        is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                        [
                        'settlement_assessment' => $settlementAssessment,
                        ]
                    ),
                ]));

                return [
                    'payment' => $payment->fresh(['platform', 'client', 'deal', 'product']),
                    'client' => $client,
                    'deal' => null,
                    'provisioned' => false,
                ];
            }

            $payment = $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
                'provisioning_status' => 'pending',
                'transition' => 'subscription_provider_succeeded',
                'payment_data' => array_merge(
                    is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                    [
                        'settlement_assessment' => $settlementAssessment,
                        'settlement_review_required' => (bool) ($settlementAssessment['review_required'] ?? false),
                    ]
                ),
            ]));

            if ($client) {
                $deal = $this->subscriptionProvisioningService->provisionCompletedPayment($payment, [
                    'client' => $client,
                    'actor_id' => $options['actor_id'] ?? null,
                    'activation_source' => $options['activation_source'] ?? 'payment_completion',
                    'confirmed_at' => $options['confirmed_at'] ?? ($payment->confirmed_at ?? now()),
                    'match_confidence' => $options['match_confidence'] ?? ($payment->match_confidence ?: 'auto_high'),
                    'reconciliation_confidence' => $options['reconciliation_confidence'] ?? 'high',
                    'reconciliation_state' => $options['reconciliation_state'] ?? 'resolved',
                    'payment_method' => $options['payment_method'] ?? $this->resolvePaymentMethod(
                        $payment,
                        is_array($options['metadata'] ?? null) ? $options['metadata'] : null,
                        is_array($options['raw_context'] ?? null) ? $options['raw_context'] : []
                    ),
                    'duration_days' => data_get($payment->payment_data, 'pricing_mode') === 'flexible'
                        ? (int) data_get($payment->payment_data, 'flexible_quote.days')
                        : ($options['duration_days'] ?? null),
                    'payment_reference' => $options['payment_reference']
                        ?? $payment->transaction_reference
                        ?? $payment->reference_number,
                    'emit_payment_received_timeline' => $options['emit_payment_received_timeline'] ?? true,
                    'emit_profile_activated_timeline' => $options['emit_profile_activated_timeline'] ?? false,
                    'emit_deal_activated_timeline' => $options['emit_deal_activated_timeline'] ?? true,
                ]);

                $payment = $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
                    'client' => $client,
                    'provisioning_status' => 'completed',
                    'transition' => 'subscription_provisioned',
                ]));

                app(\App\Services\Rebates\RebateGrantService::class)->afterSettlement($payment);

                if ($deal) {
                    $dealId = (int) $deal->id;
                    DB::afterCommit(function () use ($dealId): void {
                        $freshDeal = Deal::query()->find($dealId);
                        if ($freshDeal) {
                            app(SubsidiaryTrialService::class)->activateIfPending($freshDeal);
                        }
                    });
                }
            } else {
                Log::warning('Successful payment could not be linked to a CRM client', [
                    'payment_id' => $payment->id,
                    'platform_id' => $payment->platform_id,
                    'user_id' => $payment->user_id,
                ]);

                $payment = $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
                    'provisioning_status' => 'client_unresolved',
                    'transition' => 'subscription_client_unresolved',
                ]));
            }

            return [
                'payment' => $payment->fresh(['platform', 'client', 'deal', 'product']),
                'client' => $client,
                'deal' => $deal?->fresh(['client', 'product', 'platform']),
                'provisioned' => $deal !== null,
            ];
        });
    }

    public function completeGenericPayment(Payment $payment, array $providerPayload = [], array $options = []): array
    {
        if ($this->isSandboxPayment($payment)) {
            $options['payment_data'] = $this->sandboxMetadata($payment, 'completed');
        }

        $settlementAssessment = $this->settlementTolerancePolicy->evaluate($payment, $providerPayload, $options);
        $this->billingProviderTransactionRecorder->recordSettlement($payment, $settlementAssessment, $providerPayload);

        if ($this->shouldHoldForSettlementReview($settlementAssessment)) {
            return [
                'payment' => $this->markPaymentForSettlementReview($payment, $providerPayload, array_merge($options, [
                    'payment_intent_status' => $this->settlementIntentStatus($settlementAssessment),
                    'transition' => 'generic_settlement_review',
                    'payment_data' => array_merge(
                        is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                        [
                        'settlement_assessment' => $settlementAssessment,
                        ]
                    ),
                ])),
                'replayed' => false,
            ];
        }

        return [
            'payment' => $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
                'payment_data' => array_merge(
                    is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                    [
                        'settlement_assessment' => $settlementAssessment,
                        'settlement_review_required' => (bool) ($settlementAssessment['review_required'] ?? false),
                    ]
                ),
            ])),
            'replayed' => false,
        ];
    }

    public function completeContactUnlockPayment(Payment $payment, array $providerPayload = [], array $options = []): array
    {
        if ((string) $payment->purpose !== Payment::PURPOSE_VISITOR_CONTACT_UNLOCK) {
            throw new InvalidArgumentException('Only visitor contact unlock payments can activate unlock entitlements.');
        }

        $settlementAssessment = $this->settlementTolerancePolicy->evaluate($payment, $providerPayload, $options);
        $this->billingProviderTransactionRecorder->recordSettlement($payment, $settlementAssessment, $providerPayload);

        if ($this->shouldHoldForSettlementReview($settlementAssessment)) {
            return [
                'payment' => $this->markPaymentForSettlementReview($payment, $providerPayload, array_merge($options, [
                    'payment_intent_status' => $this->settlementIntentStatus($settlementAssessment),
                    'transition' => 'contact_unlock_settlement_review',
                    'payment_data' => array_merge(
                        is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                        [
                            'settlement_assessment' => $settlementAssessment,
                        ]
                    ),
                ])),
                'unlocked' => false,
            ];
        }

        $payment = $this->markPaymentCompleted($payment, $providerPayload, array_merge($options, [
            'transition' => 'contact_unlock_provider_succeeded',
            'payment_data' => array_merge(
                is_array($options['payment_data'] ?? null) ? $options['payment_data'] : [],
                [
                    'settlement_assessment' => $settlementAssessment,
                    'settlement_review_required' => false,
                ]
            ),
        ]));

        $unlock = $this->contactUnlockFulfillmentService->fulfill($payment, $providerPayload);

        return [
            'payment' => $payment->fresh(['platform', 'client', 'deal', 'product']),
            'unlock' => $unlock,
            'unlocked' => true,
        ];
    }

    public function resolveClientForPayment(Payment $payment): ?Client
    {
        return app(PaymentClientIdentityService::class)->resolve($payment)['client'];
    }

    public function resolvePaymentMethod(Payment $payment, ?array $metadata = null, array $rawData = []): string
    {
        $method = data_get($payment->raw_payload, 'method')
            ?? data_get($metadata, 'payment_method')
            ?? data_get($rawData, 'payment_method')
            ?? data_get($rawData, 'source')
            ?? 'provider';

        return strtolower(trim((string) $method)) ?: 'provider';
    }

    private function markPaymentCompleted(Payment $payment, array $providerPayload = [], array $options = []): Payment
    {
        $payment->loadMissing(['client.platform', 'platform', 'product', 'deal']);
        $paymentData = array_merge(
            is_array($payment->payment_data) ? $payment->payment_data : [],
            is_array($options['payment_data'] ?? null) ? $options['payment_data'] : []
        );

        $state = $this->canonicalPaymentStateReducer->complete($payment, [
            'payment_data' => $paymentData,
            'wallet_funding_status' => $options['wallet_funding_status'] ?? null,
            'provisioning_status' => $options['provisioning_status'] ?? null,
            'transition' => $options['transition'] ?? null,
            'sandbox_suppressed' => (bool) ($options['sandbox_suppressed'] ?? false),
        ]);

        $payment->forceFill(array_merge($state, [
            'transaction_reference' => (string) $this->resolveTransactionReference($payment, $providerPayload, $options),
            'raw_payload' => $this->mergeRawPayload($payment, $providerPayload, $options),
        ]))->save();

        return $payment->fresh(['platform', 'client', 'deal', 'product']);
    }

    private function markPaymentForSettlementReview(Payment $payment, array $providerPayload = [], array $options = []): Payment
    {
        $payment->loadMissing(['client.platform', 'platform', 'product', 'deal']);
        $paymentData = array_merge(
            is_array($payment->payment_data) ? $payment->payment_data : [],
            is_array($options['payment_data'] ?? null) ? $options['payment_data'] : []
        );

        $state = $this->canonicalPaymentStateReducer->reviewSettlement($payment, [
            'payment_data' => $paymentData,
            'payment_intent_status' => $options['payment_intent_status'] ?? 'underpaid',
            'wallet_funding_status' => $options['wallet_funding_status'] ?? null,
            'provisioning_status' => $options['provisioning_status'] ?? null,
            'transition' => $options['transition'] ?? 'settlement_review_required',
        ]);

        $payment->forceFill(array_merge($state, [
            'transaction_reference' => (string) $this->resolveTransactionReference($payment, $providerPayload, $options),
            'raw_payload' => $this->mergeRawPayload($payment, $providerPayload, $options),
        ]))->save();

        return $payment->fresh(['platform', 'client', 'deal', 'product']);
    }

    private function resolveTransactionReference(Payment $payment, array $providerPayload = [], array $options = []): string
    {
        return (string) (
            $options['transaction_reference']
            ?? data_get($providerPayload, 'reference')
            ?? data_get($providerPayload, 'order_tracking_id')
            ?? data_get($providerPayload, 'orderTrackingId')
            ?? $payment->transaction_reference
            ?? $payment->reference_number
        );
    }

    private function mergeRawPayload(Payment $payment, array $providerPayload = [], array $options = []): array
    {
        $rawPayload = array_merge(
            is_array($payment->raw_payload) ? $payment->raw_payload : [],
            is_array($options['raw_payload'] ?? null) ? $options['raw_payload'] : []
        );

        if (!empty($providerPayload) && !array_key_exists('completion_payload', $rawPayload)) {
            $rawPayload['completion_payload'] = $providerPayload;
        }

        return $rawPayload;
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
        $decision = $this->latestPinnedDecision($payment);

        if ($decision instanceof BillingRoutingDecision) {
            return strtolower(trim((string) ($decision->environment ?: 'production')));
        }

        return strtolower(trim((string) ($payment->provider_environment ?: 'production')));
    }

    private function sandboxMetadata(Payment $payment, string $result): array
    {
        $existing = is_array($payment->payment_data) ? $payment->payment_data : [];

        return array_merge($existing, [
            'test_mode' => true,
            'test_result' => $result,
            'side_effects_skipped' => true,
            'verified_at' => (string) ($existing['verified_at'] ?? now()->toIso8601String()),
        ]);
    }

    private function latestPinnedDecision(Payment $payment): ?BillingRoutingDecision
    {
        return $payment->latestPinnedRoutingDecision();
    }

    private function resolveProviderType(Payment $payment): string
    {
        $decision = $this->latestPinnedDecision($payment);

        if ($decision instanceof BillingRoutingDecision) {
            $provider = strtolower(trim((string) $decision->provider_type_key));
            if ($provider !== '') {
                return $provider;
            }
        }

        return strtolower(trim((string) $payment->provider_key));
    }

    private function shouldHoldForSettlementReview(array $settlementAssessment): bool
    {
        return ($settlementAssessment['completion_policy'] ?? null) === 'hold_for_review';
    }

    private function settlementIntentStatus(array $settlementAssessment): string
    {
        return match ($settlementAssessment['settlement_status'] ?? null) {
            'currency_mismatch' => 'currency_mismatch',
            default => 'underpaid',
        };
    }

    private function settlementProvisioningStatus(array $settlementAssessment): string
    {
        return match ($settlementAssessment['settlement_status'] ?? null) {
            'currency_mismatch' => 'currency_mismatch_review_required',
            default => 'underpaid_review_required',
        };
    }

    private function walletRecentTransactionsLimit(Payment $payment, int $default = 10): int
    {
        return $this->walletSettingsService->runtimeRecentTransactionsLimit($payment->platform, $default);
    }
}
