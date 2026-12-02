<?php

namespace Tests\Feature\Collections;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionReceivingIncident as Incident;
use App\Models\User;
use App\Services\Collections\CollectionApprovalService;
use App\Services\Collections\CollectionDeviceHealthService;
use App\Services\Collections\CollectionException;
use App\Services\Collections\CollectionGate;
use App\Services\Collections\CollectionIngestService;
use App\Services\Collections\CollectionManualRecoveryContext as Context;
use App\Services\Collections\CollectionReceiptService;
use App\Services\Collections\CollectionReceivingRecoveryService as Recovery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

class CollectionReceivingRecoveryTest extends CollectionWorkflowTestCase
{
    protected $dropViews = true;

    private function recoveryFixture(): array
    {
        config(['collection.receiving_recovery_enabled' => true, 'collection.workspace_enabled' => true]);
        [$a, $d, $client, $intent, $admin] = $this->purchase();
        $a->update(['policy' => array_merge($a->policy, ['automation_enabled' => false])]);
        $d->update(['acceptance' => array_merge($d->acceptance, ['sim_identity_mode' => 'android_subscription_v1', 'android_subscription_ids' => ['1' => 9]])]);
        Sanctum::actingAs($admin);

        return [$a, $d, $client, $intent, $admin];
    }

    private function ping($d, array $extra = []): void
    {
        $this->travel(30)->seconds();
        $this->captureCheckIn($d, array_merge(['formatDrift' => false, 'simBindings' => [['simNumber' => 1, 'subscriptionId' => 9, 'carrierName' => 'Vodacom', 'phoneNumber' => null]]], $extra));
    }

    private function continuation($a, $d, $admin): Incident
    {
        for ($n = 0; $n < 3; $n++) {
            $this->ping($d, ['formatDrift' => true]);
        }
        $row = app(Recovery::class)->active($a->id)->first();
        $preview = app(Recovery::class)->preview($admin, $row->id, $row->revision, 'manual_24h');
        $this->assertTrue($preview['eligible'], json_encode($preview));
        app(Recovery::class)->recover($admin, $row->id, $this->input($preview));

        return $row->fresh();
    }

    private function input(array $preview): array
    {
        return ['mode' => $preview['mode'], 'expected_revision' => $preview['expected_revision'], 'expected_revision_set' => $preview['expected_revision_set'],
            'note' => 'Reviewed capture limitation; staff will validate each receipt.', 'idempotency_key' => (string) Str::uuid()];
    }

    private function receipt($d)
    {
        $event = app(CollectionIngestService::class)->accept($d, $this->envelope($this->credit(), (string) Str::uuid(),
            ['subscriptionId' => 9, 'carrierName' => 'Vodacom', 'recipientSource' => 'enrollment', 'measuredRecipient' => null]));

        return app(CollectionReceiptService::class)->process($event['event_id']);
    }

    public function test_repeated_signal_keeps_first_time_and_dismissal_but_rearmed_signal_returns(): void
    {
        [$a, $d, , , $admin] = $this->recoveryFixture();
        $this->ping($d, ['formatDrift' => true]);
        $row = app(Recovery::class)->active($a->id)->first();
        $first = $a->fresh()->suspended_at->toIso8601String();
        $health = app(CollectionDeviceHealthService::class)->forActor($admin);
        $notice = $health['devices'][0]['incidents'][0];
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/dismiss',
            ['expected_revision' => 1, 'expected_notice_key' => $notice['notice_key'], 'health_state' => $notice['health_state']])->assertOk();
        $this->ping($d, ['formatDrift' => true]);
        $this->assertSame($first, $a->fresh()->suspended_at->toIso8601String());
        $this->assertSame(1, $row->fresh()->revision);
        $this->getJson('/api/crm/collections/device-health')->assertJsonPath('devices.0.incidents.0.dismissed', true);
        $this->ping($d);
        $this->ping($d, ['formatDrift' => true]);
        $this->assertSame(2, $row->fresh()->revision);
        $this->getJson('/api/crm/collections/device-health')->assertJsonPath('devices.0.incidents.0.dismissed', false);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_empty_inventory_is_temporary_but_present_changed_identity_stays_blocking(): void
    {
        [$a, $d] = $this->recoveryFixture();
        $this->ping($d, ['simVerified' => false, 'simBindings' => []]);
        $this->assertNull($a->fresh()->suspended_at);
        $this->assertFalse(app(CollectionDeviceHealthService::class)->accountReady($a->id));
        $this->ping($d);
        $this->assertTrue(app(CollectionDeviceHealthService::class)->accountReady($a->id));
        $this->assertCount(0, app(Recovery::class)->active($a->id));
        $this->ping($d, ['simBindings' => [['simNumber' => 1, 'subscriptionId' => 10, 'carrierName' => 'Vodacom']]]);
        $this->assertSame('sim_inventory_changed', $a->fresh()->suspension_reason);
        $this->ping($d);
        $this->assertNotNull($a->fresh()->suspended_at, 'A clean ping cannot silently clear a changed-SIM incident.');
    }

