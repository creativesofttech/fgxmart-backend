<?php

use App\Models\Attribute;
use App\Models\AttributeValue;
use Database\Seeders\AttributeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('seeds attributes and values repeatedly without duplicates', function () {
    $this->seed(AttributeSeeder::class);
    $ids = Attribute::orderBy('id')->pluck('id')->all();
    $valueIds = AttributeValue::orderBy('id')->pluck('id')->all();
    $this->seed(AttributeSeeder::class);
    expect(Attribute::count())->toBe(3)->and(AttributeValue::count())->toBe(9);
    expect(Attribute::orderBy('id')->pluck('id')->all())->toBe($ids)
        ->and(AttributeValue::orderBy('id')->pluck('id')->all())->toBe($valueIds);
});

it('preserves existing attribute edits and fills missing defaults after a partial seed', function () {
    $attribute = Attribute::create(['name' => 'Weight', 'slug' => 'custom-weight', 'sorting_order' => 90, 'status' => false]);
    $value = $attribute->values()->create(['value' => '100gms', 'slug' => 'custom-small', 'sorting_order' => 80, 'color_code' => '#123456']);
    $this->seed(AttributeSeeder::class);
    expect($attribute->fresh()->slug)->toBe('custom-weight')->and($attribute->fresh()->status)->toBeFalse()
        ->and($attribute->fresh()->sorting_order)->toBe(90);
    expect($value->fresh()->slug)->toBe('custom-small')->and($value->fresh()->sorting_order)->toBe(80)
        ->and($value->fresh()->color_code)->toBe('#123456');
    expect($attribute->values()->count())->toBe(4)->and(Attribute::count())->toBe(3);
});

it('reuses an attribute renamed under its original slug', function () {
    $attribute = Attribute::create(['name' => 'Shipping Weight', 'slug' => 'weight', 'status' => false]);
    $this->seed(AttributeSeeder::class);
    expect(Attribute::count())->toBe(3)->and($attribute->fresh()->name)->toBe('Shipping Weight')
        ->and($attribute->fresh()->status)->toBeFalse()->and($attribute->values()->count())->toBe(4);
});
