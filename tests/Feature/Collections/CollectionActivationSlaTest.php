<?php

namespace Tests\Feature\Collections;

use App\Models\Collections\CollectionAllocation;
use App\Models\Collections\CollectionBenefitEffect;
use App\Models\Collections\CollectionReceipt;
use App\Models\Collections\CollectionSalesSession;
use App\Models\Deal;
use App\Models\Payment;
use App\Models\Platform;
use App\Models\TimelineEvent;
use App\Models\User;
use App\Services\Collections\CollectionActivationSlaService;
use App\Services\Collections\CollectionReceiptStatusService;
use App\Services\SubscriptionActivationAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class CollectionActivationSlaTest extends CollectionWorkflowTestCase
{
    private array $fixture;

    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fixture = $this->purchase(false);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-30 12:00:00', 'UTC'));
        config(['collection.workspace_enabled' => true]);
        Sanctum::actingAs($this->fixture[4]);
    }

    private function receipt(array $values = []): CollectionReceipt
    {
        $reference = 'SLAFIXTURE'.(++$this->sequence);

        return CollectionReceipt::create($values + ['account_id' => $this->fixture[0]->id, 'reference_raw' => $reference, 'reference_norm' => $reference,
            'principal_minor' => 3500000, 'currency' => 'TZS', 'historical_only' => false, 'provider_at' => now()->subHour(),
            'first_received_at' => now()->subHour(), 'enrichment_deadline' => now(), 'conflicts' => []]);
    }

    private function activation(CollectionReceipt $r, int $seconds = 60, string $kind = 'automatic', array $effect = []): CollectionAllocation
    {
        $a = CollectionAllocation::create(['id' => (string) Str::uuid(), 'receipt_id' => $r->id, 'intent_id' => $this->fixture[3]->id,
            'intent_version' => 1, 'purchase_snapshot' => [], 'decision_source' => $kind === 'automatic' ? 'automatic' : 'staff', 'state' => 'confirmed']);
        CollectionBenefitEffect::create($effect + ['id' => (string) Str::uuid(), 'parent_operation_id' => (string) Str::uuid(), 'allocation_id' => $a->id,
            'effect_kind' => 'primary_paid', 'platform_id' => $this->fixture[2]->platform_id, 'client_id' => $this->fixture[2]->id,
            'wp_post_id' => 77, 'wp_user_id' => 55, 'before_state' => [], 'contribution' => [], 'target_state' => [],
            'state' => 'succeeded', 'verified_at' => $r->provider_at->copy()->addSeconds($seconds)]);
        if ($kind === 'staff') {
            DB::table('collection_audit')->insert(['receipt_id' => $r->id, 'account_id' => $r->account_id, 'actor_id' => $this->fixture[4]->id,
                'action' => 'collection_allocation_reserved', 'context' => '{}', 'created_at' => now()]);
        }

        return $a;
    }

    private function recorded(CollectionReceipt $r, ?string $execution = null, bool $snapshot = false): Payment
    {
        $c = $this->fixture[2];
        $p = Payment::withoutEvents(fn () => Payment::factory()->create(['client_id' => $c->id, 'platform_id' => $c->platform_id,
            'product_id' => $this->fixture[5]->product_id, 'currency' => 'TZS', 'amount' => '35000.00', 'status' => 'completed', 'record_classification' => 'live', 'provider_environment' => 'live',
            'payment_data' => [], 'reference_root' => $r->reference_norm, 'transaction_reference' => $r->reference_norm, 'reference_number' => $r->reference_norm]));
        $d = Deal::withoutEvents(fn () => Deal::factory()->create(['client_id' => $c->id, 'platform_id' => $c->platform_id,
            'product_id' => $this->fixture[5]->product_id, 'payment_id' => $p->id, 'status' => 'active', 'activated_at' => $r->provider_at->copy()->addSeconds(90), 'expires_at' => now()->addDays(7)]));
        DB::table('payments')->where('id', $p->id)->update(['deal_id' => $d->id]);
        if ($snapshot) {
            TimelineEvent::create(['platform_id' => $c->platform_id, 'entity_type' => 'deal', 'entity_id' => $d->id,
                'event_type' => SubscriptionActivationAuditService::EVENT, 'content' => ['payment_id' => $p->id, 'execution' => $execution,
                    'activated_at' => $r->provider_at->copy()->addSeconds(90)->toIso8601String()], 'created_at' => now()]);
        }

        return $p->fresh();
    }

    public function test_full_cohort_spans_pages_and_chunks_with_precise_target_and_waiting_counts(): void
    {
        for ($i = 0; $i < 130; $i++) {
            $this->activation($this->receipt());
        }
        $this->activation($this->receipt(), 120, 'staff');
        $this->activation($this->receipt(), 300, 'unknown');
        $this->receipt(['provider_at' => now()->subMinutes(10)]);
        $this->receipt(['provider_at' => now()->subSeconds(120)]);
        $this->getJson('/api/crm/collections/activation-sla?period=today&page=2&state=needs_action&search=nothing')->assertOk()
            ->assertJsonPath('summary.captured', 134)->assertJsonPath('summary.activated', 132)->assertJsonPath('summary.within_target', 131)
            ->assertJsonPath('summary.over_target', 1)->assertJsonPath('summary.median_seconds', 60)->assertJsonPath('summary.max_seconds', 300)
            ->assertJsonPath('summary.waiting', 2)->assertJsonPath('summary.waiting_overdue', 1)->assertJsonPath('summary.oldest_waiting_seconds', 600)
            ->assertJsonPath('groups.automatic.activated', 130)->assertJsonPath('groups.staff.activated', 1)->assertJsonPath('groups.unknown.activated', 1)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('deals', 0);
    }

    public function test_eat_day_week_month_and_inclusive_custom_date_boundaries(): void
    {
        foreach (['2026-11-29 20:59:59', '2026-11-29 21:00:00', '2026-10-31 20:59:59', '2026-10-31 21:00:00'] as $time) {
            $this->receipt(['provider_at' => $time]);
        }
        foreach (['today' => 1, 'week' => 1, 'month' => 3] as $period => $count) {
            $this->getJson('/api/crm/collections/activation-sla?period='.$period)->assertOk()->assertJsonPath('summary.captured', $count);
        }
        $this->getJson('/api/crm/collections/activation-sla?period=custom&date_from=2026-11-01&date_to=2026-11-29')->assertOk()
            ->assertJsonPath('summary.captured', 2)->assertJsonPath('window.from', '2026-11-01T00:00:00+03:00')->assertJsonPath('window.to', '2026-11-30T00:00:00+03:00');
        $this->getJson('/api/crm/collections/activation-sla?period=custom&date_from=2026-11-30&date_to=2026-11-30')->assertOk()
            ->assertJsonPath('window.to', '2026-11-30T15:00:00+03:00');
    }

    public function test_exclusions_and_phone_fallback_are_explicit_and_never_count_as_passes(): void
    {
        $this->receipt(['historical_only' => true]);
        $this->receipt(['funds_state' => 'reversed']);
        $this->receipt(['conflicts' => ['amount']]);
        $this->receipt(['provider_at' => null, 'first_received_at' => null, 'created_at' => now()->subHour()]);
        $this->activation($this->receipt(), -10);
        $this->activation($this->receipt(['provider_at' => now()->subSeconds(10)]), 60);
        $this->activation($this->receipt(), 60, 'automatic', ['verified_at' => null]);
        $this->receipt(['provider_at' => null, 'first_received_at' => now()->subMinutes(5)]);
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.captured', 8)
            ->assertJsonPath('summary.activated', 0)->assertJsonPath('summary.within_target_percent', null)
            ->assertJsonPath('summary.waiting', 1)->assertJsonPath('summary.waiting_overdue', 1)
            ->assertJsonPath('coverage.excluded.historical', 1)->assertJsonPath('coverage.excluded.funds_not_available', 1)
            ->assertJsonPath('coverage.excluded.conflicting_evidence', 1)->assertJsonPath('coverage.excluded.missing_payment_time', 1)
            ->assertJsonPath('coverage.excluded.invalid_timing', 2)->assertJsonPath('coverage.excluded.missing_activation_time', 1)
            ->assertJsonPath('coverage.timing_basis.phone_arrival', 1);
    }

    public function test_partial_sale_waits_and_confirmed_sale_requires_confirmed_time(): void
    {
        foreach (['partial', 'confirmed', 'confirmed'] as $i => $state) {
            $r = $this->receipt();
            CollectionSalesSession::create(['id' => (string) Str::uuid(), 'receipt_id' => $r->id, 'account_id' => $r->account_id,
                'platform_id' => $this->fixture[2]->platform_id, 'actor_id' => $this->fixture[4]->id, 'receipt_version' => 1,
                'currency' => 'TZS', 'principal_minor' => 3500000, 'allocated_minor' => 3500000, 'state' => $state,
                'confirmed_at' => $i === 1 ? $r->provider_at->copy()->addSeconds(121) : null]);
        }
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.waiting', 1)
            ->assertJsonPath('summary.activated', 1)->assertJsonPath('summary.over_target', 1)->assertJsonPath('groups.staff.activated', 1)
            ->assertJsonPath('coverage.excluded.missing_activation_time', 1);
    }

    public function test_recorded_payments_are_batched_and_missing_execution_remains_unknown(): void
    {
        $this->recorded($this->receipt(), 'unexpected', true);
        $this->recorded($this->receipt(), 'automatic', true);
        $this->recorded($this->receipt(), 'staff', true);
        $this->recorded($this->receipt());
        DB::enableQueryLog();
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.activated', 4)
            ->assertJsonPath('groups.unknown.activated', 2)->assertJsonPath('groups.staff.activated', 1)->assertJsonPath('groups.automatic.activated', 1);
        $small = count(DB::getQueryLog());
        DB::disableQueryLog();
        for ($i = 0; $i < 40; $i++) {
            $this->recorded($this->receipt());
        }
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.activated', 44)->assertJsonPath('groups.unknown.activated', 42);
        $large = count(DB::getQueryLog());
        DB::disableQueryLog();
        $this->assertLessThanOrEqual($small + 2, $large, 'Legacy recorded payments must not add per-payment queries.');
    }

    public function test_wrong_deal_or_platform_snapshot_cannot_supply_activation_evidence(): void
    {
        $r = $this->receipt();
        $p = $this->recorded($r, 'automatic', true);
        TimelineEvent::where('event_type', SubscriptionActivationAuditService::EVENT)->update(['platform_id' => Platform::factory()->create()->id]);
        Deal::whereKey($p->deal_id)->update(['payment_id' => null]);
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.activated', 0)
            ->assertJsonPath('summary.waiting', 0)->assertJsonPath('coverage.excluded.missing_activation_time', 1);
    }

    public function test_saturated_reference_lookup_is_unknown_instead_of_waiting(): void
    {
        $r = $this->receipt();
        $this->mock(CollectionReceiptStatusService::class, function ($mock) use ($r) {
            $mock->shouldReceive('forReceipts')->once()->andReturn([$r->id => ['state' => 'conflict', 'complete' => false, 'matches' => []]]);
        });
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.waiting', 0)
            ->assertJsonPath('coverage.excluded.incomplete_reference_lookup', 1);
    }

    public function test_permissions_market_isolation_and_disabled_workspace(): void
    {
        $this->receipt();
        $other = Platform::factory()->create();
        $sales = User::factory()->create(['role' => 'sales', 'assigned_market_ids' => [$this->fixture[2]->platform_id], 'status' => 'active']);
        Sanctum::actingAs($sales);
        $this->getJson('/api/crm/collections/activation-sla?platform_id='.$this->fixture[2]->platform_id)->assertOk()->assertJsonPath('summary.captured', 1);
        $this->getJson('/api/crm/collections/activation-sla?platform_id='.$other->id)->assertForbidden();
        DB::table('collection_account_platforms')->insert(['account_id' => $this->fixture[0]->id, 'platform_id' => $other->id, 'destination_snapshot' => '{}', 'valid_from' => now()]);
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.captured', 0);
        Sanctum::actingAs(User::factory()->create(['role' => 'marketing']));
        $this->getJson('/api/crm/collections/activation-sla')->assertForbidden();
        Sanctum::actingAs($this->fixture[4]);
        config(['collection.workspace_enabled' => false]);
        $this->getJson('/api/crm/collections/activation-sla')->assertNotFound();
    }

    public function test_receipt_watermark_excludes_concurrent_arrivals(): void
    {
        $first = $this->receipt();
        $inserted = false;
        DB::listen(function ($query) use (&$inserted) {
            if (! $inserted && str_contains($query->sql, 'count(*) as aggregate') && str_contains($query->sql, 'collection_receipts')) {
                $inserted = true;
                $this->receipt();
            }
        });
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.captured', 1)
            ->assertJsonPath('summary.waiting', 1)->assertJsonPath('receipt_id_watermark', $first->id);
        $this->assertTrue($inserted);
        $this->assertDatabaseCount('collection_receipts', 2);
    }

    public function test_oversized_cohort_fails_instead_of_returning_partial_metrics(): void
    {
        $template = $this->receipt()->getAttributes();
        unset($template['id']);
        for ($offset = 0; $offset < CollectionActivationSlaService::MAX_RECEIPTS; $offset += 500) {
            $rows = [];
            for ($i = $offset; $i < $offset + 500; $i++) {
                $rows[] = array_replace($template, ['reference_norm' => 'VOLUME'.$i, 'reference_raw' => 'VOLUME'.$i]);
            }
            DB::table('collection_receipts')->insert($rows);
        }
        $this->getJson('/api/crm/collections/activation-sla')->assertUnprocessable()->assertJsonMissingPath('summary')
            ->assertJsonValidationErrors('period');
    }

    public function test_missing_amount_and_actual_reference_saturation_remain_excluded(): void
    {
        $this->receipt(['principal_minor' => null]);
        $r = $this->receipt();
        $p = $this->recorded($r);
        $template = $p->getAttributes();
        unset($template['id']);
        $rows = [];
        for ($i = 0; $i < 625; $i++) {
            $rows[] = array_replace($template, ['transaction_uuid' => (string) Str::uuid()]);
        }
        foreach (array_chunk($rows, 50) as $chunk) {
            DB::table('payments')->insert($chunk);
        }
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.waiting', 0)
            ->assertJsonPath('summary.activated', 0)->assertJsonPath('coverage.excluded.incomplete_reference_lookup', 2);
        // Saturation is conservative across the batch. Without it, missing money evidence has its own reason.
        DB::table('payments')->where('id', '!=', $p->id)->delete();
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('coverage.excluded.incomplete_payment_evidence', 1);
    }

    public function test_invalid_future_custom_ranges_and_empty_period_are_clear(): void
    {
        foreach (['period=custom', 'period=custom&date_from=2026-11-30&date_to=2026-11-29', 'period=custom&date_from=2026-12-01&date_to=2026-12-02', 'period=wrong', 'platform_id=-1'] as $input) {
            $this->getJson('/api/crm/collections/activation-sla?'.$input)->assertUnprocessable();
        }
        $this->getJson('/api/crm/collections/activation-sla')->assertOk()->assertJsonPath('summary.captured', 0)
            ->assertJsonPath('summary.median_seconds', null)->assertJsonPath('summary.within_target_percent', null)->assertJsonPath('summary.oldest_waiting_seconds', null);
    }
}
