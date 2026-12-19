<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\ShopeeProvider;
use ReflectionMethod;
use Tests\TestCase;

class StoreApiProviderTest extends TestCase
{
    /**
     * The options the HTTP client of the provider uses.
     *
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function requestOptions(ShopeeProvider $provider, array $options): array
    {
        $provider->withOptions($options);

        $method = new ReflectionMethod($provider, 'requestOptions');
        $method->setAccessible(true);

        return $method->invoke($provider);
    }

    public function test_the_cookies_of_the_store_reach_the_provider(): void
    {
        $provider = new ShopeeProvider;
        $scraper = $provider->makeScraper();

        $this->assertSame('', $provider->cookies());

        $scraper->setCookies('SPC_F=abc; csrftoken=def');

        $this->assertSame('SPC_F=abc; csrftoken=def', $provider->cookies());
    }

    public function test_without_a_proxy_the_provider_talks_to_the_store_directly(): void
    {
        $provider = new ShopeeProvider;

        $this->assertSame([], $this->requestOptions($provider, []));
        $this->assertSame([], $this->requestOptions($provider, ['zip_code' => '01310-100']));
    }

    public function test_the_proxy_of_the_store_is_used(): void
    {
        $provider = new ShopeeProvider;

        $this->assertSame(
            ['proxy' => 'http://177.30.57.244:5050'],
            $this->requestOptions($provider, ['proxy_url' => 'http://177.30.57.244:5050']),
        );
    }

    public function test_a_proxy_that_is_not_a_url_is_ignored(): void
    {
        $provider = new ShopeeProvider;

        $this->assertSame([], $this->requestOptions($provider, ['proxy_url' => 'not a url']));
        $this->assertSame([], $this->requestOptions($provider, ['proxy_url' => '   ']));
    }

    public function test_every_provider_of_a_store_api_reads_the_proxy(): void
    {
        foreach (['mercadolivre', 'vtex', 'kabum', 'shopify', 'shopee', 'aliexpress'] as $key) {
            $class = 'App\\Services\\Scrapers\\Providers\\Presets\\'.ucfirst($key).'Provider';

            $this->assertTrue(class_exists($class), $class.' does not exist');

            $provider = new $class;

            $this->assertContains('proxy_url', $provider->storeOptionKeys(), $class.' does not read the proxy');
        }
    }
}
