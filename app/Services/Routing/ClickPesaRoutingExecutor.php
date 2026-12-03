<?php

namespace App\Services\Routing;

use App\Billing\Providers\ClickPesa\ClickPesaCollection;
use App\Billing\Support\BillingProviderTransactionRecorder;
use App\Billing\Support\BillingSurface;
use App\Contracts\ProviderRoutingExecutor;
use App\Models\BillingRoutingDecision;
use App\Models\Payment;
use App\Services\PaymentAttemptService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ClickPesaRoutingExecutor implements ProviderRoutingExecutor
{
    public function __construct(
        private readonly ClickPesaCollection $collection,
        private readonly BillingProviderTransactionRecorder $transactions,
        private readonly PaymentAttemptService $attempts,
    ) {}

    public function supports(string $providerKey): bool
    {
        return $providerKey === 'clickpesa';
    }

    public function execute(Payment $payment, array $context, array $options = []): array
    {
        $surface = match ($payment->purpose) {
            Payment::PURPOSE_VISITOR_CONTACT_UNLOCK => BillingSurface::ContactUnlock,
            Payment::PURPOSE_PREMIUM_CONTENT_SALE => BillingSurface::PremiumContent,
            default => throw new InvalidArgumentException('This payment cannot use ClickPesa.'),
        };
        if (($context['environment'] ?? null) !== 'production'
            || empty($context['chosen_binding_id']) || empty($context['provider_profile_id'])
            || $payment->currency !== 'TZS' || (float) $payment->amount <= 0
            || !preg_match('/^255[67][0-9]{8}$/D', (string) $payment->phone)) {
            throw new InvalidArgumentException('ClickPesa requires a production Tanzania binding and a valid mobile money payment.');
        }

        $reference = ClickPesaCollection::orderReference($payment);
        $action = [
            'type' => 'stk_pending',
            'message' => 'Approve the mobile money prompt on your phone.',
            'provider_reference' => $reference,
        ];

        $transaction = DB::transaction(function () use ($payment, $context, $surface, $reference, $action) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($locked->latestPinnedRoutingDecision()) {
                return null;
            }
            BillingRoutingDecision::create([
                'payment_id' => $locked->id,
                'market_id' => $locked->platform_id,
                'billing_surface' => $surface->value,
                'chosen_binding_id' => $context['chosen_binding_id'],
                'provider_profile_id' => $context['provider_profile_id'],
                'provider_type_key' => 'clickpesa',
                'execution_mode' => 'direct',
                'environment' => 'production',
                'fallback_taken' => false,
                'decision_version' => 1,
                'snapshot_json' => [
                    'provider_key' => 'clickpesa',
                    'billing_surface' => $surface->value,
                    'pricing' => ['amount' => (string) $locked->amount, 'currency' => $locked->currency],
                ],
                'immutable_until_terminal_state' => true,
                'decision_json' => ['provider_reference' => $reference],
                'created_at' => now(),
            ]);
            $locked->update([
                'transaction_reference' => $reference,
                'status' => 'pending',
                'payment_data' => array_merge($locked->payment_data ?? [], ['resume' => $action]),
            ]);

            return $this->transactions->recordInitiation($locked, $context, $action);
        });

        if (!$transaction) {
            return $action;
        }

        try {
            $evidence = $this->collection->initiate($payment, $context['provider_credentials']);
        } catch (ConnectionException|LockTimeoutException|RuntimeException $exception) {
            // The provider may have received the request. Leave one pinned order for lookup.
            $this->attempts->record($payment, 'clickpesa_ussd_init', 'pending', [
                'provider' => 'clickpesa',
                'error_code' => 'initiation_unconfirmed',
                'request_meta' => ['order_reference' => $reference],
            ]);

            return $action;
        }

        // A webhook can complete this payment before the initiation response arrives.
        $transaction->newQuery()->whereKey($transaction->id)
            ->where('provider_status', 'initiated')
            ->update([
                'provider_reported_transaction_id' => $evidence['id'],
                'provider_status' => $evidence['status'] ?? 'PROCESSING',
            ]);

        $this->attempts->record($payment, 'clickpesa_ussd_init', 'success', [
            'provider' => 'clickpesa',
            'response_meta' => $evidence,
        ]);

        return $action;
    }
}
