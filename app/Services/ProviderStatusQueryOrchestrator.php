<?php

namespace App\Services;

use App\Billing\Providers\ClickPesa\ClickPesaCollection;
use App\Billing\Providers\PawaPay\PawaPayCompatibilityAdapter;
use App\Billing\Providers\Pesapal\PesapalCompatibilityAdapter;
use App\Billing\Support\BillingSurface;
use App\Models\BillingRoutingDecision;
use App\Models\Payment;
use InvalidArgumentException;
use RuntimeException;

class ProviderStatusQueryOrchestrator
{
    public function __construct(
        private readonly BillingModeService $billingModeService,
        private readonly HostedCheckoutService $hostedCheckoutService,
        private readonly PesapalCompatibilityAdapter $pesapalCompatibilityAdapter,
        private readonly PawaPayCompatibilityAdapter $pawaPayCompatibilityAdapter,
        private readonly \App\Billing\Providers\KopoKopo\KopoKopoCompatibilityAdapter $kopoKopoCompatibilityAdapter
    ) {
    }

    public function verify(Payment $payment, array $options = []): array
    {
        if ($payment->source === 'self_service_pay_link') {
            $charge = \App\Models\PayLinkCharge::where('payment_id', $payment->id)->firstOrFail();
            $result = app(\App\Billing\Providers\PawaPay\PawaPayDirectDepositAdapter::class)->verify($charge);
            return $result + ['payment_id' => $payment->id, 'provider' => 'pawapay', 'provider_environment' => $charge->environment,
                'provider_reference' => $charge->deposit_id, 'checked_at' => now()->toDateTimeString()];
        }
        $payment->loadMissing(['platform']);

        $provider = $this->resolveProviderType($payment);
        if (!in_array($provider, ['paystack', 'pesapal', 'pawapay', 'kopokopo', 'clickpesa'], true)) {
            throw new InvalidArgumentException('Live provider checks are available only for Paystack, Pesapal, pawaPay, KopoKopo, and ClickPesa payments.');
        }

        $decision = $this->latestPinnedDecision($payment);
        if ($provider === 'clickpesa' && (!$decision?->chosen_binding_id || !$decision->provider_profile_id
            || $decision->environment !== 'production' || $payment->transaction_reference !== ClickPesaCollection::orderReference($payment))) {
            throw new InvalidArgumentException('ClickPesa payment has no matching pinned collection.');
        }
        if ($decision?->provider_profile_id) {
            $profile = $decision->providerProfile;
            if (! $profile || (int) $decision->market_id !== (int) $payment->platform_id
                || strtolower((string) $profile->provider_type_key) !== $provider
                || strtolower((string) $profile->environment) !== $this->resolveEnvironment($payment)) {
                throw new InvalidArgumentException('Pinned provider profile does not match the payment routing contract.');
            }
            if ($decision->chosen_binding_id) {
                $binding = $decision->chosenBinding;
                if (! $binding || (int) $binding->market_id !== (int) $payment->platform_id
                    || (int) $binding->provider_profile_id !== (int) $profile->id) {
                    throw new InvalidArgumentException('Pinned provider binding does not match the payment routing contract.');
                }
            }
            $context = $this->billingModeService->profileBackedProviderContext(
                $payment->platform, $profile, $decision->chosen_binding_id, false,
                $this->resolveEnvironment($payment), $this->resolveSurface($payment)
            );
        } else {
            $context = $this->billingModeService->providerContext(
            $payment->platform,
            $provider,
            requireEnabled: false,
            environmentOverride: $this->resolveEnvironment($payment),
            surface: $this->resolveSurface($payment)
        );
        }

        $verification = match ($provider) {
            'clickpesa' => app(ClickPesaCollection::class)->verify($payment, $context['provider_credentials']),
            'kopokopo' => $this->kopoKopoCompatibilityAdapter->verify($payment, $context, $this->resolveKopoKopoLocation($payment)),
            'paystack' => $this->hostedCheckoutService->verifyPaystackTransaction(
                $payment,
                $context,
                (string) ($options['reference'] ?? $payment->reference_number)
            ),
            'pesapal' => $this->pesapalCompatibilityAdapter->verify(
                $payment,
                $context,
                $this->resolvePesapalTrackingId($payment, $options)
            ),
            'pawapay' => $this->pawaPayCompatibilityAdapter->verify(
                $payment,
                $context,
                $this->resolvePawaPayDepositId($payment, $options)
            ),
        };

        $providerReference = match ($provider) {
            'clickpesa' => ClickPesaCollection::orderReference($payment),
            'kopokopo' => $this->resolveKopoKopoLocation($payment),
            'pesapal' => $this->resolvePesapalTrackingId($payment, $options),
            'pawapay' => $this->resolvePawaPayDepositId($payment, $options),
            default => (string) ($options['reference'] ?? $payment->transaction_reference ?: $payment->reference_number),
        };

        return [
            'payment_id' => (int) $payment->id,
            'provider' => $provider,
            'provider_environment' => $this->resolveEnvironment($payment),
            'provider_reference' => $providerReference,
            'status' => (string) ($verification['status'] ?? 'failed'),
            'message' => $verification['message'] ?? null,
            'checked_at' => now()->toDateTimeString(),
            'data' => is_array($verification['data'] ?? null) ? $verification['data'] : [],
        ];
    }

