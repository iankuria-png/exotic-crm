<?php

namespace Tests\Feature\Collections;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionDevice;
use App\Models\Collections\CollectionEvent;
use App\Models\Platform;
use App\Models\User;
use App\Services\Collections\CollectionEnrollmentService;
use App\Services\Collections\CollectionException;
use App\Services\Collections\CollectionIngestService;
use App\Services\Collections\CollectionParserRegistry;
use App\Services\Collections\CollectionPayerEvidenceService;
use App\Services\Collections\CollectionPrivacy;
use App\Services\Collections\CollectionReceiptService;
use App\Services\Collections\CollectionSimIdentityService;
use App\Services\Collections\CollectionWalletBalanceService;
use App\Services\Collections\RwMtnMomoParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Synthetic Rwanda MTN MoMo wallet layouts only; no private SMS. */
class RwandaMomoCaptureTest extends CollectionTestCase
{
    private function wallet(string $id = '32000000001', string $amount = '10000', string $name = 'Fixture PAYER', string $at = '2026-12-02 10:13:17', string $masked = '*********912'): string
    {
        return "You have received $amount RWF from $name ($masked) at $at. Balance: 21890 RWF. FT Id: $id. ET Id: -.";
    }

    private function rwanda(): array
    {
        $privacy = app(CollectionPrivacy::class);
        $account = CollectionAccount::create(['id' => (string) Str::uuid(), 'label' => 'Fixture RW wallet', 'country' => 'RW', 'provider_key' => 'mtn_momo_rw',
            'account_kind' => 'wallet', 'account_identifier' => 'rw-fixture', 'account_fingerprint' => $privacy->fingerprint('rw-fixture'),
            'currency' => 'RWF', 'timezone' => 'Africa/Kigali', 'ownership' => 'company', 'mode' => 'shadow', 'verified_at' => now()]);
        $device = CollectionDevice::create(['id' => (string) Str::uuid(), 'label' => 'Fixture RW phone', 'external_device_id' => 'rw-phone', 'key_id' => 'rw-key',
            'signing_secret' => str_repeat('r', 32), 'cutover_at' => now()->subDays(3), 'inbox_cursor' => 'rw-cursor', 'last_seen_at' => now(), 'acceptance' => ['country' => 'RW']]);
        DB::table('collection_sim_bindings')->insert(['device_id' => $device->id, 'account_id' => $account->id, 'sim_number' => 1,
            'recipient_fingerprint' => $privacy->fingerprint('250780000099'), 'iccid_fingerprint' => $privacy->fingerprint('rw-iccid'),
            'carrier_name' => 'MTN', 'valid_from' => now()->subDays(30)]);
        $market = Platform::factory()->create(['id' => 327, 'currency_code' => 'RWF', 'phone_prefix' => '250']);
        DB::table('collection_account_platforms')->insert(['account_id' => $account->id, 'platform_id' => $market->id, 'destination_snapshot' => json_encode(['fixture' => true]), 'valid_from' => now()->subDays(30)]);

        return [$account, $device, $market];
    }

    private function receive(CollectionDevice $device, string $body, string $id, ?string $at = null, string $sender = 'M-Money')
    {
        $event = app(CollectionIngestService::class)->accept($device, json_encode(['deviceId' => 'rw-phone', 'id' => $id, 'event' => 'sms:received', 'payload' => [
            'message' => $body, 'sender' => $sender, 'recipient' => '250780000099', 'simNumber' => 1, 'receivedAt' => $at ?? now()->toIso8601String()]], JSON_THROW_ON_ERROR));

        return app(CollectionReceiptService::class)->process($event['event_id']);
    }

    /** Provider-local (Kigali, UTC+2) clock string for a moment N minutes ago. */
    private function kigali(int $minutesAgo): string
    {
        return now()->subMinutes($minutesAgo)->startOfSecond()->setTimezone('Africa/Kigali')->format('Y-m-d H:i:s');
    }

