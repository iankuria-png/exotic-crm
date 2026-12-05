<?php

namespace Tests\Feature\Ewms;

use App\Models\Payment;
use App\Models\User;
use App\Services\Ewms\EwmsKpiAccess;
use App\Services\Ewms\PaymentConfirmationEvidence;
use App\Services\PaymentMatchingService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;

class EwmsKpiV2ContractTest extends EwmsKpiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->v2Migration()->up();
        config(['ewms.v2_enabled' => true]);
    }

    public function test_records_and_refresh_include_only_the_stable_confirmation_id(): void
    {
        $actor = User::create(['name' => 'Before rename', 'email' => 'staff@example.test', 'password' => bcrypt('fixture-only'), 'role' => 'sales', 'status' => 'active']);
        $paymentId = $this->payment(['user_id' => 1001, 'phone' => 'PRIVATE-PHONE']);
        $other = $this->payment(['platform_id' => 2]);
        $legacy = $this->payment(['user_id' => 990, 'status' => 'failed']);
        $this->recordConfirmation($paymentId, $actor->id);
        $this->recordConfirmation($paymentId, $actor->id + 1);
        $actor->update(['name' => 'After rename', 'status' => 'inactive']);
        $token = $this->token();

        $response = $this->v2($token, ['platform_ids' => [1], 'payment_ids' => [$paymentId, $legacy, $other]])
            ->assertOk()->assertJsonPath('meta.contract', EwmsKpiAccess::V2_CONTRACT)
            ->assertJsonPath('meta.attribution_basis', EwmsKpiAccess::V2_ATTRIBUTION_BASIS)
            ->assertJsonPath('meta.returned_count', 2)->assertJsonPath('meta.missing_payment_ids', [$other])
            ->assertJsonPath('data.1.confirmed_by_crm_user_id', null)->assertJsonPath('data.1.reportable_success', false)
            ->assertDontSee('PRIVATE-PHONE')->assertDontSee('After rename')->assertDontSee('staff@example.test');
        $this->assertSame([
            'payment_id' => $paymentId, 'platform_id' => 1, 'recorded_at' => '2026-11-14T10:00:00Z',
            'recorded_on' => '2026-11-14', 'currency' => 'KES', 'candidate_amount' => '125.50', 'reportable_success' => true,
            'payment_status' => 'completed', 'reference' => 'EWMS-SYNTHETIC-REFERENCE', 'confirmed_by_crm_user_id' => $actor->id,
        ], $response->json('data.0'));
        $this->assertSame('After rename', app(PaymentConfirmationEvidence::class)->forDiagnostics(Payment::findOrFail($paymentId))['actor']['name']);

        $this->v2($token, ['platform_ids' => [1], 'from' => '2026-11-14', 'to' => '2026-11-14', 'limit' => 1])
            ->assertOk()->assertJsonPath('meta.truncated', true)->assertJsonPath('meta.returned_count', 1)
            ->assertJsonPath('meta.missing_payment_ids', []);
        $this->evidence($token)->assertOk()->assertJsonPath('meta.contract', EwmsKpiAccess::CONTRACT)
            ->assertJsonMissingPath('data.0.confirmed_by_crm_user_id')->assertJsonMissingPath('meta.attribution_basis');
        $audit = json_decode(DB::table('audit_log')->orderBy('id')->value('after_state'), true);
        $this->assertSame('payment_ids', $audit['mode']);
        $this->assertSame(EwmsKpiAccess::V2_ATTRIBUTION_BASIS, $audit['attribution_basis']);
        $this->assertSame(2, $audit['returned_count']);
        $this->assertArrayNotHasKey('reference', $audit);
    }

    public function test_complete_summary_retains_nulls_and_reconciles_to_v1(): void
    {
        $first = $this->payment(['amount' => '10.10']);
        $second = $this->payment(['amount' => '20.20']);
        $this->payment(['amount' => '30.30', 'status' => 'failed']);
        $this->payment(['amount' => '70.70', 'purpose' => 'wallet_topup']);
        $drifted = $this->payment(['amount' => '40.40']);
        $this->recordConfirmation($first, 11);
        $this->recordConfirmation($second, 12);
        $this->recordConfirmation($drifted, 13);
        DB::table('payments')->where('id', $drifted)->update(['platform_id' => 2]);
        $this->assertNull(app(PaymentConfirmationEvidence::class)->forDiagnostics(Payment::findOrFail($drifted)));
        $token = $this->token();
        $input = ['platform_ids' => [1, 2], 'from' => '2026-11-14', 'to' => '2026-11-14'];

        $v2 = $this->v2($token, $input, true)->assertOk()->assertJsonPath('meta.complete', true)->json('data');
        $v1 = $this->evidence($token, $input, true)->assertOk()->json('data');
        $this->assertSame([null, 11, 12, null], array_column($v2, 'confirmed_by_crm_user_id'));
        $this->assertSame(['30.30', '10.10', '20.20', '40.40'], array_column($v2, 'candidate_amount'));
        $this->assertSame(array_sum(array_column($v1, 'reportable_count')), array_sum(array_column($v2, 'reportable_count')));
        $this->assertEqualsWithDelta(array_sum(array_column($v1, 'candidate_amount')), array_sum(array_column($v2, 'candidate_amount')), 0.00001);
        $this->assertSame('30.30', $v2[0]['failed_amount']);
        $this->assertSame(EwmsKpiAccess::V2_CONTRACT, json_decode(DB::table('audit_log')->orderBy('id')->value('after_state'), true)['contract']);
    }

    public function test_denied_reads_audit_auth_scope_validation_and_rate_limit(): void
    {
        $token = $this->token();
        $this->v2(null)->assertUnauthorized();
        $this->v2($this->token([EwmsKpiAccess::ABILITY, 'another:scope']))->assertForbidden();
        $this->v2($token, ['platform_ids' => [3], 'payment_ids' => [1]])->assertForbidden();
        $this->v2($token, ['platform_ids' => [1], 'raw_payload' => 'PRIVATE-INPUT'])->assertUnprocessable();
        config(['ewms.v2_enabled' => false]);
        $this->v2($token)->assertStatus(503)->assertJsonPath('code', 'ewms_v2_disabled');
        $this->evidence($token)->assertOk();
        config(['ewms.v2_enabled' => true]);
        for ($i = 0; $i < 27; $i++) {
            $this->v2($token)->assertOk();
        }
        $this->v2($token)->assertStatus(429)->assertHeader('Retry-After');

        $audit = DB::table('ewms_v2_denied_reads')->orderBy('id')->get();
        $this->assertSame([401, 403, 403, 422, 503, 429], $audit->pluck('status')->map(fn ($code) => (int) $code)->all());
        $this->assertNotEmpty($audit->first()->request_id);
        $this->assertStringNotContainsString('PRIVATE-INPUT', $audit->toJson());
        $this->assertStringNotContainsString($token, $audit->toJson());
    }

    public function test_first_new_staff_match_is_captured_and_legacy_rematches_stay_unknown(): void
    {
        Schema::create('clients', fn (Blueprint $table) => [$table->id(), $table->unsignedBigInteger('platform_id')]);
        DB::table('clients')->insert(['id' => 1, 'platform_id' => 1]);
        Schema::table('payments', function (Blueprint $table): void {
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->unsignedBigInteger('client_id')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('updated_at')->nullable();
            $table->string('match_confidence')->nullable();
            $table->string('reconciliation_confidence')->nullable();
        });
        $new = $this->payment(['purpose' => 'other']);
        $legacy = $this->payment(['purpose' => 'other', 'confirmed_by' => 19, 'confirmed_at' => '2026-11-14 10:00:00']);
        $matching = app(PaymentMatchingService::class);
        Payment::withoutEvents(function () use ($matching, $new, $legacy): void {
            $matching->confirmMatch(Payment::findOrFail($new), 1, 21);
            $matching->confirmMatch(Payment::findOrFail($new), 1, 22);
            $matching->confirmMatch(Payment::findOrFail($legacy), 1, 22);
        });

        $this->v2($this->token(), ['platform_ids' => [1], 'payment_ids' => [$new, $legacy]])
            ->assertOk()->assertJsonPath('data.0.confirmed_by_crm_user_id', 21)
            ->assertJsonPath('data.1.confirmed_by_crm_user_id', null);
        $this->assertEquals(22, DB::table('payments')->where('id', $new)->value('confirmed_by'));
        $this->assertSame(1, DB::table(PaymentConfirmationEvidence::TABLE)->count());
    }

    public function test_capture_rolls_back_and_populated_evidence_survives_migration_rollback(): void
    {
        $payment = $this->payment();
        try {
            DB::transaction(function () use ($payment): void {
                $this->recordConfirmation($payment, 5);
                throw new RuntimeException('fixture payment rollback');
            });
        } catch (RuntimeException $exception) {
            $this->assertSame('fixture payment rollback', $exception->getMessage());
        }
        $this->assertSame(0, DB::table(PaymentConfirmationEvidence::TABLE)->count());
        $this->recordConfirmation($this->payment(['status' => 'failed']), 5);
        $this->recordConfirmation($this->payment(['payment_data' => '{"test_mode":true}']), 5);
        $this->assertSame(0, DB::table(PaymentConfirmationEvidence::TABLE)->count());
        $this->recordConfirmation($payment, 5);
        $this->expectExceptionMessage('retain its confirmation and denial evidence');
        $this->v2Migration()->down();
    }

    public function test_unavailable_capture_storage_keeps_v1_available_and_fails_v2_closed(): void
    {
        Schema::drop(PaymentConfirmationEvidence::TABLE);
        $payment = $this->payment();
        $this->recordConfirmation($payment, 7);
        $token = $this->token();
        $this->v2($token)->assertStatus(503)->assertJsonPath('code', 'ewms_evidence_unavailable')->assertJsonMissingPath('data');
        $this->evidence($token)->assertOk()->assertJsonCount(1, 'data');
    }

    private function v2(?string $token, array $input = [], bool $summary = false): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/'.($summary ? EwmsKpiAccess::V2_SUMMARY_PATH : EwmsKpiAccess::V2_RECORDS_PATH),
            $input ?: ['platform_ids' => [1], 'from' => '2026-11-14', 'to' => '2026-11-14'], $token === null ? [] : ['Authorization' => 'Bearer '.$token]);
    }

    private function recordConfirmation(int $paymentId, int $actorId): void
    {
        app(PaymentConfirmationEvidence::class)->record(Payment::findOrFail($paymentId), $actorId, PaymentConfirmationEvidence::STAFF_MATCH);
    }

    private function v2Migration(): object
    {
        return require database_path('migrations/2026_12_05_150000_create_ewms_confirmation_evidence.php');
    }
}
