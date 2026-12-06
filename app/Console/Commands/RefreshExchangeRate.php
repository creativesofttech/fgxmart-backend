<?php

namespace App\Console\Commands;

use App\Services\ExchangeRates;
use Illuminate\Console\Command;

class RefreshExchangeRate extends Command
{
    protected $signature = 'currency:refresh';

    protected $description = 'Refresh the online INR to USD reference exchange rate';

    public function handle(ExchangeRates $rates): int
    {
        try {
            $rate = $rates->refresh();
            $this->info('Updated INR → USD rate: '.$rate->rate.' ('.$rate->rate_date->toDateString().').');

            return self::SUCCESS;
        } catch (\Throwable $error) {
            $this->error('Exchange-rate refresh failed. The last saved usable quote was retained.');

            return self::FAILURE;
        }
    }
}
