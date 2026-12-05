<?php

namespace App\Console\Commands;

use App\Services\OfficialFxRateService;
use Illuminate\Console\Command;

class RefreshOfficialFxRates extends Command
{
    protected $signature = 'crm:refresh-official-rates {--from= : Earliest rate date to request (YYYY-MM-DD)} {--dry-run : Show new rates without storing them}';

    protected $description = 'Store newly published central bank exchange rates for USD reporting';

    public function handle(OfficialFxRateService $rates): int
    {
        $result = $rates->refresh($this->option('from') ?: null, (bool) $this->option('dry-run'));

        $this->table(['Currency', 'Date', 'Per US$1', 'Source'], array_map(
            fn (array $rate) => [$rate['currency'], $rate['date'], $rate['units_per_usd'], $rate['authority']], $result['rates']
        ));
        $this->info($this->option('dry-run') ? count($result['rates']).' new rates found; nothing stored.' : "{$result['stored']} new rates stored.");
        foreach ($result['failed'] as $currency => $reason) {
            $this->warn("{$currency}: {$reason}");
        }

        return self::SUCCESS;
    }
}
