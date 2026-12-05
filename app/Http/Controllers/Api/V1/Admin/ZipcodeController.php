<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\{Country, Zipcode};
use Illuminate\Http\Request;

class ZipcodeController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'per_page' => 'sometimes|integer|min:1|max:100', 'q' => 'nullable|string|max:100',
            'country_id' => 'nullable|integer|exists:countries,id', 'is_active' => 'nullable|boolean',
        ]);
        $query = Zipcode::with('country:id,name,code,status')->orderBy('zipcode')->orderBy('id');
        if ($request->filled('country_id')) $query->where('country_id', $filters['country_id']);
        if ($request->filled('q')) $query->where(fn ($q) => $q->where('zipcode', 'like', $filters['q'].'%')->orWhere('area', 'like', '%'.$filters['q'].'%'));
        if ($request->filled('is_active')) $query->where('is_active', $request->boolean('is_active'));
        $result = $query->paginate($request->integer('per_page', 25));
        return response()->json([...$result->toArray(),
            'countries' => Country::orderBy('name')->get(['id', 'name', 'code', 'status']),
            'synced_at' => Country::orderByDesc('synced_at')->first()?->synced_at?->toIso8601String(),
        ]);
    }
}
