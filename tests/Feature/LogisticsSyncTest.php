<?php

use App\Models\{Country, Zipcode};
use App\Services\{LogisticsDirectory, SyncLogisticsLocations};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Http, Schema};
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['logistics.url' => 'http://logistics.test', 'logistics.username' => 'test-user', 'logistics.password' => 'test-secret', 'logistics.request_interval_ms' => 0]);
    Http::preventStrayRequests();
});

function logisticsPage(array $rows, int $page = 1, int $last = 1, ?int $total = null): array
{
    return ['data' => $rows, 'meta' => ['current_page' => $page, 'last_page' => $last, 'total' => $total ?? count($rows), 'per_page' => 100]];
}

it('maps existing country IDs and imports every page and area using server basic authentication', function () {
    $local = Country::create(['name' => 'Old name', 'code' => 'AU']);
    Http::fake(function ($request) {
        expect($request->hasHeader('Authorization', 'Basic '.base64_encode('test-user:test-secret')))->toBeTrue();
        if (str_contains($request->url(), '/countries')) return Http::response(logisticsPage([['id' => 700, 'title' => 'Australia', 'code' => 'AU']]));
        expect((int) $request['country_id'])->toBe(700);
        $page = (int) $request['page'];
        return Http::response(logisticsPage([['id' => 100 + $page, 'country_id' => 700, 'zipcode' => '00123', 'area' => $page === 1 ? 'North' : 'South', 'is_metro' => true]], $page, 2, 2));
    });
    expect(app(SyncLogisticsLocations::class)->run())->toBe(['countries' => 1, 'zipcodes' => 2]);
    expect($local->fresh()->logistics_country_id)->toBe(700)->and($local->fresh()->name)->toBe('Australia');
    expect(Zipcode::where('country_id', $local->id)->count())->toBe(2)->and(Zipcode::first()->zipcode)->toBe('00123');
    expect(Schema::hasTable('legacy_zipcode_lists'))->toBeTrue();
    app(SyncLogisticsLocations::class)->run();
    expect(Zipcode::count())->toBe(2);
});

it('deactivates missing countries and zipcodes only after a complete successful snapshot', function () {
    $old = Country::create(['name' => 'Old', 'code' => 'OO', 'logistics_country_id' => 1]);
    $kept = Country::create(['name' => 'Kept', 'code' => 'KK', 'logistics_country_id' => 2]);
    Zipcode::create(['logistics_zipcode_id' => 10, 'country_id' => $kept->id, 'zipcode' => '00001', 'area' => 'Old area', 'synced_at' => now()]);
    Http::fake(['*/countries*' => Http::response(logisticsPage([['id' => 2, 'title' => 'Kept', 'code' => 'KK']])), '*/zipcodes*' => Http::response(logisticsPage([]))]);
    app(SyncLogisticsLocations::class)->run();
    expect($old->fresh()->status)->toBeFalse()->and($kept->fresh()->status)->toBeTrue()->and(Zipcode::first()->is_active)->toBeFalse();
    expect(Country::count())->toBe(2)->and(Zipcode::count())->toBe(1);
});

it('retains existing data on API failure malformed pagination or duplicate IDs', function () {
    $country = Country::create(['name' => 'Existing', 'code' => 'AU', 'logistics_country_id' => 700]);
    Zipcode::create(['logistics_zipcode_id' => 10, 'country_id' => $country->id, 'zipcode' => '00001', 'area' => 'Area', 'synced_at' => now()]);
    foreach (['failure', 'malformed', 'duplicate'] as $mode) {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::preventStrayRequests();
        Http::fake(function ($request) use ($mode) {
            if (str_contains($request->url(), '/countries')) return Http::response(logisticsPage([['id' => 700, 'title' => 'Changed', 'code' => 'AU']]));
            if ($mode === 'failure') return Http::response([], 401);
            if ($mode === 'malformed') return Http::response(['data' => []]);
            return Http::response(logisticsPage([['id' => 10, 'country_id' => 700, 'zipcode' => '00001', 'area' => 'Area', 'is_metro' => false]], (int) $request['page'], 2, 2));
        });
        expect(fn () => app(SyncLogisticsLocations::class)->run())->toThrow(RuntimeException::class);
        expect($country->fresh()->status)->toBeTrue()->and($country->fresh()->name)->toBe('Existing')->and(Zipcode::first()->is_active)->toBeTrue();
    }
});

it('revalidates a saved destination live and rejects removed postcodes and inactive countries', function () {
    $country = Country::create(['name' => 'Australia', 'code' => 'AU', 'logistics_country_id' => 700, 'status' => true]);
    Zipcode::create(['logistics_zipcode_id' => 10, 'country_id' => $country->id, 'zipcode' => '00001', 'area' => 'Area', 'synced_at' => now()]);
    Http::fake(['*' => Http::response(logisticsPage([]))]);
    expect(fn () => app(LogisticsDirectory::class)->validateDestination($country, '00001'))->toThrow(ValidationException::class);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response([], 422)]);
    expect(fn () => app(LogisticsDirectory::class)->validateDestination($country, '00001'))->toThrow(ValidationException::class);
});

it('accepts a live matching postcode or a country with no known catalog and fails closed during outages', function () {
    $country = Country::create(['name' => 'Australia', 'code' => 'AU', 'logistics_country_id' => 700, 'status' => true]);
    Http::fake(['*' => Http::response(logisticsPage([['id' => 1, 'country_id' => 700, 'zipcode' => '00123', 'area' => 'North', 'is_metro' => true]]))]);
    app(LogisticsDirectory::class)->validateDestination($country, '00123');
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(logisticsPage([]))]);
    app(LogisticsDirectory::class)->validateDestination($country, '00123');
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response([], 503)]);
    expect(fn () => app(LogisticsDirectory::class)->validateDestination($country, '00123'))->toThrow(\Symfony\Component\HttpKernel\Exception\HttpException::class);
});
