<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\StoreApiProvider;
use Illuminate\Support\Facades\Http;

/**
 * A Shopify store through the public JSON of the product.
 *
 * A Shopify store answers with the product as JSON when the URL of the product
 * gets the .js extension, so the price, the stock and the variants are read
 * without the HTML of the page.
 */
class ShopifyProvider extends StoreApiProvider
{
    public function typeKey(): string
    {
        return 'shopify';
    }

    public function typeLabel(): string
    {
        return 'Shopify';
    }

    public function description(): string
    {
        return __('Read the price from the public JSON of a Shopify store, with the price of the variant of the URL.');
    }

    protected function monogram(): string
    {
        return 'SH';
    }

    protected function colour(): string
    {
        return '#7AB55C';
    }

    protected function sites(): ?array
    {
        return null;
    }

    /**
     * The store options this provider reads.
     */
    public function storeOptionKeys(): array
    {
        return [];
    }

    public function supportsUrl(string $url): bool
    {
        return $this->productUrl($url) !== null;
    }

    /**
     * Read the product of the JSON of the store.
     *
     * @return array<string, mixed>|null
     */
    public function fetchProduct(string $url): ?array
    {
        $productUrl = $this->productUrl($url);

        if ($productUrl === null) {
            return null;
        }

        $product = $this->get($productUrl.'.js');

        if ($product === null) {
            return null;
        }

        $variant = $this->variant($product, $url);

        $price = (float) data_get($variant, 'price', 0) / 100;
        $listPrice = data_get($variant, 'compare_at_price');

        if ($price <= 0) {
            $price = (float) data_get($product, 'price', 0) / 100;
        }

        // A store that answers with an empty or an unknown JSON has no
        // product, so there is no price to follow.
        if (blank(data_get($product, 'title')) || $price <= 0) {
            return null;
        }

        return [
            'title' => data_get($product, 'title'),
            'description' => data_get($product, 'description'),
            'price' => $price,
            'list_price' => is_numeric($listPrice) ? (float) $listPrice / 100 : null,
            'currency' => 'BRL',
            'availability' => data_get($variant, 'available') ? 'in_stock' : 'out_of_stock',
            'image' => $this->image($product),
            'variant' => [
                'id' => data_get($variant, 'id'),
                'title' => data_get($variant, 'title'),
                'sku' => data_get($variant, 'sku'),
            ],
            'vendor' => data_get($product, 'vendor'),
            'product_id' => data_get($product, 'id'),
        ];
    }

    /**
     * The variant of the URL, or the first variant of the product.
     *
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>
     */
    protected function variant(array $product, string $url): array
    {
        $variantId = $this->variantId($url);
        $variants = data_get($product, 'variants', []);

        if (! is_array($variants)) {
            return [];
        }

        foreach ($variants as $variant) {
            if (! is_array($variant)) {
                continue;
            }

            if ($variantId !== null && (string) data_get($variant, 'id') === $variantId) {
                return $variant;
            }
        }

        $first = $variants[0] ?? [];

        return is_array($first) ? $first : [];
    }

    /**
     * The variant id of the URL.
     */
    protected function variantId(string $url): ?string
    {
        $query = parse_url($url, PHP_URL_QUERY);

        if (! is_string($query)) {
            return null;
        }

        parse_str($query, $parameters);

        $variant = $parameters['variant'] ?? null;

        return is_string($variant) && $variant !== '' ? $variant : null;
    }

    /**
     * The image of the product.
     *
     * @param  array<string, mixed>  $product
     */
    protected function image(array $product): ?string
    {
        $image = data_get($product, 'image') ?? data_get($product, 'featured_image');

        return is_string($image) && $image !== '' ? $image : null;
    }

    /**
     * The URL of the product, without the query and the .js extension.
     */
    protected function productUrl(string $url): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        $path = $parts['path'] ?? '';

        if (! str_contains($path, '/products/')) {
            return null;
        }

        $path = preg_replace('/\.js$/', '', $path);

        if (! is_string($path) || $path === '') {
            return null;
        }

        return $parts['scheme'].'://'.$parts['host'].$path;
    }

    /**
     * A GET on the API of the store, or null when it fails.
     *
     * @return array<string, mixed>|null
     */
    protected function get(string $url): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => 'PriceBuddy/1.0'])
                ->timeout(20)
                ->get($url);
        } catch (\Throwable $e) {
            logger()->warning('Shopify request failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            logger()->warning('Shopify error', ['url' => $url, 'status' => $response->status()]);

            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }
}