    public function test_restored_sim_requires_three_distinct_clean_observations_and_a_manager_confirmation(): void
    {
        [$a, $d, , , $admin] = $this->recoveryFixture();
        $this->ping($d, ['simBindings' => [['simNumber' => 1, 'subscriptionId' => 10, 'carrierName' => 'Vodacom']]]);
        $row = app(Recovery::class)->active($a->id)->first();
        $this->ping($d);
        $this->assertFalse(app(Recovery::class)->preview($admin, $row->id, 1, 'resume')['eligible']);
        $this->ping($d);
        $this->ping($d);
        $preview = app(Recovery::class)->preview($admin, $row->id, 1, 'resume');
        $this->assertTrue($preview['eligible']);
        $input = $this->input($preview);
        $result = $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/recover', $input)->assertOk()->assertJsonPath('result', 'resumed')->json();
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/recover', $input)->assertOk()->assertExactJson($result);
        $this->assertNull($a->fresh()->suspended_at);
        $this->assertFalse($a->fresh()->policy['automation_enabled']);
        $this->assertDatabaseCount('collection_allocations', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_manual_continuation_leaves_capture_and_automatic_blocked_and_requires_fresh_staff_operation(): void
    {
        [$a, $d, $client, $intent, $admin] = $this->recoveryFixture();
        $row = $this->continuation($a, $d, $admin);
        $receipt = $this->receipt($d);
        $this->assertNotNull($a->fresh()->suspended_at);
        $this->assertFalse(app(CollectionDeviceHealthService::class)->accountReady($a->id));
        $this->getJson('/api/crm/collections/device-health')->assertOk()->assertJsonPath('devices.0.manual_processing_available', true)->assertJsonPath('devices.0.capture_ready', false);
        try {
            app(CollectionGate::class)->assertFunds($receipt);
            $this->fail('A context-free queued operation must remain blocked.');
        } catch (CollectionException $e) {
            $this->assertSame('receiving_account_not_ready', $e->reason);
        }
        $allocation = app(CollectionApprovalService::class)->reserve($receipt->id, $intent->id, $receipt->version, $admin, false);
        $context = Context::forAllocation($allocation);
        $this->assertNotNull($context);
        app(CollectionGate::class)->assertFunds($receipt, $context);
        app(CollectionGate::class)->assertWrites($a, [$client->platform_id], false, false, $allocation->id, $context);
        $allocation->increment('version');
        $this->assertTrue($context->allows($a, $receipt), 'An operation keeps its authority across its own internal state progress.');
        $allocation->update(['decision_source' => 'automatic']);
        $this->assertNull(Context::forAllocation($allocation));
        $this->assertFalse($context->allows($a, $receipt));
        $allocation->update(['decision_source' => 'staff']);
        $this->assertTrue($context->allows($a, $receipt));
        $row->update(['manual_until' => now()->subSecond()]);
        $this->assertFalse($context->allows($a, $receipt));
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_new_finance_or_parser_block_invalidates_manual_permission_and_cannot_be_overwritten(): void
    {
        [$a, $d, , , $admin] = $this->recoveryFixture();
        $this->continuation($a, $d, $admin);
        $this->assertNotNull(app(Recovery::class)->manualPermit($a));
        app(Recovery::class)->signal($a, 'finance_reversal_recorded');
        $this->ping($d, ['formatDrift' => true]);
        $this->assertSame('finance_reversal_recorded', $a->fresh()->suspension_reason);
        $this->assertNull(app(Recovery::class)->manualPermit($a));
        $this->assertCount(2, app(Recovery::class)->active($a->id));
        $row = app(Recovery::class)->active($a->id)->first();
        $this->assertFalse(app(Recovery::class)->preview($admin, $row->id, $row->revision, 'manual_24h')['eligible']);
    }

    public function test_recovery_refuses_enabled_automation_and_new_revision_since_preview(): void
    {
        [$a, $d, , , $admin] = $this->recoveryFixture();
        for ($i = 0; $i < 3; $i++) {
            $this->ping($d, ['formatDrift' => true]);
        }
        $row = app(Recovery::class)->active($a->id)->first();
        $preview = app(Recovery::class)->preview($admin, $row->id, 1, 'manual_24h');
        $a->update(['policy' => array_merge($a->policy, ['automation_enabled' => true])]);
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/recover', $this->input($preview))->assertStatus(422)->assertJsonPath('reason', 'automation_must_be_paused');
        $a->update(['policy' => array_merge($a->policy, ['automation_enabled' => false])]);
        $this->ping($d);
        $this->ping($d, ['formatDrift' => true]);
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/recover', $this->input($preview))->assertStatus(409);
    }

    public function test_dismissal_is_personal_and_sales_cannot_recover_or_read_another_market(): void
    {
        [$a, $d, $client, , $admin] = $this->recoveryFixture();
        $this->ping($d, ['formatDrift' => true]);
        $row = app(Recovery::class)->active($a->id)->first();
        $sales = User::factory()->create(['role' => 'sales', 'status' => 'active', 'assigned_market_ids' => [$client->platform_id]]);
        Sanctum::actingAs($sales);
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/recovery-preview', ['expected_revision' => 1, 'mode' => 'manual_24h'])->assertForbidden();
        $notice = $this->getJson('/api/crm/collections/device-health')->assertOk()->json('devices.0.incidents.0');
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/dismiss', ['expected_revision' => 1, 'expected_notice_key' => $notice['notice_key'], 'health_state' => $notice['health_state']])->assertOk();
        Sanctum::actingAs($admin);
        $this->getJson('/api/crm/collections/device-health')->assertJsonPath('devices.0.incidents.0.dismissed', false);
        $outsider = User::factory()->create(['role' => 'sub_admin', 'status' => 'active', 'assigned_market_ids' => [999999]]);
        Sanctum::actingAs($outsider);
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/recovery-preview', ['expected_revision' => 1, 'mode' => 'resume'])->assertNotFound();
    }

    public function test_get_is_read_only_and_preview_backfill_never_changes_a_suspension(): void
    {
        [$a, $d] = $this->recoveryFixture();
        $a->update(['suspended_at' => now(), 'suspension_reason' => 'sim_inventory_changed']);
        $this->getJson('/api/crm/collections/device-health')->assertOk();
        $this->assertDatabaseCount('collection_receiving_incidents', 0);
        $this->artisan('collections:backfill-receiving-incidents', ['--account' => [$a->id]])->assertSuccessful();
        $this->assertDatabaseCount('collection_receiving_incidents', 0);
        $before = $a->fresh()->getRawOriginal();
        $this->artisan('collections:backfill-receiving-incidents', ['--account' => [$a->id], '--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('collection_receiving_incidents', 1);
        $this->assertSame($before, $a->fresh()->getRawOriginal());
    }

    public function test_legacy_overwritten_finance_evidence_cannot_be_omitted_by_backfill(): void
    {
        [$a, $d, , , $admin] = $this->recoveryFixture();
        DB::table('collection_audit')->insert(['account_id' => $a->id, 'actor_id' => $admin->id, 'action' => 'finance_reversal_recorded', 'context' => '{}', 'created_at' => now()]);
        $a->update(['suspended_at' => now(), 'suspension_reason' => 'payment_filter_format_drift']);
        for ($i = 0; $i < 3; $i++) {
            $this->ping($d, ['formatDrift' => true]);
        }
        $snapshot = $a->fresh()->getRawOriginal();
        $this->artisan('collections:backfill-receiving-incidents', ['--account' => [$a->id], '--apply' => true])->assertSuccessful();
        $this->assertSame($snapshot, $a->fresh()->getRawOriginal());
        $row = app(Recovery::class)->active($a->id)->first();
        $this->assertSame('finance_reversal_recorded', $row->reason);
        $preview = app(Recovery::class)->preview($admin, $row->id, $row->revision, 'manual_24h');
        $this->assertFalse($preview['eligible']);
        $this->assertContains('legacy_evidence_review_required', $preview['blocked_reasons']);
        $this->assertNull(app(Recovery::class)->manualPermit($a));
    }

    public function test_temporary_empty_sim_denies_execution_then_restores_existing_continuation(): void
    {
        [$a, $d, , , $admin] = $this->recoveryFixture();
        $row = $this->continuation($a, $d, $admin);
        $until = $row->manual_until->toIso8601String();
        $this->ping($d, ['formatDrift' => true, 'simVerified' => false, 'simBindings' => []]);
        $this->assertNull(app(Recovery::class)->manualPermit($a));
        $this->assertSame($until, $row->fresh()->manual_until->toIso8601String());
        for ($i = 0; $i < 3; $i++) {
            $this->ping($d, ['formatDrift' => true]);
        }
        $this->assertNotNull(app(Recovery::class)->manualPermit($a));
        $this->assertSame($until, $row->fresh()->manual_until->toIso8601String());
    }

    public function test_new_outage_after_fresh_contact_rearms_an_incident_notice(): void
    {
        [$a, $d, , , $admin] = $this->recoveryFixture();
        $this->ping($d, ['formatDrift' => true]);
        $row = app(Recovery::class)->active($a->id)->first();
        $this->travel(301)->seconds();
        $first = $this->getJson('/api/crm/collections/device-health')->json('devices.0.incidents.0');
        $this->postJson('/api/crm/collections/receiving-incidents/'.$row->id.'/dismiss', ['expected_revision' => 1, 'expected_notice_key' => $first['notice_key'], 'health_state' => $first['health_state']])->assertOk();
        $this->ping($d, ['formatDrift' => true]);
        $this->travel(301)->seconds();
        $next = $this->getJson('/api/crm/collections/device-health')->json('devices.0.incidents.0');
        $this->assertNotSame($first['notice_key'], $next['notice_key']);
        $this->assertFalse($next['dismissed']);
        $this->assertSame(1, $row->fresh()->revision);
    }

    public function test_stale_receipt_model_does_not_bypass_a_new_financial_hold(): void
    {
        [$a, $d, , $intent, $admin] = $this->recoveryFixture();
        $this->continuation($a, $d, $admin);
        $receipt = $this->receipt($d);
        $allocation = app(CollectionApprovalService::class)->reserve($receipt->id, $intent->id, $receipt->version, $admin, false);
        $context = Context::forAllocation($allocation);
        DB::table('collection_receipts')->where('id', $receipt->id)->update(['funds_state' => 'reversed']);
        $this->assertFalse($context->allows($a, $receipt));
        $this->expectException(CollectionException::class);
        $this->expectExceptionMessage('receipt requires finance review');
        app(CollectionGate::class)->assertFunds($receipt, $context);
    }

    public function test_bound_manual_allocation_dispatches_once_and_paused_automatic_benefits_stay_blocked(): void
    {
        [$a, $d, , $intent, $admin] = $this->recoveryFixture();
        $row = $this->continuation($a, $d, $admin);
        $receipt = $this->receipt($d);
        $this->fakeWordPress();
        $allocation = app(CollectionApprovalService::class)->reserve($receipt->id, $intent->id, $receipt->version, $admin, false);
        $service = app(\App\Services\Collections\CollectionFulfillmentService::class);
        $service->resume($allocation->id);
        $service->resume($allocation->id);
        $this->assertSame(1, $this->posts);
        $this->assertDatabaseCount('payments', 1);
        for ($i = 0; $i < 3; $i++) {
            $this->ping($d);
        }
        $preview = app(Recovery::class)->preview($admin, $row->id, $row->revision, 'resume');
        $this->assertTrue($preview['eligible'], json_encode($preview));
        app(Recovery::class)->recover($admin, $row->id, $this->input($preview));
        $allocation->update(['decision_source' => 'automatic']);
        $this->expectException(CollectionException::class);
        $this->expectExceptionMessage('automatic activation paused');
        (new \ReflectionMethod(\App\Services\Collections\CollectionOutboxWorker::class, 'benefits'))->invoke(app(\App\Services\Collections\CollectionOutboxWorker::class), $allocation->id);
    }

    public function test_bound_staff_sale_survives_its_own_versions_and_holds_new_benefits_after_expiry(): void
    {
        [$a,$d,$client,$intent,$admin] = $this->recoveryFixture();
        $row = $this->continuation($a, $d, $admin);
        $r = $this->receipt($d);
        $this->fakeWordPress();
        $intent->update(['revoked_at' => now()]); // A new staff sale must not steal an existing standing-agreement owner.
        config(['collection_sales.verified_accounts' => [$a->id], 'collection_sales.verified_platforms' => [$client->platform_id]]);
        $input = ['receipt_version' => $r->version, 'session_version' => 0, 'request_key' => (string) Str::uuid(), 'items' => [['client_id' => $client->id, 'product_price_id' => $intent->purchase_snapshot['product_price_id']]]];
        $input['preview_token'] = app(\App\Services\Collections\CollectionSalesService::class)->preview($r, $admin, $input)['preview_token'];
        $service = app(\App\Services\Collections\CollectionSalesFulfillmentService::class);
        $service->prepare($r, $admin, $input);
        $item = \App\Models\Collections\CollectionSalesItem::firstOrFail();
        $this->assertNotNull(Context::forSale($item));
        $this->assertSame('confirmed', $service->resume($item->id)->state);
        $service->resume($item->id);
        $this->assertSame(1, $this->posts);
        $this->assertDatabaseCount('payments', 1);
        $this->assertTrue(Context::forSale($item->fresh())->allows($a, $r->fresh()));
        $row->update(['manual_until' => now()->subSecond()]);
        $this->assertSame('confirmed', $service->resume($item->id, true)->state, 'Outcome reads stay available after expiry.');
        $this->expectException(CollectionException::class);
        (new \ReflectionMethod(\App\Services\Collections\CollectionOutboxWorker::class, 'salesBenefits'))->invoke(app(\App\Services\Collections\CollectionOutboxWorker::class), $item->id);
    }

    public function test_duplicate_observation_times_do_not_count_as_three_proofs(): void
    {
        [$a,$d,,, $admin] = $this->recoveryFixture();
        $observed = now()->toIso8601String();
        for ($i = 0; $i < 3; $i++) {
            $this->ping($d, ['formatDrift' => true, 'observedAt' => $observed]);
        }
        $row = app(Recovery::class)->active($a->id)->first();
        $this->assertFalse(app(Recovery::class)->preview($admin, $row->id, $row->revision, 'manual_24h')['eligible']);
    }

    public function test_native_account_lock_serializes_finance_with_recovery_confirmation(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql' || ! str_starts_with(DB::connection()->getDatabaseName(), 'receiving_qa_')) {
            $this->markTestSkipped('Requires the disposable receiving_qa_ MariaDB fixture.');
        }
        [$a,$d,, $intent, $admin] = $this->recoveryFixture();
        $row = $this->continuation($a, $d, $admin);
        $receipt = $this->receipt($d);
        $allocation = app(CollectionApprovalService::class)->reserve($receipt->id, $intent->id, $receipt->version, $admin);
        $context = Context::forAllocation($allocation);
        DB::commit(); // Only the disposable fixture; independent connections must see seeded rows.
        $connectionName = DB::getDefaultConnection();
        config(['database.connections.receiving_race' => config('database.connections.'.$connectionName)]);
        $other = DB::connection('receiving_race');
        try {
            DB::beginTransaction();
            Incident::whereKey($row->id)->firstOrFail(); // Establish an old REPEATABLE READ snapshot.
            $other->table('collection_receiving_incidents')->where('id', $row->id)->update(['last_signal_active' => false]);
            DB::setDefaultConnection('receiving_race');
            app(Recovery::class)->signal($a, Recovery::FORMAT, $d, null, hash('sha256', 'legacy'));
            DB::setDefaultConnection($connectionName);
            CollectionAccount::whereKey($a->id)->lockForUpdate()->firstOrFail();
            try {
                app(CollectionGate::class)->assertFunds($receipt, $context);
                $this->fail('An old snapshot must not reuse a revoked manual approval.');
            } catch (CollectionException $e) {
                $this->assertSame('receiving_account_not_ready', $e->reason);
            }
            DB::rollBack();
            $row->refresh();
            $this->assertSame(2, $row->revision);
            $this->assertNull($row->manual_until);
            $preview = app(Recovery::class)->preview($admin, $row->id, $row->revision, 'manual_24h');
            app(Recovery::class)->recover($admin, $row->id, $this->input($preview));
            // Simulate a subsidiary/trial caller already holding its subject, while ingest owns device.
            $other->beginTransaction();
            $other->table('collection_devices')->where('id', $d->id)->lockForUpdate()->first();
            DB::beginTransaction();
            \App\Models\Collections\CollectionAllocation::whereKey($allocation->id)->lockForUpdate()->firstOrFail();
            $started = microtime(true);
            try {
                app(CollectionGate::class)->assertFunds($receipt, Context::staffPreview($admin, $receipt));
                $this->fail('Contended device evidence must refuse immediately.');
            } catch (CollectionException $e) {
                $this->assertSame('receiving_evidence_busy', $e->reason);
                $this->assertLessThan(2, microtime(true) - $started);
            }
            DB::rollBack();
            $other->rollBack();
            $this->assertDatabaseCount('payments', 0);
        } finally {
            DB::setDefaultConnection($connectionName);
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            if ($other->transactionLevel()) {
                $other->rollBack();
            }
            DB::purge('receiving_race');
        }
        $preview = app(Recovery::class)->preview($admin, $row->id, $row->revision, 'manual_24h');
        $this->assertTrue($preview['eligible']);
        $dir = base_path('output/receiving-concurrency');
        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $token = (string) Str::uuid();
        $barrier = $dir.'/'.$token.'.ready';
        $payload = $dir.'/'.$token.'.json';
        $script = $dir.'/'.$token.'.php';
        file_put_contents($payload, json_encode(['actor' => $admin->id, 'incident' => $row->id, 'device' => $d->id, 'input' => $this->input($preview), 'barrier' => $barrier]));
        $code = <<<'CHILD'
<?php
require __ROOT__.'/vendor/autoload.php';
$app=require __ROOT__.'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$db=Illuminate\Support\Facades\DB::connection();
if($db->getDriverName()!=='mysql'||!str_starts_with($db->getDatabaseName(),'receiving_qa_'))exit(8);
$db->statement('SET SESSION innodb_lock_wait_timeout=3');$p=json_decode(file_get_contents($argv[1]),true);
try{$db->beginTransaction();App\Models\Collections\CollectionDevice::whereKey($p['device'])->lockForUpdate()->firstOrFail();file_put_contents($p['barrier'],'device locked');
$result=app(App\Services\Collections\CollectionReceivingRecoveryService::class)->recover(App\Models\User::findOrFail($p['actor']),$p['incident'],$p['input']);echo json_encode($result);$db->commit();}
catch(Throwable $e){if($db->transactionLevel())$db->rollBack();echo json_encode(['reason'=>$e instanceof App\Services\Collections\CollectionException?$e->reason:get_class($e)]);}
CHILD;
        file_put_contents($script, str_replace('__ROOT__', var_export(base_path(), true), $code));
        $env = getenv();
        $config = config('database.connections.'.config('database.default'));
        foreach (['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'mysql', 'DB_HOST' => $config['host'], 'DB_PORT' => (string) $config['port'], 'DB_DATABASE' => $config['database'], 'DB_USERNAME' => $config['username'], 'DB_PASSWORD' => $config['password'], 'COLLECTION_RECEIVING_RECOVERY_ENABLED' => 'true', 'COLLECTION_WORKSPACE_ENABLED' => 'true'] as $key => $value) {
            $env[$key] = (string) $value;
        }
        // Preserve the same frozen evidence clock for proof checks in the child.
        $needle = "\$db->statement('SET SESSION innodb_lock_wait_timeout=3');";
        $code = str_replace($needle, 'Illuminate\\Support\\Carbon::setTestNow('.var_export(now()->toIso8601String(), true).");\n".$needle, file_get_contents($script));
        file_put_contents($script, $code);
        DB::beginTransaction();
        CollectionAccount::whereKey($a->id)->lockForUpdate()->firstOrFail();
        $process = proc_open([PHP_BINARY, $script, $payload], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        fclose($pipes[0]);
        try {
            $deadline = microtime(true) + 3;
            while (! is_file($barrier) && microtime(true) < $deadline) {
                usleep(25000);
            }
            $this->assertFileExists($barrier);
            $this->assertTrue(proc_get_status($process)['running']);
            app(Recovery::class)->signal($a, 'finance_reversal_recorded');
            DB::commit();
            $output = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            $this->assertSame('receiving_incident_changed', json_decode($output, true)['reason'] ?? $stderr);
            $this->assertSame('finance_reversal_recorded', $a->fresh()->suspension_reason);
            $this->assertNull($row->fresh()->manual_until);
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }if (is_resource($process)) {
                proc_terminate($process);
            }
            foreach ([$barrier, $payload, $script] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }
}
