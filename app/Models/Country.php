<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Country extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'status', 'logistics_country_id', 'synced_at'
    ];

    protected $casts = [
        'status' => 'boolean', 'synced_at' => 'datetime'
    ];
}