    public function decideMutation(Payment $payment, array $verification, array $signal = []): array
    {
        $payment->loadMissing('routingDecisions');

        $resolvedProvider = $this->resolveProviderType($payment);
        $resolvedEnvironment = $this->resolveEnvironment($payment);
        $currentStatus = strtolower(trim((string) ($payment->status ?? 'pending')));
        $verificationStatus = strtolower(trim((string) ($verification['status'] ?? 'failed')));
        if (!in_array($verificationStatus, ['completed', 'failed', 'pending'], true)) {
            $verificationStatus = 'pending';
        }

        $verificationProvider = strtolower(trim((string) ($verification['provider'] ?? $resolvedProvider)));
        $verificationEnvironment = strtolower(trim((string) ($verification['provider_environment'] ?? $resolvedEnvironment)));
        $providerReference = trim((string) (
            $signal['provider_reference'] ?? null
            ?? $signal['tracking_id'] ?? null
            ?? $signal['reference'] ?? null
            ?? $verification['provider_reference'] ?? null
            ?? ''
        ));

        $expectedReference = $this->expectedProviderReference($payment, $resolvedProvider);
        $referenceMismatch = $expectedReference !== ''
            && $providerReference !== ''
            && strcasecmp($expectedReference, $providerReference) !== 0;

        if (
            $verificationProvider !== $resolvedProvider
            || $verificationEnvironment !== $resolvedEnvironment
            || $referenceMismatch
        ) {
            return [
                'decision' => 'noop_superseded',
                'reason_code' => $referenceMismatch ? 'reference_mismatch' : 'provider_contract_mismatch',
                'winning_status' => $this->winningStatus($payment),
                'verification_status' => $verificationStatus,
                'provider' => $resolvedProvider,
                'provider_environment' => $resolvedEnvironment,
                'provider_reference' => $providerReference !== '' ? $providerReference : $expectedReference,
                'terminal' => $this->isTerminalStatus($this->winningStatus($payment)),
                'superseded' => true,
                'late_signal' => false,
                'message' => 'Provider signal was ignored because it no longer matches the pinned routing contract.',
            ];
        }

        if ($this->isCompleted($payment)) {
            return [
                'decision' => 'noop_terminal',
                'reason_code' => 'completed_payment_cannot_downgrade',
                'winning_status' => 'completed',
                'verification_status' => $verificationStatus,
                'provider' => $resolvedProvider,
                'provider_environment' => $resolvedEnvironment,
                'provider_reference' => $providerReference !== '' ? $providerReference : $expectedReference,
                'terminal' => true,
                'superseded' => false,
                'late_signal' => $verificationStatus !== 'completed',
                'message' => $verificationStatus === 'completed'
                    ? 'Payment was already completed; duplicate terminal success ignored.'
                    : 'Payment was already completed; later non-success signal ignored.',
            ];
        }

        if ($currentStatus === 'failed') {
            if ($verificationStatus === 'completed') {
                return [
                    'decision' => 'apply_completed',
                    'reason_code' => 'late_success_recovery',
                    'winning_status' => 'completed',
                    'verification_status' => $verificationStatus,
                    'provider' => $resolvedProvider,
                    'provider_environment' => $resolvedEnvironment,
                    'provider_reference' => $providerReference !== '' ? $providerReference : $expectedReference,
                    'terminal' => true,
                    'superseded' => false,
                    'late_signal' => true,
                    'message' => 'Late provider success recovered a previously failed payment.',
                ];
            }

            return [
                'decision' => 'noop_terminal',
                'reason_code' => 'failed_payment_remains_terminal',
                'winning_status' => 'failed',
                'verification_status' => $verificationStatus,
                'provider' => $resolvedProvider,
                'provider_environment' => $resolvedEnvironment,
                'provider_reference' => $providerReference !== '' ? $providerReference : $expectedReference,
                'terminal' => true,
                'superseded' => false,
                'late_signal' => true,
                'message' => 'Payment already failed and no later success was verified.',
            ];
        }

        return match ($verificationStatus) {
            'completed' => [
                'decision' => 'apply_completed',
                'reason_code' => 'verified_completed',
                'winning_status' => 'completed',
                'verification_status' => $verificationStatus,
                'provider' => $resolvedProvider,
                'provider_environment' => $resolvedEnvironment,
                'provider_reference' => $providerReference !== '' ? $providerReference : $expectedReference,
                'terminal' => true,
                'superseded' => false,
                'late_signal' => false,
                'message' => 'Provider verified the payment as completed.',
            ],
            'failed' => [
                'decision' => 'apply_failed',
                'reason_code' => 'verified_failed',
                'winning_status' => 'failed',
                'verification_status' => $verificationStatus,
                'provider' => $resolvedProvider,
                'provider_environment' => $resolvedEnvironment,
                'provider_reference' => $providerReference !== '' ? $providerReference : $expectedReference,
                'terminal' => true,
                'superseded' => false,
                'late_signal' => false,
                'message' => 'Provider verified the payment as failed.',
            ],
            default => [
                'decision' => 'noop_pending',
                'reason_code' => 'verified_pending',
                'winning_status' => 'pending',
                'verification_status' => $verificationStatus,
                'provider' => $resolvedProvider,
                'provider_environment' => $resolvedEnvironment,
                'provider_reference' => $providerReference !== '' ? $providerReference : $expectedReference,
                'terminal' => false,
                'superseded' => false,
                'late_signal' => false,
                'message' => 'Provider still reports the payment as pending.',
            ],
        };
    }

