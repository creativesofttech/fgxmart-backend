<?php

use App\Models\Admin;
use App\Models\PackagingWeight;
use App\Models\Permission;
use App\Models\Role;
use Database\Seeders\PackagingWeightSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function packagingToken(array $actions): string
{
    $admin = Admin::create(['name' => 'Packaging Admin', 'email' => fake()->unique()->safeEmail(), 'password' => 'password-123']);
    $role = Role::create(['name' => 'Packaging Manager', 'slug' => fake()->unique()->slug()]);
    $admin->roles()->attach($role);
    foreach ($actions as $action) {
        $permission = Permission::firstOrCreate(['slug' => "packaging-weights.$action"], ['name' => $action]);
        $role->permissions()->attach($permission);
    }

    return $admin->createToken('admin', ['admin'], now()->addHour())->plainTextToken;
}

it('seeds the seven packaging bands without overwriting admin changes', function () {
    $this->seed(PackagingWeightSeeder::class);
    expect(PackagingWeight::count())->toBe(7);
    $this->assertDatabaseHas('packaging_weights', ['cart_weight' => '16-20 kg', 'packaging_weight' => 1.75]);
    PackagingWeight::where('cart_weight', '6-10 kg')->update(['packaging_weight' => 1.25]);
    $this->seed(PackagingWeightSeeder::class);
    expect(PackagingWeight::count())->toBe(7);
    $this->assertDatabaseHas('packaging_weights', ['cart_weight' => '6-10 kg', 'packaging_weight' => 1.25]);
});

it('supports paginated packaging weight CRUD with decimal kg values', function () {
    $this->withToken(packagingToken(['index', 'create', 'edit', 'destroy']));
    $id = $this->postJson('/api/v1/admin/packaging-weights', ['cart_weight' => '91-100 kg', 'packaging_weight' => 5.125])
        ->assertCreated()->assertJsonPath('data.packaging_weight', '5.125')->json('data.id');
    $this->getJson('/api/v1/admin/packaging-weights?per_page=1')->assertOk()->assertJsonPath('total', 1);
    $this->putJson("/api/v1/admin/packaging-weights/$id", ['cart_weight' => '91-101 kg', 'packaging_weight' => 6])
        ->assertOk()->assertJsonPath('data.packaging_weight', '6.000');
    $this->deleteJson("/api/v1/admin/packaging-weights/$id")->assertOk();
    $this->assertDatabaseCount('packaging_weights', 0);
});

it('rejects missing duplicate and invalid packaging values', function () {
    $this->withToken(packagingToken(['index', 'create', 'edit']));
    $row = PackagingWeight::create(['cart_weight' => '6-10 kg', 'packaging_weight' => 1]);
    $this->postJson('/api/v1/admin/packaging-weights', [])->assertUnprocessable()->assertJsonValidationErrors(['cart_weight', 'packaging_weight']);
    $this->postJson('/api/v1/admin/packaging-weights', ['cart_weight' => '6-10 kg', 'packaging_weight' => 1])->assertUnprocessable()->assertJsonValidationErrors('cart_weight');
    foreach ([-1, 0, 100000, 1.2345, 'abc'] as $value) {
        $this->putJson("/api/v1/admin/packaging-weights/$row->id", ['cart_weight' => '6-10 kg', 'packaging_weight' => $value])->assertUnprocessable()->assertJsonValidationErrors('packaging_weight');
    }
    $this->getJson('/api/v1/admin/packaging-weights?per_page=10000')->assertUnprocessable();
});

it('allows viewers to read but denies packaging mutations', function () {
    $this->withToken(packagingToken(['index']));
    $row = PackagingWeight::create(['cart_weight' => '6-10 kg', 'packaging_weight' => 1]);
    $this->getJson('/api/v1/admin/packaging-weights')->assertOk();
    $this->postJson('/api/v1/admin/packaging-weights', [])->assertForbidden();
    $this->putJson("/api/v1/admin/packaging-weights/$row->id", [])->assertForbidden();
    $this->deleteJson("/api/v1/admin/packaging-weights/$row->id")->assertForbidden();
});
