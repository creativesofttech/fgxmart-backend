<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Zipcode extends Model
{
    protected $fillable = ['logistics_zipcode_id', 'country_id', 'zipcode', 'area', 'is_metro', 'is_active', 'synced_at'];

    protected $casts = ['is_metro' => 'boolean', 'is_active' => 'boolean', 'synced_at' => 'datetime'];

    public function country()
    {
        return $this->belongsTo(Country::class);
    }
}
