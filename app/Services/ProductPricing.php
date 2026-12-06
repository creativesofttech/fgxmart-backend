<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Validation\ValidationException;

class ProductPricing
{
    public function unitInr(Product $product, ?array $options = null): array
    {
        $id = $options['variation_id'] ?? null;
        $price = $product->discount_price ?? $product->base_price;
        $sku = $product->sku;
        $selected = null;
        if ($id !== null) {
            $selected = $product->attributeValues->firstWhere('id', $id);
            if (! $selected) {
                throw ValidationException::withMessages(['cart' => 'A selected product option is no longer available. Please choose it again.']);
            }
            $price = $selected->pivot->price ?? ((float) $product->base_price + (float) $selected->pivot->price_adjustment);
            $sku = $selected->pivot->sku ?: $sku;
        }
        if (! is_numeric($price) || $price < 0) {
            throw ValidationException::withMessages(['cart' => 'This product does not have a valid price.']);
        }

        return ['price' => round((float) $price, 2), 'sku' => $sku,
            'options' => $selected ? ['variation_id' => $selected->id, 'name' => $selected->value] : null];
    }
}
