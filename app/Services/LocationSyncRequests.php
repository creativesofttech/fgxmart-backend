<?php

namespace App\Services;

use App\Models\Country;
use App\Models\LocationSyncRun;
use App\Models\Zipcode;
use Illuminate\Support\Facades\Cache;

class LocationSyncRequests
{
    public function request(int $adminId): LocationSyncRun
    {
        return Cache::lock('logistics-sync-request', 10)->block(3, function () use ($adminId) {
            return LocationSyncRun::whereIn('status', ['queued', 'running'])->latest('id')->first()
                ?? LocationSyncRun::create(['requested_by' => $adminId, 'estimated_total_pages' => $this->estimatePages()]);
        });
    }

    public function estimatePages(): int
    {
        $countries = Country::where('status', true)->count();
        $zipPages = Zipcode::where('is_active', true)->selectRaw('country_id, COUNT(*) as total')->groupBy('country_id')->get()
            ->sum(fn ($row) => max(0, (int) ceil($row->total / 100) - 1));

        return max(1, (int) ceil($countries / 100) + $countries + $zipPages);
    }
}
