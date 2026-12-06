<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Neutral rate for unrelated catalog tests; currency tests replace this fixture.
        if (in_array(\Illuminate\Foundation\Testing\RefreshDatabase::class, class_uses_recursive($this))) {
            \App\Models\ExchangeRate::create(['base' => 'INR', 'quote' => 'USD', 'rate' => 1, 'rate_date' => today(), 'fetched_at' => now()]);
        }

        // Keep tests independent of a developer's .env and production key.
        if (! config('app.key')) {
            config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        }
    }
}
