<?php

use App\Models\Admin;
use App\Models\Attribute;
use App\Models\CartItem;
use App\Models\Country;
use App\Models\ExchangeRate;
use App\Models\Order;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Models\UserAddress;
use App\Services\ExchangeRates;
use App\Services\LogisticsDirectory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

uses(RefreshDatabase::class);

beforeEach(function () {
    ExchangeRate::query()->update(['rate' => 0.01]);
    Http::preventStrayRequests();
});

function currencyProduct(array $overrides = []): Product
{
    return Product::create([...['name' => 'INR Product', 'slug' => 'inr-product', 'sku' => 'INR-1', 'base_price' => 1000, 'discount_price' => null, 'stock_quantity' => 10, 'status' => true], ...$overrides]);
}

function currencyCustomerCart(Product $product, ?array $options = null, int $quantity = 2): array
{
    $user = User::factory()->create();
    $country = Country::create(['name' => 'Australia', 'code' => 'AU', 'logistics_country_id' => 700, 'status' => true]);
    $address = UserAddress::create(['user_id' => $user->id, 'country_id' => $country->id, 'name' => 'Customer', 'phone_number' => '1234567890', 'type' => 'Home', 'address_line_1' => 'Street', 'city' => 'City', 'state' => 'State', 'zipcode' => '00123']);
    CartItem::create(['user_id' => $user->id, 'product_id' => $product->id, 'quantity' => $quantity, 'options' => $options]);
    Mail::fake();

    return [$user->createToken('customer')->plainTextToken, $address];
}

it('returns USD publicly and INR in admin without modifying source amounts', function () {
    $product = currencyProduct(['discount_price' => 800]);
    $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('data.0.base_price', '10.00')->assertJsonPath('data.0.discount_price', '8.00')->assertJsonPath('data.0.currency', 'USD');
    $this->getJson('/api/v1/products/inr-product')->assertOk()->assertJsonPath('data.pricing.source_currency', 'INR')->assertJsonPath('data.pricing.rate', 0.01);
    $admin = Admin::create(['name' => 'Admin', 'email' => 'currency-admin@example.test', 'password' => 'test-password-123']);
    $admin->roles()->attach(Role::firstOrCreate(['slug' => 'super-admin'], ['name' => 'Super Admin']));
    $this->withToken($admin->createToken('admin', ['admin'], now()->addHour())->plainTextToken)
        ->getJson('/api/v1/admin/products/'.$product->id)->assertOk()->assertJsonPath('data.base_price', '1000.00')->assertJsonPath('data.discount_price', '800.00');
    expect($product->fresh()->base_price)->toBe('1000.00');
});

it('converts variation overrides and adjustments and filters using displayed USD prices', function () {
    $product = currencyProduct();
    $attribute = Attribute::create(['name' => 'Weight', 'slug' => 'weight']);
    $large = $attribute->values()->create(['value' => 'Large', 'slug' => 'large']);
    $product->attributeValues()->attach($large, ['price_adjustment' => 250, 'stock' => 10]);
    $this->getJson('/api/v1/products/inr-product')->assertJsonPath('data.attribute_values.0.pivot.price', '12.50')->assertJsonPath('data.attribute_values.0.pivot.price_adjustment', '2.50');
    $product->attributeValues()->updateExistingPivot($large->id, ['price' => 1500]);
    $this->getJson('/api/v1/products/inr-product')->assertJsonPath('data.attribute_values.0.pivot.price', '15.00');
    $this->getJson('/api/v1/products?min_price=9.99&max_price=10')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/products?min_price=10.01')->assertOk()->assertJsonCount(0, 'data');
    $product->update(['discount_price' => 0]);
    $this->getJson('/api/v1/products?max_price=0')->assertOk()->assertJsonPath('data.0.discount_price', '0.00');
});

it('converts authenticated cart and wishlist products while retaining INR in the database', function () {
    $product = currencyProduct();
    [$token] = currencyCustomerCart($product);
    $this->withToken($token)->getJson('/api/v1/cart')->assertOk()->assertJsonPath('0.product.base_price', '10.00');
    $this->postJson('/api/v1/wishlist/toggle', ['product_id' => $product->id])->assertOk();
    $this->getJson('/api/v1/wishlist')->assertOk()->assertJsonPath('0.product.base_price', '10.00');
    expect($product->fresh()->base_price)->toBe('1000.00');
});

