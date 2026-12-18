<?php

namespace Tests\Feature\Console;

use App\Models\ScraperProviderInstance;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetupStoresProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sets_the_proxy_of_every_provider(): void
    {
        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--proxy' => 'http://177.30.57.244:5050',
        ])->assertSuccessful();

        $instances = ScraperProviderInstance::query()->get();

        $this->assertGreaterThan(0, $instances->count());

        foreach ($instances as $instance) {
            $this->assertSame('http://177.30.57.244:5050', data_get($instance->settings, 'proxy_url'), $instance->key);
        }
    }

    public function test_it_keeps_the_proxy_when_the_stores_are_updated(): void
    {
        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--proxy' => 'http://177.30.57.244:5050',
        ])->assertSuccessful();

        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--update' => true,
        ])->assertSuccessful();

        $instance = ScraperProviderInstance::query()->where('key', 'shopify')->first();

        $this->assertNotNull($instance);
        $this->assertSame('http://177.30.57.244:5050', data_get($instance->settings, 'proxy_url'));
    }

    public function test_it_sets_the_proxy_of_the_store_that_is_read_with_the_browser(): void
    {
        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--proxy' => 'http://177.30.57.244:5050',
        ])->assertSuccessful();

        $store = Store::query()->where('slug', 'pichau')->firstOrFail();

        $this->assertSame('api', $store->scraper_service);
        $this->assertSame('http://177.30.57.244:5050', data_get($store->scraper_options, 'proxy'));
    }

    public function test_it_sets_the_proxy_of_the_store_that_is_read_from_an_api(): void
    {
        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--proxy' => 'http://177.30.57.244:5050',
        ])->assertSuccessful();

        $store = Store::query()->where('slug', 'undo-store')->firstOrFail();

        $this->assertSame('shopify', $store->scraper_service);
        $this->assertSame('http://177.30.57.244:5050', data_get($store->scraper_options, 'proxy_url'));
    }
}
