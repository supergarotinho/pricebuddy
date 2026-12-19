<?php

namespace App\Services\Scrapers\Providers;

use App\Exceptions\UnsafeUrlException;
use App\Services\Scrapers\PublicUrlGuard;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Jez500\WebScraperForLaravel\AbstractWebScraper;

/**
 * Reads a product through a StoreApiProvider: the provider calls the store API
 * and the result becomes the body, so the JSON strategy reads any field of the
 * product and getSchemaOrg() gives a schema.org Product of it.
 *
 * The store options of the scrape, such as the CEP and the coupon, are part of
 * the cache key, so a scrape with another CEP does not read the cached price of
 * another CEP.
 */
class StoreApiScraper extends AbstractWebScraper
{
    /**
     * The most characters of an error detail that the error message shows.
     */
    protected const int MAX_DETAIL_LENGTH = 200;

    public function __construct(protected StoreApiProvider $provider)
    {
        parent::__construct();

        if ($provider->requestTimeout() !== null) {
            $this->setRequestTimeout($provider->requestTimeout());
        }
    }

    /**
     * Take the store options of this scrape.
     *
     * @param  array<string, mixed>  $options
     */
    public function setOptions(array $options): static
    {
        $this->provider->withOptions($options);

        return $this;
    }

    /**
     * Take the cookies of the store, so the provider can send them.
     */
    public function setCookies(string $cookies): static
    {
        parent::setCookies($cookies);

        $this->provider->withCookies($cookies);

        return $this;
    }

    public function get(): static
    {
        $this->body = '';

        try {
            resolve(PublicUrlGuard::class)->assertPublic((string) $this->url);
        } catch (UnsafeUrlException $e) {
            $this->errors[] = ['message' => $e->getMessage(), 'code' => 0];
            logger()->warning('Refused to scrape URL', ['url' => $e->url, 'reason' => $e->reason]);

            return $this;
        }

        if (! $this->provider->supportsUrl((string) $this->url)) {
            $this->errors[] = ['message' => $this->provider->unsupportedUrlMessage(), 'code' => 0];

            return $this;
        }

        $cacheKey = $this->requestCacheKey();

        if ($this->useCache && is_string($cached = Cache::get($cacheKey))) {
            $this->body = $cached;

            return $this;
        }

        $product = $this->provider->fetchProduct((string) $this->url);

        if ($product === null) {
            $this->errors[] = ['message' => $this->provider->productNotFoundMessage(), 'code' => 0];
            logger()->error('Scraper provider found no product', [
                'provider' => $this->provider->key(),
                'url' => (string) $this->url,
            ]);

            return $this;
        }

        $this->body = json_encode($product, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($this->useCache) {
            Cache::put($cacheKey, $this->body, now()->addMinutes($this->cacheMinsTtl));
        }

        return $this;
    }

    /**
     * The cache key: the provider key, the URL and the store options of the
     * scrape. Tracking params on the product URL do not change it.
     */
    public function requestCacheKey(): string
    {
        return $this->getCacheKey($this->provider->key().':'.md5((string) json_encode([
            'url' => $this->url,
            'options' => $this->provider->scrapeOptions(),
        ])));
    }

    /**
     * One schema.org Product of the product the API returned, so the schema.org
     * strategy reads the title, the price, the image and the availability.
     */
    public function getSchemaOrg(): \Illuminate\Support\Collection
    {
        $data = json_decode($this->body, true);

        if (! is_array($data)) {
            return collect();
        }

        $title = data_get($data, 'title');

        if (blank($title)) {
            return collect();
        }

        return collect([[
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => $title,
            'description' => data_get($data, 'description'),
            'image' => data_get($data, 'image'),
            'offers' => [
                '@type' => 'Offer',
                'price' => data_get($data, 'price'),
                'priceCurrency' => data_get($data, 'currency'),
                'availability' => $this->availabilityValue($data),
            ],
        ]]);
    }

    /**
     * The availability of the product as a schema.org ItemAvailability value.
     *
     * @param  array<string, mixed>  $data
     */
    protected function availabilityValue(array $data): string
    {
        $availability = (string) data_get($data, 'availability', '');

        return match ($availability) {
            'in_stock', 'InStock' => 'https://schema.org/InStock',
            'out_of_stock', 'OutOfStock' => 'https://schema.org/OutOfStock',
            'pre_order', 'PreOrder' => 'https://schema.org/PreOrder',
            'back_order', 'BackOrder' => 'https://schema.org/BackOrder',
            'discontinued', 'Discontinued' => 'https://schema.org/Discontinued',
            default => 'https://schema.org/InStock',
        };
    }

    /**
     * The error detail of an API error, for the log entry.
     */
    protected function truncateDetail(string $detail): string
    {
        return Str::limit($detail, self::MAX_DETAIL_LENGTH);
    }
}
