<?php

namespace App\Http\Middleware;

use App\Services\ExchangeRates;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StorefrontPrices
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if (! $request->is('api/v1/products', 'api/v1/products/*', 'api/v1/search/suggestions', 'api/v1/cart', 'api/v1/cart/*', 'api/v1/wishlist', 'api/v1/wishlist/*')
            || ! $response instanceof JsonResponse || ! $response->isSuccessful()) {
            return $response;
        }
        $response->setData($this->convert($response->getData(true), app(ExchangeRates::class)));

        return $response;
    }

    private function convert(mixed $value, ExchangeRates $rates): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_key_exists('base_price', $value)) {
            $base = (float) $value['base_price'];
            $value['base_price'] = $rates->usd($base);
            if (isset($value['discount_price'])) {
                $value['discount_price'] = $rates->usd($value['discount_price']);
            }
            // Keep the legacy PDF fallback consistent with base_price.
            $value['price'] = $value['base_price'];
            foreach ($value['attribute_values'] ?? [] as $index => $option) {
                $pivot = $option['pivot'] ?? [];
                $pivot['price'] = $rates->usd($pivot['price'] ?? ($base + (float) ($pivot['price_adjustment'] ?? 0)));
                $pivot['price_adjustment'] = $rates->usd($pivot['price_adjustment'] ?? 0);
                $value['attribute_values'][$index]['pivot'] = $pivot;
            }
            $value['currency'] = 'USD';
            $value['pricing'] = $rates->current();

            return $value;
        }
        foreach ($value as $key => $child) {
            $value[$key] = $this->convert($child, $rates);
        }

        return $value;
    }
}
