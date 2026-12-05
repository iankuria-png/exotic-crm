<?php

namespace App\Services\Ewms;

use App\Models\Payment;
use App\Models\User;
use Carbon\CarbonImmutable;

final class PaymentConfirmationEvidence
{
    public const TABLE = 'payment_confirmation_evidence';

    public const STAFF_MATCH = 'staff_match';

    public const STAFF_MANUAL_PAYMENT = 'staff_manual_payment';

    public const STAFF_BUNDLE_COMMIT = 'staff_bundle_commit';

    public const STAFF_PROOF_APPROVAL = 'staff_proof_approval';

    public const STAFF_COLLECTION_REVIEW = 'staff_collection_review';

    public const STAFF_COLLECTION_SALE = 'staff_collection_sale';

    /** Call from a staff confirmation action, inside the payment write transaction. */
    public function record(Payment $payment, int $actorId, string $source): void
    {
        if ($actorId < 1 || (int) $payment->platform_id < 1 || ! in_array($payment->status, Payment::SUCCESSFUL_STATUSES, true)
            || ! is_numeric($payment->amount) || $payment->amount <= 0 || $payment->isVisitorPayment()
            || $payment->isSandboxTest() || $payment->isClassifiedTest()) {
            return;
        }

        $connection = $payment->getConnection();
        if (! $connection->getSchemaBuilder()->hasTable(self::TABLE)) {
            return;
        }

        // The primary key makes retries safe without making the actor or time writable.
        $connection->table(self::TABLE)->upsert([
            'payment_id' => (int) $payment->getKey(),
            'platform_id' => (int) $payment->platform_id,
            'crm_user_id' => $actorId,
            'confirmed_at' => CarbonImmutable::now('UTC')->toDateTimeString(),
            'source' => $source,
        ], ['payment_id'], ['payment_id']);
    }

    public function forDiagnostics(Payment $payment): ?array
    {
        $connection = $payment->getConnection();
        if (! $connection->getSchemaBuilder()->hasTable(self::TABLE)) {
            return null;
        }

        $record = $connection->table(self::TABLE)
            ->where('payment_id', $payment->getKey())
            ->where('platform_id', $payment->platform_id)
            ->first();
        if (! $record) {
            return null;
        }

        return [
            'actor' => ['id' => (int) $record->crm_user_id, 'name' => User::find($record->crm_user_id)?->name],
            'confirmed_at' => CarbonImmutable::parse($record->confirmed_at, 'UTC')->toIso8601ZuluString(),
        ];
    }
}