    public function resolveProviderType(Payment $payment): string
    {
        return strtolower(trim((string) (
            $this->latestPinnedDecision($payment)?->provider_type_key
            ?? $payment->provider_key
            ?? ''
        )));
    }

    public function resolveEnvironment(Payment $payment): string
    {
        return strtolower(trim((string) (
            $this->latestPinnedDecision($payment)?->environment
            ?? $payment->provider_environment
            ?? 'production'
        )));
    }

    public function resolvePesapalTrackingId(Payment $payment, array $options = []): string
    {
        $trackingId = trim((string) (
            $options['tracking_id'] ?? null
            ?? $options['provider_reference'] ?? null
            ?? null
        ));

        if ($trackingId === '') {
            $trackingId = trim((string) (
            $payment->transaction_reference
            ?? data_get($payment->raw_payload, 'pesapal.order_tracking_id')
            ?? data_get($payment->payment_data, 'link_proxy.provider_reference')
            ?? ''
            ));
        }

        if ($trackingId === '') {
            throw new RuntimeException('Pesapal payment is missing a tracking id for reconciliation.');
        }

        return $trackingId;
    }

    public function resolvePawaPayDepositId(Payment $payment, array $options = []): string
    {
        $depositId = trim((string) (
            $options['deposit_id'] ?? null
            ?? $options['provider_reference'] ?? null
            ?? $options['reference'] ?? null
            ?? $payment->transaction_reference
            ?? data_get($payment->payment_data, 'pawapay.deposit_id')
            ?? data_get($payment->raw_payload, 'pawapay.depositId')
            ?? $payment->transaction_uuid
            ?? ''
        ));

        if ($depositId === '') {
            throw new RuntimeException('pawaPay payment is missing a deposit id for reconciliation.');
        }

        return $depositId;
    }

