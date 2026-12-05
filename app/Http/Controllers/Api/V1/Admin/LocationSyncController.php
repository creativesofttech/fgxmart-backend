<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\LocationSyncRun;
use App\Services\LocationSyncRequests;
use Illuminate\Http\Request;

class LocationSyncController extends Controller
{
    public function syncStatus()
    {
        $run = LocationSyncRun::whereIn('status', ['queued', 'running'])->latest('id')->first()
            ?? LocationSyncRun::latest('id')->first();

        return response()->json(['data' => $run?->progressData()]);
    }

    public function requestSync(Request $request, LocationSyncRequests $sync)
    {
        $run = $sync->request($request->user()->id);

        return response()->json(['data' => $run->progressData()], 202);
    }
}
