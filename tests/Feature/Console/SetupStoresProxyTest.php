<?php

namespace Tests\Feature\Console;

use App\Models\ScraperProviderInstance;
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
}
