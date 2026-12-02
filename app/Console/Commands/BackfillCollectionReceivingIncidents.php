<?php

namespace App\Console\Commands;

use App\Models\Collections\CollectionAccount;
use App\Models\Collections\CollectionDevice;
use App\Models\Collections\CollectionEvent;
use App\Services\Collections\CollectionReceivingRecoveryService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BackfillCollectionReceivingIncidents extends Command
{
    protected $signature = 'collections:backfill-receiving-incidents {--account=* : Exact receiving account UUIDs} {--apply : Write incident metadata; default is preview only}';

    protected $description = 'Preview or import existing receiving suspensions into the incident ledger; no payment or suspension changes.';

    public function handle(CollectionReceivingRecoveryService $service): int
    {
        $ids = array_values(array_unique($this->option('account')));
        if (! $ids || count($ids) > 10 || collect($ids)->contains(fn ($id) => ! Str::isUuid($id)) || ! $service->enabled()) {
            $this->error('Recovery tables/feature and one to ten explicit account UUIDs are required.');

            return self::FAILURE;
        }
        foreach ($ids as $id) {
            $account = CollectionAccount::findOrFail($id);
            if (! $account->suspended_at || ! $account->suspension_reason) {
                $this->line($account->label.': no suspension to import.');

                continue;
            }
            $this->line(($this->option('apply') ? 'Import: ' : 'Preview: ').$account->label.' / '.$account->suspension_reason);
            if (! $this->option('apply')) {
                continue;
            }
            foreach ($service->legacyBlockers($account) as $blocker) {
                $service->signal($account, $blocker, null, null, null, false);
            }
            $devices = CollectionDevice::whereIn('id', DB::table('collection_sim_bindings')->where('account_id', $id)->whereNull('valid_until')->select('device_id'))->get();
            if (! in_array($account->suspension_reason, ['payment_filter_format_drift', 'sim_inventory_changed', 'sim_or_recipient_mismatch', 'transport_id_conflict'], true) || $devices->isEmpty()) {
                $service->signal($account, $account->suspension_reason, null, null, null, false);

                continue;
            }
            foreach ($devices as $device) {
                $since = DB::table('collection_audit')->where('account_id', $id)->where('action', 'account_suspension_cleared')->max('created_at') ?? $device->cutover_at;
                $event = CollectionEvent::where('device_id', $device->id)->where('quarantine_reason', $account->suspension_reason)->where('ingested_at', '>=', $since)->orderBy('id')->first();
                $service->signal($account, $account->suspension_reason, $device, $event, null, false);
            }
        }

        return self::SUCCESS;
    }
}
