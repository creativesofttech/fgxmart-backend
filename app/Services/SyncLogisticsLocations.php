<?php

namespace App\Services;

use App\Models\Country;
use App\Models\LocationSyncRun;
use App\Models\Zipcode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class SyncLogisticsLocations
{
    public function run(?callable $progress = null, bool $pendingOnly = false): ?array
    {
        $lock = Cache::lock('logistics-location-sync', 3600);
        if (! $lock->get()) {
            throw new RuntimeException('A Logistics location sync is already running.', 409);
        }
        $run = null;
        try {
            if (! collect(Schema::getIndexes('zipcodes'))->contains(fn ($index) => $index['unique'] && $index['columns'] === ['logistics_zipcode_id'])) {
                throw new RuntimeException('The zipcode source identity index is missing. Apply database migrations before synchronizing.');
            }
            $run = Cache::lock('logistics-sync-request', 10)->block(3, function () use ($pendingOnly) {
                // Obtaining the worker lock means any old running row lost its worker.
                LocationSyncRun::where('status', 'running')->update(['status' => 'failed', 'message' => 'The previous update was interrupted. Please retry.', 'finished_at' => now()]);
                $pending = LocationSyncRun::where('status', 'queued')->oldest('id')->first();
                if (! $pending && $pendingOnly) {
                    return null;
                }
                $pending ??= new LocationSyncRun(['estimated_total_pages' => app(LocationSyncRequests::class)->estimatePages()]);
                $pending->fill(['status' => 'running', 'message' => 'Fetching countries from FGX Logistics.', 'started_at' => now()])->save();

                return $pending;
            });
            if (! $run) {
                return null;
            }
            $directory = app(LogisticsDirectory::class);
            $notify = function ($resource, $page, $last, $count) use ($run, $progress) {
                $run->processed_pages++;
                if ($resource === 'countries') {
                    $run->countries_total = $count;
                }
                $run->save();
                if ($progress) {
                    $progress($resource, $page, $last);
                }
            };
            $countries = $directory->all('countries', progress: $notify);
            $countryPages = $run->processed_pages;
            $localCounts = Zipcode::where('is_active', true)->selectRaw('country_id, COUNT(*) as total')->groupBy('country_id')->pluck('total', 'country_id');
            $localCountries = Country::whereNotNull('logistics_country_id')->pluck('id', 'logistics_country_id');
            $estimates = [];
            foreach ($countries as $country) {
                $estimates[$country['id']] = max(1, (int) ceil(($localCounts[$localCountries[$country['id']] ?? 0] ?? 0) / 100));
            }
            $run->update(['countries_total' => count($countries), 'estimated_total_pages' => $countryPages + array_sum($estimates)]);
            $zipcodes = [];
            $codes = [];
            foreach ($countries as $country) {
                $code = strtoupper(trim($country['code']));
                if (isset($codes[$code])) {
                    throw new RuntimeException('Duplicate Logistics country code.');
                }
                $codes[$code] = true;
                $run->message = 'Updating zipcodes for '.$country['title'].'.';
                $baseCount = count($zipcodes);
                $rows = $directory->all('zipcodes', ['country_id' => $country['id']], function ($resource, $page, $last, $count) use ($run, $notify, &$estimates, $country, $baseCount) {
                    if ($page === 1) {
                        $run->estimated_total_pages += $last - $estimates[$country['id']];
                        $estimates[$country['id']] = $last;
                    }
                    $run->zipcodes_processed = $baseCount + $count;
                    $notify($resource, $page, $last, $count);
                });
                foreach ($rows as $row) {
                    if (isset($zipcodes[$row['id']])) {
                        throw new RuntimeException('Duplicate Logistics zipcode ID.');
                    }
                    $zipcodes[$row['id']] = $row;
                }
                $run->countries_processed++;
                $run->save();
            }
            // Fetch and validate every page before changing the current directory.
            $run->update(['message' => 'Saving the updated countries and zipcodes.']);

            return DB::transaction(function () use ($countries, $zipcodes, $run) {
                $now = now();
                $mapping = [];
                Country::query()->update(['status' => false]);
                Zipcode::query()->update(['is_active' => false]);
                foreach ($countries as $source) {
                    $country = Country::where('logistics_country_id', $source['id'])->first()
                        ?? Country::where('code', strtoupper(trim($source['code'])))->whereNull('logistics_country_id')->first()
                        ?? new Country;
                    $country->fill(['logistics_country_id' => $source['id'], 'name' => $source['title'],
                        'code' => strtoupper(trim($source['code'])), 'status' => true, 'synced_at' => $now])->save();
                    $mapping[$source['id']] = $country->id;
                }
                $batch = [];
                foreach ($zipcodes as $source) {
                    $batch[] = ['logistics_zipcode_id' => $source['id'], 'country_id' => $mapping[$source['country_id']],
                        'zipcode' => $source['zipcode'], 'area' => $source['area'], 'is_metro' => $source['is_metro'],
                        'is_active' => true, 'synced_at' => $now, 'created_at' => $now, 'updated_at' => $now];
                    if (count($batch) === 100) {
                        $this->saveBatch($batch);
                        $batch = [];
                    }
                }
                if ($batch) {
                    $this->saveBatch($batch);
                }
                $run->update(['status' => 'succeeded', 'message' => 'Countries and zipcodes updated successfully.',
                    'estimated_total_pages' => $run->processed_pages, 'finished_at' => now()]);

                return ['countries' => count($countries), 'zipcodes' => count($zipcodes)];
            });
        } catch (\Throwable $error) {
            $run?->update(['status' => 'failed', 'message' => 'Update failed. Existing records were retained. Check the Logistics connection and try again.', 'finished_at' => now()]);
            throw $error;
        } finally {
            $lock->release();
        }
    }

    private function saveBatch(array $batch): void
    {
        Zipcode::upsert($batch, ['logistics_zipcode_id'], ['country_id', 'zipcode', 'area', 'is_metro', 'is_active', 'synced_at', 'updated_at']);
    }
}
