<?php

namespace App\Console\Commands;

use App\Support\Currency;
use App\Support\FxRates;
use Illuminate\Console\Command;

/** Fetch Sharet's FX reference rates now (also run hourly by the scheduler) and show what scharge will use. */
class FxRatesCommand extends Command
{
    protected $signature = 'fx:rates';

    protected $description = "Refresh Sharet's FX rates used to show amounts in other currencies";

    public function handle(): int
    {
        $snap = FxRates::refresh();
        if ($snap === null) {
            $this->warn('Sharet gave no rates and none are stored yet: amounts stay in '.Currency::book().'. URL: '.config('currency.rates.url'));

            return self::SUCCESS;   // nothing to refresh yet is not a failure (it filled the error log every hour)
        }
        $this->line(($snap['stale'] ? 'Sharet unreachable, using the last known rates' : 'Rates from Sharet').' of '.$snap['date'].' (1 '.$snap['base'].' =):');
        foreach ($snap['rates'] as $code => $rate) {
            $this->line("  $code $rate");
        }
        $this->line('Platform display currency: '.Currency::platform());

        if (! $snap['stale']) {
            return self::SUCCESS;
        }
        // A brief Sharet outage is not an error while the last good rates are recent (owner, 8 Dec 2026):
        // only fail (and reach the error log) once they are older than currency.rates.stale_hours.
        $age = FxRates::lastGoodAt();
        $limit = (int) config('currency.rates.stale_hours', 24);
        if ($age !== null && $age->gt(now()->subHours($limit))) {
            $this->warn('Last good rates fetched '.$age->diffForHumans().'; still within '.$limit.'h.');

            return self::SUCCESS;
        }
        \Illuminate\Support\Facades\Log::warning('fx: Sharet rates older than '.$limit.'h', ['last_good' => $age?->toDateTimeString()]);

        return self::FAILURE;
    }
}
