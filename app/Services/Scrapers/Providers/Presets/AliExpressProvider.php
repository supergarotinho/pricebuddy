<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\StoreApiProvider;
use Illuminate\Support\Facades\Http;

/**
 * AliExpress through the data of its product page.
 *
 * The page of a product carries the data of the product, with the price of
 * the product and the tax of the import. The price that is followed is the
 * price of the product itself, and not the price of a first order, and the
 * tax is added to it when the product does not come from Brazil.
 */
class AliExpressProvider extends StoreApiProvider
{
    /**
     * The pages of AliExpress in Brazil.
     */
    protected const string SITE = 'https://pt.aliexpress.com';

    /**
     * The keys of the page that hold the data of the product.
     *
     * @var array<int, string>
     */
    protected const array DATA_KEYS = [
        'window._d_c_.DCData = ',
        'window.runParams = ',
        'window._d_c_.DCData=',
    ];

    public function typeKey(): string
    {
        return 'aliexpress';
    }

    public function typeLabel(): string
    {
        return 'AliExpress';
    }

    public function description(): string
    {
        return __('Read the price from the data of the AliExpress product page. The tax of the import is added when the product does not come from Brazil.');
    }

    protected function monogram(): string
    {
        return 'AE';
    }

    protected function colour(): string
    {
        return '#E62E04';
    }

    protected function sites(): ?array
    {
        return ['aliexpress.com', 'pt.aliexpress.com'];
    }

    /**
     * The store options this provider reads: the CEP of the shipping.
     */
    public function storeOptionKeys(): array
    {
        return ['zip_code'];
    }

    public function supportsUrl(string $url): bool
    {
        return $this->itemId($url) !== null;
    }

    /**
     * Read the product of the page.
     *
     * @return array<string, mixed>|null
     */
    public function fetchProduct(string $url): ?array
    {
        $itemId = $this->itemId($url);

        if ($itemId === null) {
            return null;
        }

        $html = $this->fetch($url);

        if ($html === null) {
            return null;
        }

        $data = $this->pageData($html);

        if ($data === null) {
            return null;
        }

        $price = $this->price($data);

        if ($price <= 0) {
            return null;
        }

        $tax = $this->tax($data);
        $shipping = $this->shipping($data);

        return [
            'title' => $this->title($data),
            'description' => $this->productDescription($data),
            'price' => round($price + $tax, 2),
            'product_price' => $price,
            'currency' => 'BRL',
            'availability' => $this->available($data) ? 'in_stock' : 'out_of_stock',
            'image' => $this->image($data),
            'shipping' => $shipping,
            'tax' => $tax,
            'tax_applied' => $tax > 0,
            'item_id' => $itemId,
            'zip_code' => $this->zipCode(),
        ];
    }

