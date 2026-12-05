<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Country, Zipcode};
use Illuminate\Http\Request;

class CountryController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100', 'per_page' => 'sometimes|integer|min:1|max:100']);
        $query = Country::orderBy('name')->orderBy('id');
        if (!$request->is('api/v1/admin/*')) $query->where('status', true);
        if ($request->filled('q')) $query->where(fn ($q) => $q->where('name', 'like', '%'.$request->input('q').'%')->orWhere('code', 'like', $request->input('q').'%'));
        $syncedAt = Country::orderByDesc('synced_at')->first()?->synced_at?->toIso8601String();
        if ($request->boolean('all')) return response()->json(['data' => $query->get(), 'synced_at' => $syncedAt]);
        return response()->json([...$query->paginate($request->integer('per_page', 25))->toArray(), 'synced_at' => $syncedAt]);
    }

    public function show(Country $country)
    {
        return response()->json(['data' => $country]);
    }

    public function zipcodes(Request $request, Country $country)
    {
        abort_unless($country->status, 404);
        $request->validate(['q' => 'nullable|string|max:100', 'zipcode' => 'nullable|string|max:20', 'per_page' => 'sometimes|integer|min:1|max:100']);
        $query = Zipcode::where('country_id', $country->id)->where('is_active', true);
        if ($request->filled('zipcode')) $query->where('zipcode', $request->input('zipcode'));
        if ($request->filled('q')) $query->where(fn ($q) => $q->where('zipcode', 'like', $request->input('q').'%')->orWhere('area', 'like', '%'.$request->input('q').'%'));
        $result = $query->select('zipcode')->groupBy('zipcode')->orderBy('zipcode')->paginate($request->integer('per_page', 50), ['zipcode']);
        return response()->json(['data' => $result->getCollection()->pluck('zipcode')->values(), 'meta' => [
            'current_page' => $result->currentPage(), 'last_page' => $result->lastPage(), 'total' => $result->total(),
        ]]);
    }
}
