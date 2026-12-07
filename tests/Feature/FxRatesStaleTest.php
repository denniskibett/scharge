<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** fx:rates: a brief Sharet outage with recent stored rates warns; only rates older than stale_hours fail. */
class FxRatesStaleTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->path = sys_get_temp_dir().'/fx-rates-test-'.uniqid().'.json';
        config(['currency.rates.store' => $this->path, 'currency.rates.url' => 'https://sharet.test/fx/rates']);
        file_put_contents($this->path, json_encode(['base' => 'KES', 'date' => '2026-12-07', 'rates' => ['USD' => '0.0077'], 'source' => 'safaricom']));
        Cache::forget('fx.rates.v1');
        Http::fake(['*' => Http::response('', 503)]);
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
        parent::tearDown();
    }

    public function test_recent_rates_during_an_outage_are_not_a_failure(): void
    {
        touch($this->path, now()->subHours(3)->getTimestamp());
        $this->artisan('fx:rates')->assertExitCode(0);
    }

    public function test_rates_older_than_the_limit_fail(): void
    {
        touch($this->path, now()->subHours(30)->getTimestamp());
        $this->artisan('fx:rates')->assertExitCode(1);
    }
}