    public function test_parser_reads_all_three_wallet_layouts_and_rejects_the_rest(): void
    {
        $p = app(RwMtnMomoParser::class);
        $current = $p->parse('M-Money', $this->wallet('32331415566', '10000', 'Fixture PAYER', '2026-12-02 10:13:17'));
        $this->assertSame(['credit', '32331415566', 1000000, 'RWF', null, '2026-12-02 08:13:17', 'wallet', 'rw-momo-name:FIXTURE PAYER|912'],
            [$current['kind'], $current['reference'], $current['principal_minor'], $current['currency'], $current['payer_phone'], $current['provider_at'], $current['family'], $current['payer_identity']]);
        $fee = $p->parse('M-Money', 'You have received 12000 RWF from Fixture PAYER (*********944) at 2026-12-02 10:09:27. Balance: 11940 RWF. Fee 60 RWF. FT Id: 32331345322. ET Id: -.');
        $this->assertSame(['credit', '32331345322', 1200000], [$fee['kind'], $fee['reference'], $fee['principal_minor']]);
        $note = $p->parse('M-Money', 'You have received 9000 RWF from Fixture PAYER (*********481) at 2026-11-23 08:31:48. Message from sender: for fixture profile. Balance:2034536 RWF. FT Id: 32122566915.');
        $this->assertSame(['credit', '32122566915', 'for fixture profile'], [$note['kind'], $note['reference'], $note['note']]);
        $txid = $p->parse('M-Money', '*161*TxId:23221935999*R*You have received 35000 RWF from Fixture PAYER (*********641) on your mobile money account at 2025-10-01 15:20:14. Message from sender: .Your new balance:58705 RWF.Thank you for using MTN MobileMoney.');
        $this->assertSame(['credit', '23221935999', 3500000, '2025-10-01 13:20:14', 'wallet_txid'], [$txid['kind'], $txid['reference'], $txid['principal_minor'], $txid['provider_at'], $txid['family']]);
        $old = $p->parse('M-Money', 'You have received 7000 RWF from Fixture PAYER (*********864) ) on your mobile money account at 2024-06-11 13:25:41. Message from sender: . Your new balance:3139475 RWF. Loyalty fee was 0 and loyalty reward was 0. Promotion was 0. Financial Transaction Id: 14329811841.');
        $this->assertSame(['credit', '14329811841', 700000, 'wallet_v0'], [$old['kind'], $old['reference'], $old['principal_minor'], $old['family']]);

        $details = $p->payerDetails('M-Money', 'You have received 9000 RWF from Fixture PAYER (*********481) at 2026-11-23 08:31:48. Message from sender: for fixture profile. Balance:2034536 RWF. FT Id: 32122566915.');
        $this->assertSame(['Fixture PAYER', null, 'for fixture profile'], [$details['name'], $details['phone'], $details['payer_reference']]);
        $this->assertSame(2189000, $p->balanceMinor($this->wallet()));
        $this->assertSame(5870500, $p->balanceMinor('*161*TxId:23221935999*R*You have received 35000 RWF from X Y (*********641) on your mobile money account at 2025-10-01 15:20:14. Message from sender: .Your new balance:58705 RWF.Thank you.'));

        $reversed = $p->parse('M-Money', '*143*R*The transaction from FIXTURE (250780000004) with 5000 RWF has been reversed at 2026-09-18 09:38:18. Your new balance is 1433895 RWF. .Thank you for using MTN MobileMoney.*EN#');
        $this->assertSame(['hold', null, 'reversal_completed', 500000, '250780000004'],
            [$reversed['kind'], $reversed['reference'], $reversed['reason'], $reversed['principal_minor'], $reversed['payer_phone']]);
        $request = $p->parse('M-Money', 'A reversal has been initiated for the transaction from FIXTURE (250780000005) with 28750 RWF. The amount will be reversed within 3 days.');
        $this->assertSame(['hold', 'reversal_or_hold', 2875000], [$request['kind'], $request['reason'], $request['principal_minor']]);

        $this->assertSame('outgoing_transfer', $p->parse('M-Money', '*165*S*10000 RWF transferred to FIXTURE (250780000006) from 31486052 at 2024-07-03 14:51:03 .Fee was: 100 RWF. New balance: 3129375 RWF.*EN#')['reason']);
        foreach (['Your account (FRI:250780000007/MM) has been set to passive state due to inactivity', 'Your account (FRI:250780000007/MM) has been reactivated.',
            "1) 2025-03-05 PAYMENT RWF 24000 Receiver: 36734853 Sender: 250780000008 Fee: RWF \n"] as $body) {
            $this->assertSame('unrecognized_layout', $p->parse('M-Money', $body)['reason']);
        }
        $this->assertSame('unrecognized_credit', $p->parse('M-Money', 'You have received 5000 RWF in a changed layout')['reason']);
        $this->assertSame('unrecognized_credit', $p->parse('M-Money', '*161*TxId:1*R*You have received 5000 RWF in a changed layout')['reason']);
        $this->assertSame('sender_not_supported', $p->parse('MoMo', $this->wallet())['reason']);

        $registry = app(CollectionParserRegistry::class);
        $this->assertSame('exotic-rw-v1', $registry->filterVersion('RW'));
        $this->assertSame('250780000001', $registry->phone('RW', '0780000001'));
        $this->assertSame('250720000001', $registry->anyPhone('+250 72 000 0001'));
        $this->assertSame('255700000001', $registry->anyPhone('0700000001'));
        $this->assertNull($registry->phone('RW', '0700000001'));
        // exoticrw.com (27) is the Rwanda primary; exoticrwanda.com (9) is its subsidiary, as TZ 6 → 2.
        $this->assertSame(9, config('collection.subsidiary_platforms.27'));
        $this->assertSame(config('subsidiary_trials.pairs.27'), config('collection.subsidiary_platforms.27'));
    }

