<?php

namespace Tests\Feature\Console;

use App\Models\ScraperProviderInstance;
use App\Models\Store;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SetupStoresTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_the_providers_and_the_stores_of_the_country(): void
    {
        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--cep' => '01310-100',
        ])->assertSuccessful();

        $this->assertDatabaseHas('scraper_provider_instances', [
            'key' => 'mercadolivre',
            'type' => 'mercadolivre',
            'enabled' => true,
        ]);

        $this->assertDatabaseHas('scraper_provider_instances', [
            'key' => 'vtex',
            'type' => 'vtex',
            'enabled' => true,
        ]);

        $this->assertDatabaseHas('scraper_provider_instances', [
            'key' => 'kabum',
            'type' => 'kabum',
            'enabled' => true,
        ]);

        $store = Store::query()->where('slug', 'mercadolivre-br')->first();

        $this->assertNotNull($store);
        $this->assertSame('mercadolivre', $store->scraper_service);
        $this->assertSame(['zip_code' => '01310-100'], $store->scraper_options);
        $this->assertSame('pt_BR', $store->locale);
        $this->assertSame('BRL', $store->currency);
    }

    public function test_it_updates_the_store_whose_slug_is_not_the_slug_of_the_preset(): void
    {
        // The model writes the slug of a store from its name, so the slug of
        // the preset ("magazineluiza-br") is not the slug the model writes
        // ("magazine-luiza"). A store that already exists has to be updated
        // instead of being created again.
        $store = Store::factory()->createOne([
            'name' => 'Magazine Luiza',
            'slug' => 'magazineluiza-br',
            'domains' => [['domain' => 'magazineluiza.com.br']],
        ]);

        $this->artisan('buddy:setup-stores', ['country' => 'brazil', '--update' => true])->assertSuccessful();
        $this->artisan('buddy:setup-stores', ['country' => 'brazil', '--update' => true])->assertSuccessful();

        $this->assertSame(1, Store::query()->where('name', 'Magazine Luiza')->count());
        $this->assertSame('vtex', $store->fresh()->scraper_service);
    }

    public function test_it_keeps_the_stores_that_already_exist(): void
    {
        $this->artisan('buddy:setup-stores', ['country' => 'brazil'])->assertSuccessful();

        $store = Store::query()->where('slug', 'kabum')->first();

        $this->assertNotNull($store);

        $store->update(['name' => 'KaBuM了我的']);

        $this->artisan('buddy:setup-stores', ['country' => 'brazil'])->assertSuccessful();

        $this->assertSame('KaBuM了我的', Store::query()->where('slug', 'kabum')->first()->name);
        $this->assertSame(1, Store::query()->where('slug', 'kabum')->count());
    }

    public function test_it_updates_the_stores_when_it_is_asked_to(): void
    {
        $this->artisan('buddy:setup-stores', ['country' => 'brazil'])->assertSuccessful();

        $store = Store::query()->where('slug', 'kabum')->first();

        $this->assertNotNull($store);

        $store->update(['name' => 'KaBuM meu']);

        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--update' => true,
        ])->assertSuccessful();

        $this->assertSame('KaBuM', Store::query()->where('slug', 'kabum')->first()->name);
    }

    public function test_it_creates_the_coupon_of_the_provider(): void
    {
        $this->artisan('buddy:setup-stores', [
            'country' => 'brazil',
            '--coupon' => 'AMDNATALINO',
        ])->assertSuccessful();

        $instance = ScraperProviderInstance::query()->where('key', 'kabum')->first();

        $this->assertNotNull($instance);
        $this->assertSame('AMDNATALINO', data_get($instance->settings, 'coupon'));
    }

    public function test_it_creates_the_stores_of_every_country(): void
    {
        $this->artisan('buddy:setup-stores', ['country' => 'all'])->assertSuccessful();

        $this->assertDatabaseHas('scraper_provider_instances', ['key' => 'mercadolivre']);
        $this->assertDatabaseHas('scraper_provider_instances', ['key' => 'vtex']);
        $this->assertDatabaseHas('scraper_provider_instances', ['key' => 'kabum']);
        $this->assertDatabaseHas('scraper_provider_instances', ['key' => 'shopify']);

        $this->assertSame(1, Store::query()->where('slug', 'drogasil')->count());
        $this->assertSame(1, Store::query()->where('slug', 'flipkart')->count());
    }

    public function test_it_fails_for_a_country_without_stores(): void
    {
        $this->artisan('buddy:setup-stores', ['country' => 'nowhere'])->assertFailed();
    }
}
