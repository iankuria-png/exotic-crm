<?php

namespace App\Http\Controllers\API;

use App\Billing\Providers\ClickPesa\ClickPesaCollection;
use App\Models\Payment;
use App\Services\BillingGatewayService;
use App\Services\PaymentCompletionService;
use App\Services\ProviderStatusQueryOrchestrator;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

class ClickPesaWebhookController
{
    public function __invoke(
        Request $request,
        ClickPesaCollection $collection,
        ProviderStatusQueryOrchestrator $queries,
        PaymentCompletionService $completion,
        BillingGatewayService $gateway,
    ): JsonResponse {
        $payload = json_decode($request->getContent());
        $reference = $payload->data->orderReference ?? null;
        $signature = $payload->checksum ?? null;

        if (!$payload instanceof stdClass || !is_string($reference) || !preg_match('/^EXCP[A-F0-9]{16}$/D', $reference)
            || !in_array($payload->event ?? null, ['PAYMENT RECEIVED', 'PAYMENT FAILED'], true)) {
            return response()->json(['message' => 'Invalid ClickPesa notification.'], 400);
        }

        $payment = Payment::where('provider_key', 'clickpesa')
            ->where('provider_environment', 'production')
            ->where('transaction_reference', $reference)
            ->sole();
        $decision = $payment->latestPinnedRoutingDecision();
        $profile = $decision?->providerProfile;
        $checksumKey = $profile?->secrets_json['checksum_key'] ?? null;
        if ($decision?->provider_type_key !== 'clickpesa' || (int) $decision->market_id !== (int) $payment->platform_id
            || (int) $profile?->market_id !== (int) $payment->platform_id || $profile?->environment !== 'production') {
            return response()->json(['message' => 'ClickPesa collection could not be found.'], 404);
        }
        if (!empty($checksumKey) && (!is_string($signature) || !preg_match('/^[a-fA-F0-9]{64}$/D', $signature)
            || !hash_equals($collection->checksum($payload, $checksumKey), strtolower($signature)))) {
            return response()->json(['message' => 'Invalid ClickPesa signature.'], 401);
        }

        // The notification only schedules an authenticated lookup. It cannot grant access.
        if (!Cache::add('clickpesa:callback:'.$reference, true, now()->addSeconds(15))) {
            return response()->json(['message' => 'ClickPesa verification was requested recently.'], 429, ['Retry-After' => '15']);
        }

        try {
            $verification = $queries->verify($payment);
            $result = $queries->decideMutation($payment->fresh(), $verification);

            if ($result['decision'] === 'apply_completed') {
                $completion->complete($payment, $verification['data'], ['transaction_reference' => $reference]);
            } elseif ($result['decision'] === 'apply_failed') {
                $gateway->failPayment($payment->fresh(), 'ClickPesa reported that the payment failed.', $verification['data']);
            }
        } catch (ConnectionException|LockTimeoutException|InvalidArgumentException|RuntimeException) {
            return response()->json(['message' => 'ClickPesa payment could not be reconciled.'], 503);
        }

        return response()->json(['received' => true]);
    }
}
