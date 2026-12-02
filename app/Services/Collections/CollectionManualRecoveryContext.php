<?php

namespace App\Services\Collections;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionAllocation;
use App\Models\Collections\CollectionReceipt;
use App\Models\Collections\CollectionReceivingOperationAuthorization as Authorization;
use App\Models\Collections\CollectionSalesItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Server-created, receipt/operation-specific authority. Absent context keeps all legacy gates strict. */
final class CollectionManualRecoveryContext
{
    private function __construct(private int $actorId, private int $receiptId, private array $revisions, private ?Authorization $authorization = null) {}

    public static function staffPreview(?User $actor, CollectionReceipt $receipt): ?self
    {
        if (! $actor || ! $actor->isActive()) {
            return null;
        }
        $permit = app(CollectionReceivingRecoveryService::class)->manualPermit($receipt->account, DB::transactionLevel() > 0);
        if (! $permit) {
            return null;
        }
        app(CollectionAccessService::class)->receipt($actor, $receipt->id);
        app(CollectionReceivingRecoveryService::class)->accountInScope($actor, $receipt->account_id);

        return new self($actor->id, $receipt->id, $permit['revisions']);
    }

    public static function bind(CollectionAllocation|CollectionSalesItem $subject, User $actor): void
    {
        $receipt = $subject instanceof CollectionAllocation ? $subject->receipt : $subject->session->receipt;
        if (! CollectionReceivingCurrentRead::find(CollectionAccount::class, $receipt->account_id)->suspended_at) {
            return;
        }
        $context = self::staffPreview($actor, $receipt);
        $permit = app(CollectionReceivingRecoveryService::class)->manualPermit($receipt->account, DB::transactionLevel() > 0);
        if (! $context || ! $permit || ! $subject->created_at || $subject->created_at->lt($permit['approved_at'])
            || ($subject instanceof CollectionAllocation && $subject->decision_source !== 'staff')) {
            throw new CollectionException('receiving_staff_operation_required');
        }
        Authorization::create(['id' => (string) Str::uuid(), 'account_id' => $receipt->account_id, 'receipt_id' => $receipt->id,
            'staff_actor_id' => $actor->id, 'subject_type' => $subject instanceof CollectionAllocation ? 'allocation' : 'sales_item',
            'subject_id' => $subject->id, 'operation_key' => self::operation($subject), 'source_generation' => self::generation($subject),
            'authorized_subject_version' => $subject->version, 'approved_revision_set' => $context->revisions,
            'approved_terms_digest' => self::digest($subject, $receipt), 'approved_at' => now(), 'expires_at' => $permit['until']]);
    }

    public static function forAllocation(CollectionAllocation $allocation): ?self
    {
        return $allocation->decision_source === 'staff' ? self::bound($allocation) : null;
    }

    public static function forSale(CollectionSalesItem $item): ?self
    {
        return self::bound($item);
    }

    private static function bound(CollectionAllocation|CollectionSalesItem $subject): ?self
    {
        if (! app(CollectionReceivingRecoveryService::class)->enabled()) {
            return null;
        }
        $row = Authorization::where('subject_type', $subject instanceof CollectionAllocation ? 'allocation' : 'sales_item')
            ->where('subject_id', $subject->id)->where('operation_key', self::operation($subject))->where('source_generation', self::generation($subject))->first();
        if (! $row) {
            return null;
        }

        return new self($row->staff_actor_id, $row->receipt_id, $row->approved_revision_set, $row);
    }

    public function allows(CollectionAccount $account, ?CollectionReceipt $receipt = null): bool
    {
        $account = CollectionReceivingCurrentRead::find(CollectionAccount::class, $account->id);
        $receipt = CollectionReceivingCurrentRead::find(CollectionReceipt::class, $this->receiptId);
        if (! $receipt || $receipt->id !== $this->receiptId || $receipt->account_id !== $account->id) {
            return false;
        }
        if ($receipt->historical_only || $receipt->conflicts || ! in_array($receipt->funds_state, ['observed', 'statement_verified'], true) || $receipt->principal_minor <= 0 || ! $receipt->provider_at) {
            return false;
        }
        $actor = CollectionReceivingCurrentRead::find(User::class, $this->actorId);
        if (! $actor || ! $actor->isActive() || ! in_array($account->id, app(CollectionAccessService::class)->accountIds($actor), true)) {
            return false;
        }
        app(CollectionReceivingRecoveryService::class)->accountInScope($actor, $account->id);
        $permit = app(CollectionReceivingRecoveryService::class)->manualPermit($account, DB::transactionLevel() > 0);
        if (! $permit || $permit['revisions'] !== $this->revisions) {
            return false;
        }
        if (! $this->authorization) {
            return true; // Only explicit staff preparation/eligibility paths construct this preview context.
        }
        $row = CollectionReceivingCurrentRead::find(Authorization::class, $this->authorization->id);
        if (! $row || $row->revoked_at || ! $row->expires_at->isFuture() || $row->account_id !== $account->id) {
            return false;
        }
        $subject = CollectionReceivingCurrentRead::find($row->subject_type === 'allocation' ? CollectionAllocation::class : CollectionSalesItem::class, $row->subject_id);
        if (! $subject || in_array($subject->state, ['correcting', 'corrected', 'unassigned', 'correction_unknown', 'canceled'], true)
            || ($subject instanceof CollectionAllocation && $subject->decision_source !== 'staff')
            || self::operation($subject) !== $row->operation_key || self::generation($subject) !== $row->source_generation) {
            return false;
        }

        return hash_equals($row->approved_terms_digest, self::digest($subject, $receipt));
    }

    private static function operation(CollectionAllocation|CollectionSalesItem $subject): string
    {
        return $subject instanceof CollectionAllocation ? $subject->operation_id : $subject->operation_key;
    }

    private static function generation(CollectionAllocation|CollectionSalesItem $subject): int
    {
        return $subject instanceof CollectionAllocation ? 1 : $subject->generation;
    }

    private static function digest(CollectionAllocation|CollectionSalesItem $subject, CollectionReceipt $receipt): string
    {
        $terms = $subject instanceof CollectionAllocation ? $subject->purchase_snapshot
            : ['purchase' => $subject->purchase, 'subsidiary' => $subject->subsidiary, 'expected_site' => $subject->expected_site,
                'client_id' => $subject->client_id, 'deal_id' => $subject->deal_id, 'amount_minor' => $subject->amount_minor];

        return hash('sha256', json_encode([$receipt->account_id, $receipt->reference_norm, $receipt->principal_minor, $receipt->currency, $terms], JSON_THROW_ON_ERROR));
    }
}