    /**
     * The item id of a product URL.
     */
    protected function itemId(string $url): ?string
    {
        if (preg_match('#/item/(\d+)\.html#', $url, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * The data of the product in the page.
     *
     * @return array<string, mixed>|null
     */
    protected function pageData(string $html): ?array
    {
        foreach (self::DATA_KEYS as $key) {
            $position = strpos($html, $key);

            if ($position === false) {
                continue;
            }

            $json = $this->balanced($html, $position + strlen($key));

            if ($json === null) {
                continue;
            }

            $data = json_decode($json, true);

            if (is_array($data)) {
                return $data;
            }
        }

        return null;
    }

    /**
     * The JSON that starts at a position, up to its closing brace.
     */
    protected function balanced(string $html, int $start): ?string
    {
        $depth = 0;
        $length = strlen($html);

        // The JSON can start after a space or a line break.
        while ($start < $length && ctype_space($html[$start])) {
            $start++;
        }

        for ($i = $start; $i < $length; $i++) {
            $char = $html[$i];

            if ($char === '{') {
                $depth++;

                continue;
            }

            if ($char === '}') {
                $depth--;

                if ($depth === 0) {
                    return substr($html, $start, $i - $start + 1);
                }
            }
        }

        return null;
    }

    /**
     * The price of the product, without the price of a first order.
     *
     * @param  array<string, mixed>  $data
     */
    protected function price(array $data): float
    {
        foreach (['formatedPrice', 'formattedPrice', 'price', 'formatedMinPrice', 'minPrice'] as $key) {
            $value = $this->find($data, [$key]);

            if (is_numeric($value) && (float) $value > 0) {
                return (float) $value;
            }
        }

        return 0.0;
    }

    /**
     * The tax of the import.
     *
     * @param  array<string, mixed>  $data
     */
    protected function tax(array $data): float
    {
        foreach (['taxAmount', 'tax', 'customsFee', 'importTax'] as $key) {
            $value = $this->find($data, [$key]);

            if (is_array($value)) {
                foreach (['amount', 'value', 'total'] as $inner) {
                    $inner_value = data_get($value, $inner);

                    if (is_numeric($inner_value) && (float) $inner_value > 0) {
                        return (float) $inner_value;
                    }
                }

                continue;
            }

            if (is_numeric($value) && (float) $value > 0) {
                return (float) $value;
            }
        }

        return 0.0;
    }

    /**
     * The shipping of the CEP.
     *
     * @param  array<string, mixed>  $data
     * @return array{cost: float, description: ?string, delivery_days: ?int}
     */
    protected function shipping(array $data): array
    {
        $cost = $this->find($data, ['shippingCost', 'freightPrice', 'shippingFee']);

        return [
            'cost' => is_numeric($cost) ? (float) $cost : 0.0,
            'description' => null,
            'delivery_days' => null,
        ];
    }

    /**
     * The title of the product.
     *
     * @param  array<string, mixed>  $data
     */
    protected function title(array $data): ?string
    {
        $title = $this->find($data, ['subject', 'productTitle', 'title']);

        return is_string($title) ? $title : null;
    }

    /**
     * The description of the product.
     *
     * @param  array<string, mixed>  $data
     */
    protected function productDescription(array $data): ?string
    {
        $description = $this->find($data, ['description', 'productDescription']);

        return is_string($description) ? $description : null;
    }

    /**
     * The image of the product.
     *
     * @param  array<string, mixed>  $data
     */
    protected function image(array $data): ?string
    {
        foreach (['imageUrl', 'mainImageUrl', 'image'] as $key) {
            $image = $this->find($data, [$key]);

            if (is_string($image) && $image !== '') {
                return $image;
            }
        }

        return null;
    }

    /**
     * Whether the product can be bought.
     *
     * @param  array<string, mixed>  $data
     */
    protected function available(array $data): bool
    {
        $availability = $this->find($data, ['availability', 'stock']);

        if (is_string($availability) && $availability !== '') {
            return ! str_contains(strtolower($availability), 'out');
        }

        if (is_numeric($availability)) {
            return (int) $availability > 0;
        }

        return true;
    }

    /**
     * The first value of the data that has one of the keys.
     *
     * @param  array<string, mixed>  $data
     * @param  array<int, string>  $keys
     */
    protected function find(array $data, array $keys): mixed
    {
        $fallback = null;

        foreach ($keys as $key) {
            if (! array_key_exists($key, $data)) {
                continue;
            }

            // A key that holds an object is not the value itself: the price of a
            // product is a number inside the object of the price.
            if (is_array($data[$key])) {
                $fallback ??= $data[$key];

                continue;
            }

            return $data[$key];
        }

        foreach ($data as $value) {
            if (! is_array($value)) {
                continue;
            }

            $found = $this->find($value, $keys);

            if ($found !== null) {
                return $found;
            }
        }

        return $fallback;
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
     * The page of the product.
     */
    protected function fetch(string $url): ?string
    {
        try {
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                'Accept-Language' => 'pt-BR,pt;q=0.9',
            ])
                ->timeout(30)
                ->get($url);
        } catch (\Throwable $e) {
            logger()->warning('AliExpress page request failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            logger()->warning('AliExpress page error', ['url' => $url, 'status' => $response->status()]);

            return null;
        }

        return $response->body();
    }
}