    public function resolveKopoKopoLocation(Payment $payment): string
    {
        $valid = fn($value) => is_string($value) && preg_match('~^https://[^/]+/api/v1/incoming_payments/[a-zA-Z0-9-]+/?$~D', $value);
        if ($valid($payment->transaction_reference)) return $payment->transaction_reference;
        $locations=[];
        $walk=function($value,$depth=0)use(&$walk,&$locations,$valid){
            if($depth>8)return;
            if(is_array($value)){foreach($value as$item)$walk($item,$depth+1);}elseif($valid($value))$locations[]=$value;
        };
        $walk(data_get($payment->raw_payload,'mpesa_stk',[]));
        $walk(data_get($payment->payment_data,'resume',[]));
        $locations=array_values(array_unique($locations));
        if(count($locations)!==1)throw new RuntimeException('KopoKopo original provider status location is missing or ambiguous.');
        // KopoKopoService additionally binds scheme/host/path to the pinned provider origin before authentication.
        return $locations[0];
    }

    public function resolveSurface(Payment $payment): string
    {
        $pinnedSurface = $this->normalizeSurface($this->latestPinnedDecision($payment)?->billing_surface);
        if ($pinnedSurface) {
            return $pinnedSurface;
        }

        return match ((string) $payment->purpose) {
            Payment::PURPOSE_TOUR_PASS => BillingSurface::TourPass->value,
            Payment::PURPOSE_SEND_LOVE => BillingSurface::SendLove->value,
            Payment::PURPOSE_PREMIUM_CONTENT_SALE => BillingSurface::PremiumContent->value,
            Payment::PURPOSE_VISITOR_CONTACT_UNLOCK => BillingSurface::ContactUnlock->value,
            Payment::PURPOSE_WALLET_TOPUP => BillingSurface::WalletFunding->value,
            default => BillingSurface::SubscriptionLink->value,
        };
    }

    private function normalizeSurface(?string $surface): ?string
    {
        $surface = strtolower(trim((string) $surface));

        return match ($surface) {
            BillingSurface::PayLink->value => BillingSurface::PayLink->value,
            'payment_link', 'link', 'proxy_hosted_checkout' => BillingSurface::ProxyHostedCheckout->value,
            BillingSurface::SubscriptionLink->value => BillingSurface::SubscriptionLink->value,
            BillingSurface::SubscriptionPush->value => BillingSurface::SubscriptionPush->value,
            BillingSurface::SubscriptionInvoice->value => BillingSurface::SubscriptionInvoice->value,
            BillingSurface::WalletFunding->value => BillingSurface::WalletFunding->value,
            BillingSurface::WalletAutoRenew->value => BillingSurface::WalletAutoRenew->value,
            BillingSurface::PremiumContent->value => BillingSurface::PremiumContent->value,
            BillingSurface::TourPass->value => BillingSurface::TourPass->value,
            BillingSurface::SendLove->value => BillingSurface::SendLove->value,
            BillingSurface::ContactUnlock->value => BillingSurface::ContactUnlock->value,
            BillingSurface::ManualConfirmation->value => BillingSurface::ManualConfirmation->value,
            BillingSurface::SelfCheckout->value => BillingSurface::SelfCheckout->value,
            default => null,
        };
    }

    private function latestPinnedDecision(Payment $payment): ?BillingRoutingDecision
    {
        return $payment->latestPinnedRoutingDecision();
    }

    private function expectedProviderReference(Payment $payment, string $provider): string
    {
        return match ($provider) {
            'kopokopo', 'clickpesa' => trim((string) $payment->transaction_reference),
            'pesapal' => trim((string) (
                $payment->transaction_reference
                ?? data_get($payment->raw_payload, 'pesapal.order_tracking_id')
                ?? data_get($payment->payment_data, 'link_proxy.provider_reference')
                ?? ''
            )),
            'pawapay' => trim((string) (
                $payment->transaction_reference
                ?? data_get($payment->payment_data, 'pawapay.deposit_id')
                ?? data_get($payment->raw_payload, 'pawapay.depositId')
                ?? $payment->transaction_uuid
                ?? ''
            )),
            default => trim((string) ($payment->reference_number ?: $payment->transaction_reference ?: '')),
        };
    }

    private function winningStatus(Payment $payment): string
    {
        if ($this->isCompleted($payment)) {
            return 'completed';
        }

        return strtolower(trim((string) ($payment->status ?? 'pending')));
    }

    private function isCompleted(Payment $payment): bool
    {
        return (string) $payment->status === 'completed'
            || strtolower(trim((string) data_get($payment->payment_data, 'canonical_state.payment_intent_status', ''))) === 'completed'
            || (bool) $payment->wallet_transaction_id;
    }

    private function isTerminalStatus(string $status): bool
    {
        return in_array($status, ['completed', 'failed'], true);
    }
}
