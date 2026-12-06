<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PackagingWeight extends Model
{
    protected $fillable = ['cart_weight', 'packaging_weight'];

    protected function casts(): array
    {
        return ['packaging_weight' => 'decimal:3'];
    }
}
