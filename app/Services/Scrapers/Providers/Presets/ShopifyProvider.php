<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\StoreApiProvider;
use Illuminate\Http\Client\Response;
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
    /**
     * The browser the store sees.
     */
    protected const string USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    /**
     * How long the provider waits before it asks a rate limited store again.
     */
    protected const int RETRY_MICROSECONDS = 1500000;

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
        return parent::storeOptionKeys();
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

        $product = $this->jsonProduct($productUrl.'.js');

        // The JSON of the store is rate limited, and a store can turn it off.
        // The other JSON of the product is the same data in another route, and
        // the page of the product carries it as well, so they are the fallback.
        if ($product === null) {
            $product = $this->jsonProduct($productUrl.'.json');
        }

        if ($product === null) {
            $product = $this->pageProduct($productUrl);

            if ($product === null) {
                return null;
            }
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
     * The product of a JSON route of the store.
     *
     * The ".js" route answers with the product itself and the ".json" route
     * answers with the product inside a "product" key.
     *
     * @return array<string, mixed>|null
     */
    protected function jsonProduct(string $url): ?array
    {
        $data = $this->get($url);

        if ($data === null) {
            return null;
        }

        $product = data_get($data, 'product');

        return is_array($product) ? $product : $data;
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
     * The product of the page of the store, read from its Schema.org data.
     *
     * @return array<string, mixed>|null
     */
    protected function pageProduct(string $url): ?array
    {
        $html = $this->page($url);

        if ($html === null) {
            return null;
        }

        $schema = $this->jsonLdProduct($html);

        if ($schema === null) {
            return null;
        }

        $price = $this->schemaPrice($schema);

        if ($price <= 0) {
            return null;
        }

        // The JSON of the store holds the price in cents, so the data of the
        // page is read the same way.
        $cents = (int) round($price * 100);

        return [
            'title' => data_get($schema, 'name'),
            'description' => data_get($schema, 'description'),
            'price' => $cents,
            'vendor' => data_get($schema, 'brand.name'),
            'image' => $this->schemaImage($schema),
            'variants' => [[
                'id' => null,
                'title' => null,
                'sku' => data_get($schema, 'sku'),
                'price' => $cents,
                'compare_at_price' => null,
                'available' => $this->schemaAvailability($schema) === 'in_stock',
            ]],
        ];
    }

    /**
     * The Product of the Schema.org data of the page.
     *
     * @return array<string, mixed>|null
     */
    protected function jsonLdProduct(string $html): ?array
    {
        preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $matches);

        foreach ($matches[1] as $block) {
            $data = json_decode(trim($block), true);

            if (! is_array($data)) {
                continue;
            }

            $nodes = isset($data['@graph']) && is_array($data['@graph']) ? $data['@graph'] : [$data];

            foreach ($nodes as $node) {
                if (! is_array($node)) {
                    continue;
                }

                $types = array_map(fn (mixed $type): string => strtolower((string) $type), (array) data_get($node, '@type'));

                if (in_array('product', $types, true)) {
                    return $node;
                }
            }
        }

        return null;
    }

    /**
     * The price of the product of the Schema.org data.
     *
     * @param  array<string, mixed>  $schema
     */
    protected function schemaPrice(array $schema): float
    {
        $value = data_get($schema, 'offers.lowPrice')
            ?? data_get($schema, 'offers.price')
            ?? data_get($schema, 'offers.0.price')
            ?? data_get($schema, 'offers.priceSpecification.price');

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * Whether the product of the Schema.org data can be bought.
     *
     * @param  array<string, mixed>  $schema
     */
    protected function schemaAvailability(array $schema): string
    {
        $value = data_get($schema, 'offers.availability') ?? data_get($schema, 'offers.0.availability');

        if (! is_string($value)) {
            return 'in_stock';
        }

        return str_contains(strtolower($value), 'outofstock') ? 'out_of_stock' : 'in_stock';
    }

    /**
     * The image of the product of the Schema.org data.
     *
     * @param  array<string, mixed>  $schema
     */
    protected function schemaImage(array $schema): ?string
    {
        $image = data_get($schema, 'image');

        if (is_string($image)) {
            return $image;
        }

        foreach ((array) $image as $item) {
            if (is_string($item) && $item !== '') {
                return $item;
            }
        }

        return null;
    }

    /**
     * The page of the product, or null when it fails.
     */
    protected function page(string $url): ?string
    {
        $response = $this->request($url, 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 25);

        if ($response === null) {
            return null;
        }

        // A store that rate limits the request answers 429 and answers again a
        // moment later.
        if ($response->status() === 429) {
            usleep(self::RETRY_MICROSECONDS);

            $response = $this->request($url, 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 25);
        }

        if ($response === null || ! $response->successful()) {
            logger()->warning('Shopify page error', ['url' => $url, 'status' => $response?->status()]);

            return null;
        }

        return $response->body();
    }

    /**
     * A GET on the API of the store, or null when it fails.
     *
     * @return array<string, mixed>|null
     */
    protected function get(string $url): ?array
    {
        $response = $this->request($url, 'application/json', 20);

        if ($response === null) {
            return null;
        }

        // The JSON of the store is rate limited, and a store that answers 429
        // answers again a moment later.
        if ($response->status() === 429) {
            usleep(self::RETRY_MICROSECONDS);

            $response = $this->request($url, 'application/json', 20);
        }

        if ($response === null || ! $response->successful()) {
            logger()->warning('Shopify error', ['url' => $url, 'status' => $response?->status()]);

            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * A GET on the store, with the headers of a browser.
     *
     * A store that answers a request of a bot with a 429 answers a browser
     * with the product.
     */
    protected function request(string $url, string $accept, int $timeout): ?Response
    {
        try {
            return Http::withHeaders([
                'User-Agent' => self::USER_AGENT,
                'Accept' => $accept,
                'Accept-Language' => 'pt-BR,pt;q=0.9',
            ])
                ->withOptions($this->requestOptions())
                ->timeout($timeout)
                ->get($url);
        } catch (\Throwable $e) {
            logger()->warning('Shopify request failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }
}
