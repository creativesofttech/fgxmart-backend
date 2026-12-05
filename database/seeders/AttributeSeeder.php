<?php

namespace Database\Seeders;

use App\Models\Attribute;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttributeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $attributes = [
            [
                'name' => 'Weight',
                'values' => ['100gms', '250gms', '500gms', '1kg'],
            ],
            [
                'name' => 'Packaging',
                'values' => ['Plastic Bag', 'Glass Jar', 'Carton Box'],
            ],
            [
                'name' => 'Brand',
                'values' => ['FGX Premium', 'Local Organic'],
            ],
        ];

        DB::transaction(function () use ($attributes) {
            foreach ($attributes as $index => $attrData) {
                // Reuse either identity, including attributes renamed by an administrator.
                $attribute = Attribute::where('name', $attrData['name'])
                    ->orWhere('slug', Str::slug($attrData['name']))->first();
                $attribute ??= Attribute::create([
                    'name' => $attrData['name'],
                    'slug' => Str::slug($attrData['name']),
                    'sorting_order' => ($index + 1) * 10,
                    'status' => true,
                ]);

                foreach ($attrData['values'] as $vIndex => $value) {
                    $attribute->values()->firstOrCreate(['value' => $value], [
                        'slug' => Str::slug($value),
                        'sorting_order' => ($vIndex + 1) * 10,
                    ]);
                }
            }
        });
    }
}