    public function test_a_live_payment_becomes_one_receipt_with_a_name_and_suffix_identity(): void
    {
        [$account, $device] = $this->rwanda();
        $receipt = $this->receive($device, $this->wallet('32000000010', '18000', 'Fixture PAYER', $this->kigali(5)), 'rw-1', now()->subMinutes(5)->addSeconds(6)->toIso8601String());
        $this->assertSame([1800000, 'RWF', null, false, []], [$receipt->principal_minor, $receipt->currency, $receipt->payer_phone, $receipt->historical_only, $receipt->conflicts]);
        $this->assertTrue($receipt->provider_at->equalTo(now()->subMinutes(5)->startOfSecond()));
        $this->assertSame(app(CollectionPrivacy::class)->fingerprint('rw-momo-name:FIXTURE PAYER|912'), $receipt->payer_fingerprint);
        $this->assertSame(RwMtnMomoParser::VERSION, CollectionEvent::where('external_event_id', 'rw-1')->value('parse_version'));

        // A re-delivered copy of the same SMS merges into the same receipt.
        $again = $this->receive($device, $this->wallet('32000000010', '18000', 'Fixture PAYER', $this->kigali(5)), 'rw-1-dup', now()->subMinutes(5)->addSeconds(9)->toIso8601String());
        $this->assertSame([$receipt->id, []], [$again->id, $again->conflicts]);

        // Before the cutover the payment is history only.
        $old = $this->receive($device, $this->wallet('32000000011', '9000', 'Fixture PAYER', $this->kigali(60 * 24 * 5)), 'rw-2', now()->subDays(5)->toIso8601String());
        $this->assertTrue($old->historical_only);

        $balances = app(CollectionWalletBalanceService::class)->forReceipts(collect([$receipt->fresh()]));
        $this->assertSame('RWF', $balances[$receipt->id]['currency']);
        $evidence = app(CollectionPayerEvidenceService::class)->forReceipt($receipt->fresh());
        $this->assertSame('Fixture PAYER', $evidence['name']);
        $this->assertNull($account->fresh()->suspended_at);
    }

