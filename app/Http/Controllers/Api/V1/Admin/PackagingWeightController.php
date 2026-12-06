<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\PackagingWeight;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PackagingWeightController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate(['per_page' => 'sometimes|integer|min:1|max:100']);

        return response()->json(PackagingWeight::orderBy('id')->paginate($data['per_page'] ?? 25));
    }

    public function store(Request $request)
    {
        $row = PackagingWeight::create($this->validated($request));

        return response()->json(['message' => 'Packaging weight created successfully.', 'data' => $row], 201);
    }

    public function update(Request $request, PackagingWeight $packagingWeight)
    {
        $packagingWeight->update($this->validated($request, $packagingWeight));

        return response()->json(['message' => 'Packaging weight updated successfully.', 'data' => $packagingWeight]);
    }

    public function destroy(PackagingWeight $packagingWeight)
    {
        $packagingWeight->delete();

        return response()->json(['message' => 'Packaging weight deleted successfully.']);
    }

    private function validated(Request $request, ?PackagingWeight $row = null): array
    {
        return $request->validate([
            'cart_weight' => ['required', 'string', 'max:100', Rule::unique('packaging_weights', 'cart_weight')->ignore($row)],
            'packaging_weight' => ['required', 'numeric', 'gt:0', 'max:99999.999', 'decimal:0,3'],
        ]);
    }
}
