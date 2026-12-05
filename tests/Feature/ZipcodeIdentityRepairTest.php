<?php

use App\Models\Country;
use App\Models\Zipcode;
use App\Services\SyncLogisticsLocations;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('archives duplicate rows keeps the latest active source record and restores the unique index', function () {
    $country = Country::create(['name' => 'Australia', 'code' => 'AU']);
    Schema::table('zipcodes', fn (Blueprint $table) => $table->dropUnique('zipcodes_logistics_zipcode_id_unique'));
    $base = ['country_id' => $country->id, 'zipcode' => '00123', 'is_metro' => false, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    DB::table('zipcodes')->insert([
        [...$base, 'id' => 1, 'logistics_zipcode_id' => 700, 'area' => 'Old area', 'is_active' => false],
        [...$base, 'id' => 2, 'logistics_zipcode_id' => 700, 'area' => 'Current active area', 'is_active' => true],
        [...$base, 'id' => 3, 'logistics_zipcode_id' => 700, 'area' => 'Inactive copy', 'is_active' => false],
        [...$base, 'id' => 4, 'logistics_zipcode_id' => 701, 'area' => 'Older inactive area', 'is_active' => false],
        [...$base, 'id' => 5, 'logistics_zipcode_id' => 701, 'area' => 'Last inactive area', 'is_active' => false],
    ]);
    $migration = require database_path('migrations/2026_12_05_000003_repair_zipcode_source_identity.php');
    $migration->up();
    expect(Zipcode::count())->toBe(2)->and(Zipcode::orderBy('id')->pluck('id')->all())->toBe([2, 5]);
    expect(DB::table('zipcode_sync_duplicate_archive')->count())->toBe(5);
    expect(Zipcode::where('logistics_zipcode_id', 700)->first()->area)->toBe('Current active area');
    expect(Schema::hasIndex('zipcodes', 'zipcodes_logistics_zipcode_id_unique'))->toBeTrue();
    expect(Schema::hasTable('zipcode_sync_repair_keep'))->toBeFalse();

    // MySQL upsert requires a real database unique index; repeated snapshots must reuse the row.
    $row = [...$base, 'logistics_zipcode_id' => 700, 'area' => 'Updated area', 'is_active' => true];
    for ($i = 0; $i < 3; $i++) {
        Zipcode::upsert([$row], ['logistics_zipcode_id'], ['area', 'is_active', 'synced_at', 'updated_at']);
    }
    expect(Zipcode::count())->toBe(2)->and(Zipcode::findOrFail(2)->area)->toBe('Updated area');
    $migration->up();
    expect(Zipcode::count())->toBe(2)->and(DB::table('zipcode_sync_duplicate_archive')->count())->toBe(5);
});

it('refuses to synchronize when the source identity constraint is missing', function () {
    Schema::table('zipcodes', fn (Blueprint $table) => $table->dropUnique('zipcodes_logistics_zipcode_id_unique'));
    Http::preventStrayRequests();
    Http::fake();
    expect(fn () => app(SyncLogisticsLocations::class)->run())->toThrow(RuntimeException::class, 'source identity index is missing');
    Http::assertNothingSent();
});

it('restores indexes when the original location migration resumes a partially created table', function () {
    Schema::table('zipcodes', fn (Blueprint $table) => $table->dropUnique('zipcodes_logistics_zipcode_id_unique'));
    $migration = require database_path('migrations/2026_12_05_000001_sync_logistics_locations.php');
    $migration->up();
    expect(Schema::hasIndex('zipcodes', 'zipcodes_logistics_zipcode_id_unique'))->toBeTrue();
});
