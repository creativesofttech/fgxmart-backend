<?php

namespace App\Services;

use App\Models\ExchangeRate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

class ExchangeRates
{
    private ?array $current = null;

    public function current(): array
    {
        if ($this->current) {
            return $this->current;
        }
        $saved = ExchangeRate::where('base', 'INR')->where('quote', 'USD')->first();
        if ((! $saved || $saved->fetched_at->lt(now()->subHour())) && ! Cache::has('inr-usd-refresh-cooldown')) {
            try {
                $saved = $this->refresh(false);
            } catch (\Throwable $error) {
                $saved = ExchangeRate::where('base', 'INR')->where('quote', 'USD')->first() ?? $saved;
                Cache::put('inr-usd-refresh-cooldown', true, now()->addMinutes(5));
                // Persisted quotes survive cache clears and short provider outages.
                if (! $saved || $saved->rate_date->lt(today()->subDays(7))) {
                    abort(503, 'USD prices are temporarily unavailable. Please try again shortly.');
                }
            }
        }
        if (! $saved || $saved->rate_date->lt(today()->subDays(7))) {
            abort(503, 'USD prices are temporarily unavailable. Please try again shortly.');
        }

        return $this->current = ['source_currency' => 'INR', 'currency' => 'USD', 'rate' => (float) $saved->rate,
            'date' => $saved->rate_date->toDateString(), 'fetched_at' => $saved->fetched_at->toIso8601String()];
    }

    public function refresh(bool $force = true): ExchangeRate
    {
        return Cache::lock('inr-usd-rate-refresh', 30)->block(5, function () use ($force) {
            // Another request may have refreshed the quote while this one waited.
            $saved = ExchangeRate::where('base', 'INR')->where('quote', 'USD')->first();
            if (! $force && $saved && $saved->fetched_at->gte(now()->subHour()) && $saved->rate_date->gte(today()->subDays(7))) {
                return $saved;
            }
            $response = Http::acceptJson()->withOptions(['verify' => config('services.exchange_rates.ca_bundle') ?: true])->connectTimeout(4)->timeout(10)
                ->get('https://api.frankfurter.dev/v2/rate/INR/USD');
            $data = $response->json();
            if (! $response->successful() || ! is_array($data) || Validator::make($data, [
                'base' => 'required|in:INR', 'quote' => 'required|in:USD', 'rate' => 'required|numeric|gt:0|lt:1000',
                'date' => 'required|date_format:Y-m-d|after_or_equal:'.today()->subDays(7)->toDateString().'|before_or_equal:'.today()->toDateString(),
            ])->fails()) {
                throw new RuntimeException('The exchange-rate provider returned an invalid quote.');
            }
            $saved = ExchangeRate::updateOrCreate(['base' => 'INR', 'quote' => 'USD'], [
                'rate' => $data['rate'], 'rate_date' => $data['date'], 'fetched_at' => now(),
            ]);
            $this->current = null;
            Cache::forget('inr-usd-refresh-cooldown');

            return $saved;
        });
    }

    public function usd(float|string|int $inr): string
    {
        return number_format(round((float) $inr * $this->current()['rate'], 2, PHP_ROUND_HALF_UP), 2, '.', '');
    }
}
