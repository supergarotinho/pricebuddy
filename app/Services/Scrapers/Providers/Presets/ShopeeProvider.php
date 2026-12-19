<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\PublicUrlGuard;
use App\Services\Scrapers\Providers\StoreApiProvider;
use Illuminate\Support\Facades\Http;

/**
 * Shopee through the API the site itself uses.
 *
 * A product of Shopee has many sellers and many variations, and the price
 * changes with the CEP, so the provider reads the product of the API, picks
 * the cheapest variation of it and adds the tax and the shipping of the CEP.
 *
 * The API is the one the site uses for its own pages. It asks for a browser,
 * so a store that is blocked needs a residential connection.
 */
class ShopeeProvider extends StoreApiProvider
{
    /**
     * The API of Shopee, on the same domain as the store.
     */
    protected const string API = 'https://shopee.com.br';

    /**
     * The cookies of the session of the browser of this scrape.
     */
    protected ?string $sessionCookies = null;

    public function typeKey(): string
    {
        return 'shopee';
    }

    public function typeLabel(): string
    {
        return 'Shopee';
    }

    public function description(): string
    {
        return __('Read the price from the API of Shopee. The cheapest variation of the product is compared and the tax and the shipping of the CEP are added.');
    }

    protected function monogram(): string
    {
        return 'SH';
    }

    protected function colour(): string
    {
        return '#EE4D2D';
    }

    protected function sites(): ?array
    {
        return ['shopee.com.br'];
    }

    /**
     * The store options this provider reads: the CEP of the shipping.
     */
    public function storeOptionKeys(): array
    {
        return array_merge(parent::storeOptionKeys(), ['zip_code']);
    }

    public function supportsUrl(string $url): bool
    {
        return $this->ids($url)['item_id'] !== null;
    }

    /**
     * Read the product of the API.
     *
     * @return array<string, mixed>|null
     */
    public function fetchProduct(string $url): ?array
    {
        $ids = $this->ids($url);

        if ($ids['item_id'] === null) {
            return null;
        }

        // Shopee answers a request without the session of a buyer with the
        // error 90309999, so the session of the browser is read first.
        $this->sessionCookies = $this->sessionCookies($url);

        $data = $this->get('/api/v4/pdp/get_pc?item_id='.$ids['item_id'].'&shop_id='.$ids['shop_id'].'&tz_offset_in_minutes=0&detail_level=0');

        $item = data_get($data, 'data.item');

        if (! is_array($item)) {
            return null;
        }

        $variations = $this->variations($item);
        $price = $this->price($item, $variations);

        if ($price <= 0) {
            return null;
        }

        $zipCode = $this->zipCode();
        $shipping = $this->shipping($ids, $zipCode);
        $tax = $this->tax($item, $data);

        return [
            'title' => data_get($item, 'name'),
            'description' => data_get($item, 'description'),
            'price' => round($price + $tax + $shipping['cost'], 2),
            'product_price' => $price,
            'list_price' => $this->listPrice($item),
            'currency' => 'BRL',
            'availability' => $this->available($item, $variations) ? 'in_stock' : 'out_of_stock',
            'image' => $this->image($item),
            'shipping' => $shipping,
            'tax' => $tax,
            'shop_id' => $ids['shop_id'],
            'item_id' => $ids['item_id'],
            'zip_code' => $zipCode,
            'variation_count' => count($variations),
            'variation' => $variations[0] ?? null,
        ];
    }

    /**
     * The shop id and the item id of a product URL.
     *
     * A URL of Shopee ends with the shop id and the item id, like
     * "-i.283048224.20599889977".
     *
     * @return array{shop_id: ?string, item_id: ?string}
     */
    protected function ids(string $url): array
    {
        if (preg_match('/-i\.(\d+)\.(\d+)/', $url, $matches) === 1) {
            return ['shop_id' => $matches[1], 'item_id' => $matches[2]];
        }

        return ['shop_id' => null, 'item_id' => null];
    }

    /**
     * The variations of the product, cheapest first.
     *
     * @param  array<string, mixed>  $item
     * @return array<int, array<string, mixed>>
     */
    protected function variations(array $item): array
    {
        $variations = [];

        foreach (data_get($item, 'models', []) as $model) {
            if (! is_array($model)) {
                continue;
            }

            $price = $this->toReais(data_get($model, 'price'));

            if ($price <= 0) {
                continue;
            }

            $variations[] = [
                'id' => data_get($model, 'modelid'),
                'name' => data_get($model, 'name'),
                'price' => $price,
                'stock' => is_numeric(data_get($model, 'stock')) ? (int) data_get($model, 'stock') : null,
                'options' => array_map(
                    fn (mixed $option): string => (string) data_get($option, 'name'),
                    array_filter((array) data_get($model, 'options', []), 'is_array'),
                ),
            ];
        }

        usort($variations, fn (array $a, array $b): int => $a['price'] <=> $b['price']);

        return $variations;
    }

    /**
     * The price of the product, the cheapest variation when it has variations.
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, array<string, mixed>>  $variations
     */
    protected function price(array $item, array $variations): float
    {
        if ($variations !== []) {
            return $variations[0]['price'];
        }

        foreach (['price', 'price_min', 'price_before_discount'] as $field) {
            $price = $this->toReais(data_get($item, $field));

            if ($price > 0) {
                return $price;
            }
        }

        return 0.0;
    }

