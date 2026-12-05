<?php

use App\Models\{Admin, Country, Permission, Role, User, Zipcode};
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function zipcodeAdmin(array $permissions = ['zipcodes.index', 'countries.index']): string
{
    $admin = Admin::create(['name' => 'Postal Manager', 'email' => fake()->unique()->safeEmail(), 'password' => 'test-password-123']);
    $role = Role::create(['name' => 'Postal Manager', 'slug' => 'postal-manager']);
    $admin->roles()->attach($role);
    foreach ($permissions as $slug) $role->permissions()->attach(Permission::firstOrCreate(['slug' => $slug], ['name' => $slug]));
    return $admin->createToken('zipcodes', ['admin'], now()->addHour())->plainTextToken;
}

function directoryZip(Country $country, int $id, string $code, string $area, bool $active = true): Zipcode
{
    return Zipcode::create(['logistics_zipcode_id' => $id, 'country_id' => $country->id, 'zipcode' => $code, 'area' => $area, 'is_active' => $active, 'synced_at' => now()]);
}

it('searches and paginates distinct active public codes while retaining individual admin areas', function () {
    $country = Country::create(['name' => 'Australia', 'code' => 'AU']);
    directoryZip($country, 1, '00123', 'North'); directoryZip($country, 2, '00123', 'South');
    directoryZip($country, 3, '00124', 'East'); directoryZip($country, 4, '00125', 'Disabled', false);
    $this->getJson('/api/v1/countries/'.$country->id.'/zipcodes?per_page=1')->assertOk()->assertJsonPath('data.0', '00123')->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/countries/'.$country->id.'/zipcodes?per_page=1&page=2')->assertJsonPath('data.0', '00124');
    $this->getJson('/api/v1/countries/'.$country->id.'/zipcodes?q=South')->assertJsonPath('data.0', '00123');
    $this->getJson('/api/v1/countries/'.$country->id.'/zipcodes?zipcode=00125')->assertJsonCount(0, 'data');
    $this->withToken(zipcodeAdmin())->getJson('/api/v1/admin/zipcodes?is_active=0')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.area', 'Disabled');
    $this->getJson('/api/v1/admin/zipcodes?country_id='.$country->id.'&q=South')->assertOk()->assertJsonPath('total', 1);
});

it('exposes inactive countries only to administrators and rejects inactive address destinations', function () {
    $country = Country::create(['name' => 'Inactive', 'code' => 'ZZ', 'status' => false]);
    $this->getJson('/api/v1/countries?all=1')->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/countries/'.$country->id.'/zipcodes')->assertNotFound();
    $this->withToken(zipcodeAdmin())->getJson('/api/v1/admin/countries?all=1')->assertJsonCount(1, 'data');
    app('auth')->forgetGuards();
    $this->withToken(User::factory()->create()->createToken('customer')->plainTextToken)->postJson('/api/v1/addresses', [
        'country_id' => $country->id, 'name' => 'Customer', 'phone_number' => '123456', 'type' => 'Home',
        'address_line_1' => 'Street', 'city' => 'City', 'state' => 'State', 'zipcode' => '00123',
    ])->assertUnprocessable()->assertJsonValidationErrors('country_id');
});

it('keeps the directory read only even for administrators with mutation permissions', function () {
    $this->withToken(zipcodeAdmin(['zipcodes.index', 'zipcodes.create', 'zipcodes.edit', 'zipcodes.destroy', 'countries.index', 'countries.create', 'countries.edit', 'countries.destroy']));
    $this->postJson('/api/v1/admin/zipcodes', [])->assertMethodNotAllowed();
    $this->putJson('/api/v1/admin/zipcodes/1', [])->assertNotFound();
    $this->deleteJson('/api/v1/admin/zipcodes/1')->assertNotFound();
    $this->postJson('/api/v1/admin/countries', [])->assertMethodNotAllowed();
    $this->putJson('/api/v1/admin/countries/1', [])->assertMethodNotAllowed();
    $this->deleteJson('/api/v1/admin/countries/1')->assertMethodNotAllowed();
});

it('enforces directory view permissions', function () {
    $this->withToken(zipcodeAdmin(['zipcodes.index']));
    $this->getJson('/api/v1/admin/zipcodes')->assertOk();
    $this->getJson('/api/v1/admin/countries')->assertForbidden();
});