    public function test_reversals_and_outgoing_are_flagged_without_drift_but_layout_changes_suspend(): void
    {
        [$account, $device] = $this->rwanda();
        $this->assertNull($this->receive($device, '*165*S*10000 RWF transferred to FIXTURE (250780000006) from 31486052 at 2024-07-03 14:51:03 .Fee was: 100 RWF.*EN#', 'rw-out'));
        $this->assertSame('outgoing_transfer', CollectionEvent::where('external_event_id', 'rw-out')->value('quarantine_reason'));
        $this->assertNull($this->receive($device, '*143*R*The transaction from FIXTURE (250780000004) with 5000 RWF has been reversed at 2026-09-18 09:38:18. Your new balance is 1 RWF.*EN#', 'rw-rev'));
        $this->assertTrue(DB::table('collection_audit')->where('action', 'unmatched_reversal_flagged')->exists());
        $this->assertNull($this->receive($device, '45000000099 Confirmed. You have received Tsh35,000.00 from 255700000001 - X on 30/10/26 at 14:59.', 'rw-mpesa', null, 'M-PESA'));
        $this->assertSame('sender_not_supported', CollectionEvent::where('external_event_id', 'rw-mpesa')->value('quarantine_reason'));
        $this->assertNull($account->fresh()->suspended_at);

        $this->assertNull($this->receive($device, 'You have received 5000 RWF in a changed layout', 'rw-drift'));
        $this->assertSame('receiving_parser_drift', $account->fresh()->suspension_reason);
    }

    public function test_other_country_accounts_still_reject_mtn_rwanda_messages(): void
    {
        [, $device] = $this->inbox();
        $event = app(CollectionIngestService::class)->accept($device, $this->envelope($this->wallet(), 'tz-rw', ['sender' => 'M-Money']));
        $this->assertNull(app(CollectionReceiptService::class)->process($event['event_id']));
        $this->assertSame('sender_not_supported', CollectionEvent::find($event['event_id'])->quarantine_reason);
    }

    public function test_enrollment_accepts_rwanda_only_with_its_own_filter_and_number(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $market = Platform::factory()->create(['id' => 328, 'currency_code' => 'RWF']);
        $input = ['account_label' => 'RW', 'country' => 'RW', 'provider_key' => 'mtn_momo_rw', 'account_kind' => 'wallet', 'account_identifier' => 'rw-wallet',
            'currency' => 'RWF', 'timezone' => 'Africa/Kigali', 'ownership' => 'company', 'ownership_evidence_reference' => 'fixture', 'device_label' => 'RW phone',
            'external_device_id' => 'rw-enrol', 'signing_secret' => str_repeat('k', 32), 'inbox_cursor' => '1', 'sim_number' => 1, 'recipient' => '0780000001',
            'sim_identity_mode' => 'android_subscription_v1', 'android_subscription_id' => 6, 'filter_version' => 'exotic-rw-v1', 'carrier_name' => 'Safaricom',
            'apk_sha256' => str_repeat('a', 64), 'apk_version' => 'fixture-rw', 'platform_bindings' => [['platform_id' => $market->id, 'destination_snapshot' => ['fixture' => true]]]];
        foreach ([['filter_version' => 'exotic-ug-v1'], ['recipient' => '0770000001'], ['provider_key' => 'mtn_momopay_ug']] as $bad) {
            try {
                app(CollectionEnrollmentService::class)->enroll($admin, array_merge($input, $bad));
                $this->fail('Mismatched Rwanda enrollment accepted');
            } catch (CollectionException $e) {
                $this->assertSame('verified_enrollment_evidence_required', $e->reason);
            }
        }
        $result = app(CollectionEnrollmentService::class)->enroll($admin, $input);
        $device = CollectionDevice::findOrFail($result['device_id']);
        $this->assertSame('RW', $device->acceptance['country']);
        $this->assertSame('250780000001', app(CollectionSimIdentityService::class)->recipient($device, '+250 78 000 0001'));
        $this->assertSame('shadow', $result['mode']);
    }
}
