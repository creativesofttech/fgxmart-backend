<?php

namespace App\Console\Commands;

use App\Services\SyncLogisticsLocations;
use Illuminate\Console\Command;

class SyncLogisticsLocationsCommand extends Command
{
    protected $signature = 'logistics:sync-locations';
    protected $description = 'Synchronize the complete active FGX Logistics country and zipcode directory';

    public function handle(SyncLogisticsLocations $sync): int
    {
        $requests = 0;
        $this->info('Fetching Logistics directory. Existing data stays available until the complete import succeeds.');
        try {
            $result = $sync->run(function ($resource, $page, $last) use (&$requests) {
                if (++$requests % 20 === 0) $this->line("Fetched {$requests} pages ({$resource}: {$page}/{$last}).");
            });
            $this->info("Synchronized {$result['countries']} countries and {$result['zipcodes']} zipcode areas.");
            return self::SUCCESS;
        } catch (\Throwable $error) {
            // Do not expose HTTP request objects or credentials in console output.
            $this->error('Location sync failed; existing directory retained. Check Logistics availability, credentials and response format.');
            return self::FAILURE;
        }
    }
}