it('refreshes from the online provider and uses a saved usable quote during a provider outage', function () {
    ExchangeRate::query()->update(['fetched_at' => now()->subHours(2)]);
    Http::fake(['api.frankfurter.dev/*' => Http::response(['base' => 'INR', 'quote' => 'USD', 'rate' => 0.0125, 'date' => today()->toDateString()])]);
    $this->getJson('/api/v1/currency')->assertOk()->assertJsonPath('data.rate', 0.0125);
    expect((float) ExchangeRate::first()->rate)->toBe(0.0125);
    Http::swap(new Factory);
    Http::fake(['*' => Http::response([], 503)]);
    ExchangeRate::query()->update(['fetched_at' => now()->subHours(2)]);
    app()->forgetInstance(ExchangeRates::class);
    $this->getJson('/api/v1/currency')->assertOk()->assertJsonPath('data.rate', 0.0125);
});

it('fails closed without a usable quote and never labels raw INR as USD', function () {
    currencyProduct();
    ExchangeRate::query()->delete();
    Http::fake(['*' => Http::response([], 503)]);
    $this->getJson('/api/v1/products')->assertStatus(503)->assertJsonMissingPath('data.0.base_price');
    app()->forgetInstance(ExchangeRates::class);
    ExchangeRate::create(['base' => 'INR', 'quote' => 'USD', 'rate' => 0.01, 'rate_date' => today()->subDays(8), 'fetched_at' => now()]);
    $this->getJson('/api/v1/products')->assertStatus(503);
});

it('rejects invalid provider quotes without replacing the saved rate', function () {
    foreach ([['rate' => -1], ['base' => 'USD'], ['date' => today()->addDays(2)->toDateString()]] as $invalid) {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response([...['base' => 'INR', 'quote' => 'USD', 'rate' => 0.02, 'date' => today()->toDateString()], ...$invalid])]);
        expect(fn () => app(ExchangeRates::class)->refresh())->toThrow(RuntimeException::class);
        expect((float) ExchangeRate::first()->rate)->toBe(0.01);
    }
});

it('snapshots authoritative variation prices and the USD quote on orders without repricing old receipts', function () {
    $product = currencyProduct();
    $attribute = Attribute::create(['name' => 'Weight', 'slug' => 'weight']);
    $large = $attribute->values()->create(['value' => 'Large', 'slug' => 'large']);
    $product->attributeValues()->attach($large, ['price_adjustment' => 250, 'stock' => 10, 'sku' => 'LARGE-INR']);
    [$token, $address] = currencyCustomerCart($product, ['variation_id' => $large->id, 'price' => 0.01, 'name' => 'Forged name']);
    $this->mock(LogisticsDirectory::class, fn ($mock) => $mock->shouldReceive('validateDestination')->once());
    $this->withToken($token)->postJson('/api/v1/orders', ['address_id' => $address->id, 'exchange_rate' => 0.01])
        ->assertOk()->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.total_amount', '25.00');
    $order = Order::firstOrFail();
    $item = $order->items()->firstOrFail();
    expect($item->price)->toBe('12.50')->and($item->source_price_inr)->toBe('1250.00')->and($item->subtotal)->toBe('25.00')
        ->and($item->sku)->toBe('LARGE-INR')->and($item->options['name'])->toBe('Large')->and((float) $order->exchange_rate)->toBe(0.01);
    $product->update(['base_price' => 2000]);
    ExchangeRate::query()->update(['rate' => 0.02]);
    $this->getJson('/api/v1/orders/'.$order->order_number)->assertOk()->assertJsonPath('data.total_amount', '25.00')->assertJsonPath('data.items.0.price', '12.50');
    expect(CartItem::count())->toBe(0);
});

it('rounds the USD unit price before quantity and rejects a changed client quote', function () {
    $product = currencyProduct(['base_price' => 100.05]);
    [$token, $address] = currencyCustomerCart($product, quantity: 3);
    ExchangeRate::query()->update(['rate' => 0.0125]);
    $this->mock(LogisticsDirectory::class, fn ($mock) => $mock->shouldReceive('validateDestination')->twice());
    $this->withToken($token)->postJson('/api/v1/orders', ['address_id' => $address->id, 'exchange_rate' => 0.01])->assertStatus(409);
    expect(Order::count())->toBe(0)->and(CartItem::count())->toBe(1);
    $this->postJson('/api/v1/orders', ['address_id' => $address->id, 'exchange_rate' => 0.0125])->assertOk()->assertJsonPath('data.total_amount', '3.75');
});
