<?php

namespace App\Console\Commands;

use App\Enums\ScraperService;
use App\Models\ScraperProviderInstance;
use App\Models\Store;
use App\Services\Scrapers\Providers\ScraperProviderRegistry;
use Database\Seeders\StoreSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Sets up the stores of a country: the scraper providers the stores need and
 * the stores themselves.
 *
 * A store that uses a scraper provider needs an instance of that provider,
 * because the provider is what reads the price. The plain
 * "buddy:create-stores" command only creates the stores, so a store of a
 * provider would have no provider to use.
 */
class SetupStores extends Command
{
    const COMMAND = 'buddy:setup-stores';

    /**
     * The name and signature of the console command.
     */
    protected $signature = self::COMMAND
        .' {country : The country to set up, for example "brazil"}'
        .' {--update : Update the stores that already exist}'
        .' {--cep= : The CEP of the shipping cost, for example 01310-100}'
        .' {--city= : The city the shipping is calculated for, for example Salvador}'
        .' {--coupon= : The coupon of the stores that use one}'
        .' {--proxy= : The HTTP proxy the requests of the providers go through, for example http://177.30.57.244:5050}';

    /**
     * The console command description.
     */
    protected $description = 'Create the scraper providers and the stores of a country';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $country = $this->argument('country');

        try {
            $stores = $this->stores($country);
        } catch (\Throwable $e) {
            $this->error('No stores for "'.$country.'".');

            return self::FAILURE;
        }

        foreach ($this->providerTypes($stores) as $type) {
            $this->createProvider($type);
        }

        foreach ($stores as $storeData) {
            $slug = $storeData['slug'] ?? Str::slug($storeData['name']);
            $attributes = $this->attributes($storeData);

            $store = $this->existingStore($storeData, $slug);

            if ($store instanceof Store) {
                if ($this->option('update')) {
                    $store->update($attributes);
                    $this->components->twoColumnDetail('Updated', $storeData['name']);
                } else {
                    $this->components->twoColumnDetail('Skipped', $storeData['name']);
                }

                continue;
            }

            Store::factory()->createOne($attributes);
            $this->components->twoColumnDetail('Created', $storeData['name']);
        }

        $this->newLine();
        $this->info('The stores are ready. Test each store with its test URL before you add products.');

        return self::SUCCESS;
    }

    /**
     * The store of this preset that already exists, or null.
     *
     * The slug of a store is written by the model from its name, so the slug
     * of the preset is not always the slug of the store: "Magazine Luiza" is
     * "magazine-luiza" and the preset says "magazineluiza-br". A store is
     * looked up by the slug of the preset, by the slug of its name, by its name
     * and by its domains, so a store that already exists is updated instead of
     * being created again.
     *
     * @param  array<string, mixed>  $storeData
     */
    protected function existingStore(array $storeData, string $slug): ?Store
    {
        $name = (string) $storeData['name'];
        $domains = collect($storeData['domains'] ?? [])
            ->pluck('domain')
            ->filter()
            ->all();

        return Store::query()
            ->where('slug', $slug)
            ->orWhere('slug', Str::slug($name))
            ->orWhere('name', $name)
            ->orWhere(fn ($query) => $query->domainFilter($domains))
            ->oldest('id')
            ->first();
    }

    /**
     * The stores of the country, or the stores of every country for "all".
     *
     * @return array<int, array<string, mixed>>
     */
    protected function stores(string $country): array
    {
        if ($country !== 'all') {
            return StoreSeeder::getStoreData($country);
        }

        $stores = [];

        foreach (StoreSeeder::getAllCountries() as $name) {
            $stores = array_merge($stores, StoreSeeder::getStoreData($name));
        }

        return $stores;
    }

    /**
     * The scraper provider types the stores use.
     *
     * @param  array<int, array<string, mixed>>  $stores
     * @return array<int, string>
     */
    protected function providerTypes(array $stores): array
    {
        $types = [];

        foreach ($stores as $store) {
            $service = data_get($store, 'settings.scraper_service');

            if (! is_string($service) || $service === '') {
                continue;
            }

            if (in_array($service, ScraperService::values(), true)) {
                continue;
            }

            $types[] = $service;
        }

        return array_values(array_unique($types));
    }

    /**
     * Create the instance of a scraper provider, or update its settings.
     */
    protected function createProvider(string $type): void
    {
        $registry = resolve(ScraperProviderRegistry::class);
        $provider = $registry->type($type);

        if ($provider === null) {
            $this->warn('The scraper provider "'.$type.'" is not registered, so its stores will not work.');

            return;
        }

        $settings = [];

        if ($this->option('cep') !== null) {
            $settings['zip_code'] = $this->option('cep');
        }

        if ($this->option('city') !== null) {
            $settings['city'] = $this->option('city');
        }

        if ($this->option('coupon') !== null) {
            $settings['coupon'] = $this->option('coupon');
        }

        // A store that blocks a data centre connection is read through a
        // residential proxy, so the provider holds the proxy of every store of
        // the retailer.
        if ($this->option('proxy') !== null) {
            $settings['proxy_url'] = $this->option('proxy');
        }

        $instance = ScraperProviderInstance::query()->where('key', $type)->first();

        if ($instance instanceof ScraperProviderInstance) {
            if ($settings !== []) {
                $instance->update(['settings' => array_merge((array) $instance->settings, $settings)]);
            }

            $this->components->twoColumnDetail('Provider ready', $provider->typeLabel());

            return;
        }

        ScraperProviderInstance::query()->create([
            'key' => $type,
            'type' => $type,
            'name' => $provider->typeLabel(),
            'enabled' => true,
            'settings' => $settings,
        ]);

        $this->components->twoColumnDetail('Provider created', $provider->typeLabel());
    }

    /**
     * The attributes of a store, with the CEP and the coupon of the command.
     *
     * @param  array<string, mixed>  $storeData
     * @return array<string, mixed>
     */
    protected function attributes(array $storeData): array
    {
        $options = (string) data_get($storeData, 'settings.scraper_service_settings', '');
        $options = $this->applyOption($options, 'zip_code', $this->option('cep'));
        $options = $this->applyOption($options, 'city', $this->option('city'));
        $options = $this->applyOption($options, 'coupon', $this->option('coupon'));

        $proxy = $this->option('proxy');

        if ($proxy !== null && $proxy !== '') {
            $service = (string) data_get($storeData, 'settings.scraper_service', '');

            // The browser of the "api" service takes the proxy as its own
            // option, and a provider that reads an API of a store reads the
            // proxy itself.
            $key = match ($service) {
                ScraperService::Api->value => 'proxy',
                ScraperService::Http->value => null,
                default => 'proxy_url',
            };

            if ($key !== null) {
                $options = $this->applyOption($options, $key, $proxy);
            }
        }

        data_set($storeData, 'settings.scraper_service_settings', $options);

        return $storeData;
    }

    /**
     * Replace the value of an option in the scraper service settings.
     */
    protected function applyOption(string $options, string $key, ?string $value): string
    {
        if ($value === null || $value === '') {
            return $options;
        }

        $lines = preg_split('/\R/', $options) ?: [];
        $found = false;

        foreach ($lines as $index => $line) {
            if (! str_starts_with(trim($line), $key.'=')) {
                continue;
            }

            $lines[$index] = $key.'='.$value;
            $found = true;
        }

        if (! $found) {
            $lines[] = $key.'='.$value;
        }

        return implode("\n", $lines);
    }
}
