<?php

namespace App\Services\Scrapers\Providers;

use App\Enums\ScraperProviderCost;
use App\Enums\ScraperProviderKind;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Jez500\WebScraperForLaravel\WebScraperInterface;

/**
 * A retailer that publishes its own product API, so the price comes from the API
 * instead of the page HTML.
 *
 * A store picks the provider as its scraper service and gives it its own settings
 * as store options, one key=value per line:
 *
 *     zip_code=01310-100
 *     coupon=CUPOM10
 *
 * Only the keys the provider declares in storeOptionKeys() are read; any other key
 * is ignored, so a store cannot change a setting the provider does not support.
 *
 * A provider instance holds the defaults for the options, so a CEP can be set once
 * for every store of the retailer and changed per store when needed.
 */
abstract class StoreApiProvider extends AbstractScraperProvider
{
    /**
     * The store options of the scrape that is under way.
     *
     * @var array<string, mixed>
     */
    protected array $scrapeOptions = [];

    /**
     * The cookies of the store of the scrape that is under way.
     */
    protected string $scrapeCookies = '';

    /**
     * Take the store options of this scrape.
     *
     * The registry hands out a copy of the provider for every request, so the
     * options never leak into another scrape.
     *
     * @param  array<string, mixed>  $options
     */
    public function withOptions(array $options): static
    {
        $this->scrapeOptions = array_intersect_key($options, array_flip($this->storeOptionKeys()));

        return $this;
    }

    /**
     * Take the cookies of the store of this scrape.
     *
     * A store that only answers a session of a buyer, such as a marketplace
     * that blocks a request without a session, needs the cookies of the store.
     */
    public function withCookies(?string $cookies): static
    {
        $this->scrapeCookies = trim((string) $cookies);

        return $this;
    }

    /**
     * The cookies of the store of this scrape.
     */
    public function cookies(): string
    {
        return $this->scrapeCookies;
    }

    /**
     * A store option of this scrape, falling back to the provider default.
     *
     * The store option wins over the instance setting, so one store can use a
     * different CEP than the other stores of the same retailer.
     */
    public function option(string $name, ?string $default = null): ?string
    {
        $value = $this->scrapeOptions[$name] ?? $this->setting($name, $default);

        if (! is_string($value)) {
            return $default;
        }

        $value = trim($value);

        return $value === '' ? $default : $value;
    }

    /**
     * The store options of the scrape that is under way.
     *
     * @return array<string, mixed>
     */
    public function scrapeOptions(): array
    {
        return $this->scrapeOptions;
    }

    /**
     * Read the product from the store API.
     *
     * @param  string  $url  The product URL of the scrape.
     * @return array<string, mixed>|null The product data, or null when the API has no product for the URL.
     */
    abstract public function fetchProduct(string $url): ?array;

    /**
     * The message for a URL this provider cannot read.
     */
    public function unsupportedUrlMessage(): string
    {
        return __('This scraper provider cannot read this URL');
    }

    /**
     * The message for a URL the API has no product for.
     */
    public function productNotFoundMessage(): string
    {
        return __('The store API has no product for this URL');
    }

    /**
     * The API returns the product as JSON, not the page HTML.
     */
    public function returnsHtml(): bool
    {
        return false;
    }

    /**
     * The API gives the price as a plain number such as "1299.99".
     */
    public function returnsNumericPrice(): bool
    {
        return true;
    }

    /**
     * The public store APIs cost nothing per request.
     */
    public function isBilled(): bool
    {
        return false;
    }

    protected function kind(): ScraperProviderKind
    {
        return ScraperProviderKind::ProductData;
    }

    protected function cost(): ScraperProviderCost
    {
        return ScraperProviderCost::Free;
    }

    /**
     * The public store APIs need no key, so there is nothing to configure for
     * them to work.
     */
    public function isConfigured(): bool
    {
        return true;
    }

    public function secretFields(): array
    {
        return [];
    }

    public function makeScraper(): WebScraperInterface
    {
        return new StoreApiScraper($this);
    }

    /**
     * The store options this provider reads: the HTTP proxy the requests go
     * through. Every provider of a store API reads it, because a store that
     * blocks a data centre connection needs a residential proxy.
     *
     * @return array<int, string>
     */
    public function storeOptionKeys(): array
    {
        return ['proxy_url'];
    }

    /**
     * The defaults of the store options, so a CEP or a coupon can be set once
     * for every store of the retailer.
     *
     * @return array<int, Component>
     */
    public function settingsFields(): array
    {
        return [
            $this->proxyUrlField(),
        ];
    }

    /**
     * The default HTTP proxy of the stores of the retailer.
     */
    protected function proxyUrlField(): Component
    {
        return TextInput::make('proxy_url')
            ->label(__('Default HTTP proxy'))
            ->placeholder('http://host:port')
            ->helperText(__('The HTTP proxy the requests of the provider go through, for example a residential proxy service. A store can set its own proxy in the store options.'));
    }

    /**
     * The HTTP proxy the requests of the provider go through, or null when the
     * provider talks to the store directly.
     */
    protected function proxyUrl(): ?string
    {
        $url = trim((string) $this->option('proxy_url'));

        if ($url === '' || preg_match('~^https?://[^\s/]+$~i', $url) !== 1) {
            return null;
        }

        return $url;
    }

    /**
     * The options of the HTTP client: the proxy of the store, when it has one.
     *
     * @return array<string, mixed>
     */
    protected function requestOptions(): array
    {
        $proxy = $this->proxyUrl();

        return $proxy === null ? [] : ['proxy' => $proxy];
    }

    /**
     * The default CEP of the stores of the retailer.
     */
    protected function zipCodeField(): Component
    {
        return TextInput::make('zip_code')
            ->label(__('Default CEP'))
            ->placeholder('01310-100')
            ->helperText(__('The CEP used for the shipping cost and the delivery check. A store can set its own CEP in the store options.'));
    }

    /**
     * The default coupon of the stores of the retailer.
     */
    protected function couponField(): Component
    {
        return TextInput::make('coupon')
            ->label(__('Default coupon'))
            ->helperText(__('The coupon code used for the price. A store can set its own coupon in the store options.'));
    }
}