    /**
     * The price before the discount of the shop.
     *
     * @param  array<string, mixed>  $item
     */
    protected function listPrice(array $item): ?float
    {
        foreach (['raw_normal_price', 'price_before_discount'] as $field) {
            $price = $this->toReais(data_get($item, $field));

            if ($price > 0) {
                return $price;
            }
        }

        return null;
    }

    /**
     * The tax of the product.
     *
     * A product that comes from abroad pays an import tax, which Shopee adds
     * to the price. A product that is sold in Brazil does not pay it.
     *
     * @param  array<string, mixed>  $item
     * @param  array<string, mixed>  $data
     */
    protected function tax(array $item, array $data): float
    {
        foreach (['tax_info', 'tax', 'tax_fee'] as $field) {
            $tax = data_get($item, $field);

            if (is_array($tax)) {
                foreach (['amount', 'value', 'total'] as $key) {
                    $value = $this->toReais(data_get($tax, $key));

                    if ($value > 0) {
                        return $value;
                    }
                }
            }

            if (is_numeric($tax)) {
                return $this->toReais($tax);
            }
        }

        return 0.0;
    }

    /**
     * The shipping of the CEP.
     *
     * @param  array{shop_id: ?string, item_id: ?string}  $ids
     * @return array{cost: float, description: ?string, delivery_days: ?int}
     */
    protected function shipping(array $ids, ?string $zipCode): array
    {
        $empty = ['cost' => 0.0, 'description' => null, 'delivery_days' => null];

        if ($zipCode === null) {
            return $empty;
        }

        $data = $this->get('/api/v4/logistics/calculate?item_id='.$ids['item_id'].'&shop_id='.$ids['shop_id'].'&country_code=BR&postal_code='.$zipCode);

        $cost = $this->toReais(data_get($data, 'data.cost'));

        if ($cost <= 0) {
            return $empty;
        }

        return [
            'cost' => $cost,
            'description' => data_get($data, 'data.description'),
            'delivery_days' => is_numeric(data_get($data, 'data.estimated_days'))
                ? (int) data_get($data, 'data.estimated_days')
                : null,
        ];
    }

    /**
     * Whether the product can be bought.
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, array<string, mixed>>  $variations
     */
    protected function available(array $item, array $variations): bool
    {
        foreach ($variations as $variation) {
            if ($variation['stock'] === null || $variation['stock'] > 0) {
                return true;
            }
        }

        if ($variations !== []) {
            return false;
        }

        $stock = data_get($item, 'stock');

        return ! is_numeric($stock) || (int) $stock > 0;
    }

    /**
     * The image of the product.
     *
     * @param  array<string, mixed>  $item
     */
    protected function image(array $item): ?string
    {
        foreach (data_get($item, 'images', []) as $image) {
            if (is_string($image) && $image !== '') {
                return $image;
            }
        }

        return null;
    }

    /**
     * A price of Shopee is in cents.
     */
    protected function toReais(mixed $value): float
    {
        return is_numeric($value) ? (float) $value / 100 : 0.0;
    }

    /**
     * The CEP of the store, only the digits.
     */
    protected function zipCode(): ?string
    {
        $zipCode = $this->option('zip_code');

        if ($zipCode === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $zipCode);

        return is_string($digits) && strlen($digits) === 8 ? $digits : null;
    }

    /**
     * The cookies of a session of the browser.
     *
     * Shopee answers a request without the session of a buyer with the error
     * 90309999. The browser of the scraper service is the one that can get a
     * session, and the endpoint of the browser gives back the cookies of it.
     * The cookies of the store win over them.
     */
    protected function sessionCookies(string $url): ?string
    {
        if ($this->cookies() !== '') {
            return $this->cookies();
        }

        try {
            resolve(PublicUrlGuard::class)->assertPublic($url);

            $response = Http::acceptJson()
                ->timeout(120)
                ->get(rtrim((string) config('price_buddy.scraper_api_url', 'http://scraper:3000'), '/').'/api/article', [
                    'url' => $url,
                    'wait-until' => 'domcontentloaded',
                    'sleep' => 5000,
                    'headless' => 'false',
                ]);

            $cookies = data_get($response->json(), 'cookies');

            return is_string($cookies) && $cookies !== '' ? $cookies : null;
        } catch (\Throwable $e) {
            logger()->warning('Shopee session request failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * A GET on the API of Shopee, or null when it fails.
     *
     * @return array<string, mixed>|null
     */
    protected function get(string $path): ?array
    {
        try {
            $headers = [
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                'Referer' => self::API.'/',
                'Accept-Language' => 'pt-BR,pt;q=0.9',
            ];

            // Shopee only answers a request that carries the session of a
            // buyer, so the cookies of the store, or the ones of the session
            // of the browser, are sent with the request.
            $cookies = $this->sessionCookies ?? $this->cookies();

            if ($cookies !== '') {
                $headers['Cookie'] = $cookies;
            }

            $response = Http::acceptJson()
                ->withHeaders($headers)
                ->withOptions($this->requestOptions())
                ->timeout(25)
                ->get(self::API.$path);
        } catch (\Throwable $e) {
            logger()->warning('Shopee request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            logger()->warning('Shopee API error', ['path' => $path, 'status' => $response->status()]);

            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }
}
