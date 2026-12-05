<?php

use App\Models\Admin;
use App\Models\Country;
use App\Models\LocationSyncRun;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Zipcode;
use App\Services\SyncLogisticsLocations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['logistics.url' => 'http://logistics.test', 'logistics.username' => 'test-user', 'logistics.password' => 'private-password', 'logistics.request_interval_ms' => 0]);
    Http::preventStrayRequests();
});

function locationSyncAdmin(array $permissions): string
{
    $admin = Admin::create(['name' => 'Directory Admin', 'email' => fake()->unique()->safeEmail(), 'password' => 'test-password-123']);
    $role = Role::create(['name' => fake()->unique()->word(), 'slug' => fake()->unique()->uuid()]);
    $admin->roles()->attach($role);
    foreach ($permissions as $slug) {
        $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug], ['name' => $slug]));
    }

    return $admin->createToken('admin', ['admin'], now()->addHour())->plainTextToken;
}

function syncRequestPage(array $data): array
{
    return ['data' => $data, 'meta' => ['current_page' => 1, 'last_page' => 1, 'total' => count($data), 'per_page' => 100]];
}

it('requires explicit sync permission and queues duplicate clicks as one background request without HTTP calls', function () {
    $this->withToken(locationSyncAdmin(['countries.index', 'zipcodes.index']));
    $this->getJson('/api/v1/admin/countries/sync')->assertOk()->assertJsonPath('data', null);
    $this->postJson('/api/v1/admin/countries/sync')->assertForbidden();
    expect(LocationSyncRun::count())->toBe(0);
    app('auth')->forgetGuards();
    $this->withToken(locationSyncAdmin(['countries.index', 'zipcodes.index', 'countries.sync']));
    $first = $this->postJson('/api/v1/admin/countries/sync')->assertStatus(202)->assertJsonPath('data.status', 'queued')->assertJsonPath('data.percent', 0)->json('data.id');
    $this->postJson('/api/v1/admin/countries/sync')->assertStatus(202)->assertJsonPath('data.id', $first);
    $this->getJson('/api/v1/admin/zipcodes/sync')->assertOk()->assertJsonPath('data.id', $first);
    expect(LocationSyncRun::count())->toBe(1)->and(LocationSyncRun::first()->requested_by)->not->toBeNull();
    Http::assertNothingSent();
});

it('processes a queued update with persistent progress and completion that survives later status requests', function () {
    $this->withToken(locationSyncAdmin(['countries.index', 'countries.sync']));
    $id = $this->postJson('/api/v1/admin/countries/sync')->assertStatus(202)->json('data.id');
    Http::fake(function ($request) {
        expect(LocationSyncRun::first()->status)->toBe('running');
        if (str_contains($request->url(), '/countries')) {
            return Http::response(syncRequestPage([['id' => 700, 'title' => 'Australia', 'code' => 'AU']]));
        }
        expect(LocationSyncRun::first()->processed_pages)->toBe(1);

        return Http::response(syncRequestPage([['id' => 900, 'country_id' => 700, 'zipcode' => '00123', 'area' => 'North', 'is_metro' => true]]));
    });
    $this->artisan('logistics:sync-locations', ['--pending' => true])->assertSuccessful();
    $this->getJson('/api/v1/admin/countries/sync')->assertOk()->assertJsonPath('data.id', $id)
        ->assertJsonPath('data.status', 'succeeded')->assertJsonPath('data.percent', 100)
        ->assertJsonPath('data.countries_processed', 1)->assertJsonPath('data.zipcodes_processed', 1);
    expect(LocationSyncRun::first()->finished_at)->not->toBeNull()->and(Zipcode::first()->zipcode)->toBe('00123');
    $this->artisan('logistics:sync-locations', ['--pending' => true])->assertSuccessful();
    expect(LocationSyncRun::count())->toBe(1);
});

it('records safe failure details preserves the directory and allows another attempt', function () {
    $country = Country::create(['name' => 'Australia', 'code' => 'AU', 'status' => true]);
    $this->withToken(locationSyncAdmin(['countries.index', 'countries.sync']));
    $id = $this->postJson('/api/v1/admin/countries/sync')->json('data.id');
    Http::fake(['*' => Http::response(['message' => 'private-password debug error'], 503)]);
    $this->artisan('logistics:sync-locations', ['--pending' => true])->assertFailed();
    $this->getJson('/api/v1/admin/countries/sync')->assertJsonPath('data.status', 'failed')->assertDontSee('private-password');
    expect($country->fresh()->status)->toBeTrue();
    $next = $this->postJson('/api/v1/admin/countries/sync')->assertStatus(202)->assertJsonPath('data.status', 'queued')->json('data.id');
    expect($next)->not->toBe($id);
});

it('does not start another worker while a sync holds the shared lock', function () {
    LocationSyncRun::create(['status' => 'running', 'started_at' => now()]);
    $lock = Cache::lock('logistics-location-sync', 3600);
    $lock->get();
    try {
        $this->artisan('logistics:sync-locations', ['--pending' => true])->assertSuccessful();
        expect(LocationSyncRun::first()->status)->toBe('running');
        Http::assertNothingSent();
    } finally {
        $lock->release();
    }
});

it('shows scheduler delays without inventing an estimated completion time', function () {
    $run = LocationSyncRun::create();
    $this->travel(4)->minutes();
    expect($run->fresh()->progressData()['delayed'])->toBeTrue()
        ->and($run->fresh()->progressData()['estimated_remaining_seconds'])->toBeNull();
});

it('recovers the status of an interrupted worker when its lock is no longer held', function () {
    $run = LocationSyncRun::create(['status' => 'running', 'started_at' => now()->subHours(2)]);
    expect(app(SyncLogisticsLocations::class)->run(pendingOnly: true))->toBeNull();
    expect($run->fresh()->status)->toBe('failed')->and($run->fresh()->message)->toContain('interrupted');
});
