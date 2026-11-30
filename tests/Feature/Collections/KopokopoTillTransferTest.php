<?php

namespace Tests\Feature\Collections;

use App\Models\Collections\CollectionProviderEvent;
use App\Models\Collections\CollectionProviderPoll;
use App\Models\Collections\CollectionProviderResource;
use App\Models\Collections\CollectionReceipt;
use App\Services\Collections\CollectionDecisionService;
use App\Services\Collections\CollectionException;
use App\Services\Collections\Kopokopo\KopokopoConnectionService;
use App\Services\Collections\Kopokopo\KopokopoFeedService;
use App\Services\Collections\Kopokopo\KopokopoReceiptParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class KopokopoTillTransferTest extends KopokopoCollectionTestCase
{
    private function transfer(array $resource = []): array
    {
        return ['type' => 'External Till to Till Transaction', 'resource' => array_replace([
            'id' => 'business-transfer-1', 'reference' => 'B2BFIX0001', 'amount' => '1500.00', 'currency' => 'KES',
            'status' => 'Received', 'system' => 'M-PESA', 'till_number' => '268491', 'sending_till' => null,
            'account_number' => '254700000001', 'origination_time' => now()->subMinute()->toIso8601String(),
            // Business evidence cannot borrow consumer matching authority, even if these extras are present.
            'sender_phone_number' => '254700000001', 'hashed_sender_phone' => str_repeat('a', 64), 'sender_first_name' => 'Fixture'], $resource)];
    }

    private function poll($feed): CollectionProviderPoll
    {
        return CollectionProviderPoll::create(['id' => (string) Str::uuid(), 'feed_id' => $feed->id, 'provider_id' => 'fixture-business-poll',
            'from_at' => now()->subMinutes(5), 'until_at' => now(), 'state' => 'accepted']);
    }

    private function body($feed, $poll, array $rows): string
    {
        return json_encode(['data' => ['id' => $poll->provider_id, 'type' => 'polling', 'attributes' => [
            'status' => 'Success', 'from_time' => $poll->from_at->toIso8601String(), 'to_time' => $poll->until_at->toIso8601String(),
            'scope' => 'Till', 'scope_reference' => '268491', 'transactions' => $rows,
            '_links' => ['self' => 'https://api.kopokopo.com/api/v2/polling/'.$poll->provider_id,
                'callback_url' => app(KopokopoFeedService::class)->callback($feed, $poll)]]]], JSON_THROW_ON_ERROR);
    }

    public function test_mixed_poll_retains_business_receipt_once_without_customer_identity_or_service_grants(): void
    {
        [$feed] = $this->kenya();
        $policy = $feed->account->policy;
        $policy['automation_enabled'] = false;
        $feed->account->update(['mode' => 'assisted', 'policy' => $policy]);
        config(['collection.automatic_accounts' => []]);
        $poll = $this->poll($feed);
        $consumer = json_decode($this->providerBody(), true)['event'];
        $before = [DB::table('payments')->count(), DB::table('deals')->count()];
        $service = app(KopokopoConnectionService::class);
        $body = $this->body($feed, $poll, [$consumer, $this->transfer()]);
        $this->assertSame('complete', $service->result($feed, $poll, $body, true)['status']);
        $this->assertSame('duplicate', $service->result($feed, $poll->fresh(), json_encode(json_decode($body, true), JSON_PRETTY_PRINT), false)['status']);
        $r = CollectionReceipt::where('reference_norm', 'B2BFIX0001')->firstOrFail();
        $this->assertSame(150000, $r->principal_minor);
        $this->assertNull($r->payer_phone);
        $this->assertNull($r->payer_fingerprint);
        $this->assertSame('absent', CollectionProviderResource::where('receipt_id', $r->id)->firstOrFail()->identity_kind);
        $this->assertNull(CollectionProviderResource::where('receipt_id', $r->id)->firstOrFail()->sender_hash);
        app(CollectionDecisionService::class)->evaluate($r->id);
        $this->assertSame([DB::table('payments')->count(), DB::table('deals')->count()], $before);
        $this->assertSame(0, DB::table('collection_allocations')->count());
        $this->assertSame(2, CollectionReceipt::count());
        $this->assertSame(2, CollectionProviderResource::count());
        $this->assertNotNull($poll->fresh()->result_sha256);
        $this->assertSame($poll->until_at->toIso8601String(), $feed->fresh()->reconciled_until->toIso8601String());
    }

    public function test_overlapping_polls_reversal_and_later_credit_keep_one_reversed_receipt(): void
    {
        [$feed] = $this->kenya();
        $service = app(KopokopoConnectionService::class);
        foreach (['Received', 'Reversed', 'Received'] as $status) {
            $poll = $this->poll($feed);
            $this->assertSame('complete', $service->result($feed, $poll, $this->body($feed, $poll, [$this->transfer(['status' => $status])]), true)['status']);
        }
        $this->assertSame(1, CollectionReceipt::count());
        $this->assertSame(1, CollectionProviderResource::count());
        $this->assertSame('reversed', CollectionReceipt::firstOrFail()->funds_state);
    }

    public function test_unknown_direction_missing_sender_bad_financial_fields_or_type_still_require_review(): void
    {
        [$feed] = $this->kenya();
        $parser = app(KopokopoReceiptParser::class);
        $cases = [
            [$this->transfer(['status' => 'Sent']), 'provider_business_transfer_direction_requires_review'],
            [$this->transfer(['status' => 'Complete']), 'provider_business_transfer_direction_requires_review'],
            [$this->transfer(['till_number' => 'K317087']), 'provider_till_or_currency_mismatch'],
            [$this->transfer(['currency' => 'USD']), 'provider_till_or_currency_mismatch'],
            [$this->transfer(['amount' => '-1500']), 'provider_amount_invalid'],
            [$this->transfer(['reference' => '!']), 'provider_reference_invalid'],
            [$this->transfer(['origination_time' => '2026-11-23 12:00:00']), 'provider_timestamp_offset_required'],
            [array_replace($this->transfer(), ['type' => 'Unknown Transfer']), 'provider_poll_transaction_type_requires_review'],
            [null, 'provider_poll_transaction_type_requires_review'],
        ];
        foreach ($cases as [$row, $reason]) {
            try {
                $parser->pollRow($row);
                $this->fail('Expected review: '.$reason);
            } catch (CollectionException $e) {
                $this->assertSame($reason, $e->reason);
            }
        }
        // One invalid row keeps the entire mixed poll uncommitted, including valid prefix rows.
        $poll = $this->poll($feed);
        $cursor = $feed->reconciled_until->toIso8601String();
        $result = app(KopokopoConnectionService::class)->result($feed, $poll, $this->body($feed, $poll, [
            json_decode($this->providerBody(), true)['event'], $this->transfer(['status' => 'Sent'])]), true);
        $this->assertSame('quarantined', $result['status']);
        $this->assertSame(0, CollectionReceipt::count());
        $this->assertSame($cursor, $feed->fresh()->reconciled_until->toIso8601String());
    }

    public function test_received_poll_acknowledgements_wait_without_receipts_or_coverage_and_cannot_replace_success(): void
    {
        [$feed] = $this->kenya();
        $poll = $this->poll($feed);
        $service = app(KopokopoConnectionService::class);
        $before = $feed->reconciled_until->toIso8601String();
        $pending = json_decode($this->body($feed, $poll, []), true);
        $pending['data']['attributes']['status'] = 'Received';
        $pending['data']['attributes']['transactions'] = null; // Actual provider acknowledgement shape.
        $pending = json_encode($pending);
        $this->assertSame('pending', $service->result($feed, $poll, $pending, true)['status']);
        $this->assertSame('accepted', $poll->fresh()->state);
        $this->assertSame($before, $feed->fresh()->reconciled_until->toIso8601String());
        $this->assertSame(0, CollectionReceipt::count());
        $this->assertSame('complete', $service->result($feed, $poll->fresh(), $this->body($feed, $poll, [$this->transfer()]), true)['status']);
        $digest = $poll->fresh()->result_sha256;
        $completedAt = $feed->fresh()->last_poll_completed_at->toIso8601String();
        $this->assertSame('duplicate', $service->result($feed, $poll->fresh(), $pending, false)['status']);
        $this->assertSame('complete', $poll->fresh()->state);
        $this->assertSame($digest, $poll->fresh()->result_sha256);
        $this->assertSame($completedAt, $feed->fresh()->last_poll_completed_at->toIso8601String());
        $this->assertSame(1, CollectionReceipt::count());
        $this->assertSame(0, CollectionProviderEvent::where('state', 'quarantined')->count());
    }

    public function test_nonfinal_poll_with_transactions_and_unknown_lifecycle_states_still_require_review(): void
    {
        [$feed] = $this->kenya();
        $poll = $this->poll($feed);
        $service = app(KopokopoConnectionService::class);
        $body = json_decode($this->body($feed, $poll, [$this->transfer()]), true);
        $body['data']['attributes']['status'] = 'Received';
        $this->assertSame('provider_pending_poll_has_transactions', $service->result($feed, $poll, json_encode($body), true)['reason']);
        $body['data']['attributes']['status'] = 'Unrecognised';
        $body['data']['attributes']['transactions'] = [];
        $this->assertSame('provider_poll_status_requires_review', $service->result($feed, $poll->fresh(), json_encode($body), true)['reason']);
        $this->assertSame(0, CollectionReceipt::count());
    }

    public function test_optional_business_sender_metadata_never_establishes_customer_identity(): void
    {
        $this->kenya();
        $parser = app(KopokopoReceiptParser::class);
        foreach ([null, '', 654321, '654321', '268491'] as $sender) {
            $result = $parser->pollRow($this->transfer(['sending_till' => $sender]));
            $this->assertSame('buygoods_transaction_received', $result['topic']);
            $this->assertNull($result['observation']['payer_phone']);
            $this->assertNull($result['observation']['sender_hash']);
            $this->assertNull($result['observation']['payer_name']);
        }
    }

    public function test_business_row_outside_poll_window_and_unregistered_webhook_topic_are_not_accepted(): void
    {
        [$feed] = $this->kenya();
        $poll = $this->poll($feed);
        $result = app(KopokopoConnectionService::class)->result($feed, $poll, $this->body($feed, $poll, [$this->transfer([
            'origination_time' => now()->subMinutes(10)->toIso8601String()])]), true);
        $this->assertSame('provider_poll_row_outside_window', $result['reason']);
        $data = json_decode($this->providerBody(), true);
        $data['event'] = $this->transfer();
        try {
            app(KopokopoReceiptParser::class)->webhook($data);
            $this->fail('Unregistered business webhook must require review');
        } catch (CollectionException $e) {
            $this->assertSame('provider_event_type_requires_review', $e->reason);
        }
        $this->assertSame(0, CollectionReceipt::count());
        $this->assertSame(1, CollectionProviderEvent::where('state', 'quarantined')->count());
    }
}
