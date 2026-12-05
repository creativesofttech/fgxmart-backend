<?php

namespace App\Services;

use App\Models\{Country, Zipcode};
use Illuminate\Support\Facades\{Cache, DB};
use RuntimeException;

class SyncLogisticsLocations
{
    public function run(?callable $progress = null): array
    {
        $lock = Cache::lock('logistics-location-sync', 3600);
        if (!$lock->get()) throw new RuntimeException('A Logistics location sync is already running.');
        try {
            $directory = app(LogisticsDirectory::class);
            $countries = $directory->all('countries', progress: $progress);
            $zipcodes = []; $codes = [];
            foreach ($countries as $country) {
                $code = strtoupper(trim($country['code']));
                if (isset($codes[$code])) throw new RuntimeException('Duplicate Logistics country code.');
                $codes[$code] = true;
                foreach ($directory->all('zipcodes', ['country_id' => $country['id']], $progress) as $row) {
                    if (isset($zipcodes[$row['id']])) throw new RuntimeException('Duplicate Logistics zipcode ID.');
                    $zipcodes[$row['id']] = $row;
                }
            }
            // Fetch and validate every page before changing the current directory.
            return DB::transaction(function () use ($countries, $zipcodes) {
                $now = now(); $mapping = [];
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
                    if (count($batch) === 100) { $this->saveBatch($batch); $batch = []; }
                }
                if ($batch) $this->saveBatch($batch);
                return ['countries' => count($countries), 'zipcodes' => count($zipcodes)];
            });
        } finally { $lock->release(); }
    }

    private function saveBatch(array $batch): void
    {
        Zipcode::upsert($batch, ['logistics_zipcode_id'], ['country_id', 'zipcode', 'area', 'is_metro', 'is_active', 'synced_at', 'updated_at']);
    }
}
