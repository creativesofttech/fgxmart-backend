<?php

namespace Database\Seeders;

use App\Models\PackagingWeight;
use Illuminate\Database\Seeder;

class PackagingWeightSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['0.5 to 5 kg' => 0.5, '6-10 kg' => 1, '11-15 kg' => 1.5, '16-20 kg' => 1.75, '21-30 kg' => 2, '31-60 kg' => 3, '61-90 kg' => 4.5] as $cartWeight => $packagingWeight) {
            PackagingWeight::firstOrCreate(['cart_weight' => $cartWeight], ['packaging_weight' => $packagingWeight]);
        }
    }
}
