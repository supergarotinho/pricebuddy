<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\StoreApiProvider;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Http;

/**
 * A VTEX store through its public catalog API.
 *
 * The API is served by the store itself, on its own domain, so no account name
 * is needed. The product is found by its id, by the sku at the end of the slug
 * or by the slug of the URL, so the many URL shapes of the stores work.
 *
 * A store can sell a product with more than one seller, so every seller of the
 * product is compared and the cheapest one wins. When the store has a CEP, the
 * delivery options of the checkout API are read, so the item and the delivery
 * are both known for that CEP.
 */
class VtexProvider extends StoreApiProvider
{
    /**
     * How many sellers are compared.
     */
    protected const int MAX_OFFERS = 20;

    public function typeKey(): string
    {
        return 'vtex';
    }

    public function typeLabel(): string
    {
        return 'VTEX';
    }

    public function description(): string
    {
        return __('Read the price from the catalog API of a VTEX store. The offers of every seller are compared and the delivery options of the CEP are read.');
    }

    protected function monogram(): string
    {
        return 'VT';
    }

    protected function colour(): string
    {
        return '#0F2E4C';
    }

    protected function sites(): ?array
    {
        return null;
    }

    /**
     * The store options this provider reads: the CEP of the delivery options and
     * the name of the VTEX account of the store.
     */
    public function storeOptionKeys(): array
    {
        return array_merge(parent::storeOptionKeys(), ['zip_code', 'vtex_account']);
    }

    /**
     * The defaults of the store options: the CEP of the delivery and the
     * account of the store.
     *
     * @return array<int, Component>
     */
    public function settingsFields(): array
    {
        return [
            ...parent::settingsFields(),
            $this->zipCodeField(),
            TextInput::make('vtex_account')
                ->label(__('Default VTEX account'))
                ->helperText(__('The name of the VTEX account of the store, for example "drogariasp". The catalog API of the account is used instead of the domain of the store, which helps when the site answers a plain request with a bot protection page.')),
        ];
    }

    public function supportsUrl(string $url): bool
    {
        return $this->host($url) !== null
            && ($this->lookupKeys($url) !== [] || $this->slugs($url) !== []);
    }

    /**
     * Read the product and the offers of its sellers.
     *
     * @return array<string, mixed>|null
     */
    public function fetchProduct(string $url): ?array
    {
        $host = $this->host($url);

        if ($host === null) {
            return null;
        }

        $products = $this->find($host, $this->lookupKeys($url)) ?? $this->findBySlug($host, $this->slugs($url));

        if ($products === null || $products === []) {
            return null;
        }

        $product = is_array($products[0] ?? null) ? $products[0] : [];

        $offers = $this->offers($product);

        if ($offers === []) {
            return null;
        }

        $zipCode = $this->zipCode();
        $best = $this->bestOffer($offers);

        if ($best === null) {
            return null;
        }

        $shipping = $this->shipping($host, $best, $zipCode);

        return [
            'title' => data_get($product, 'productName') ?? data_get($best['item'], 'name'),
            'description' => data_get($product, 'description'),
            'price' => $best['price'],
            'total_price' => $best['price'] + $shipping['cost'],
            'currency' => 'BRL',
            'availability' => $best['available'] && $shipping['deliverable'] ? 'in_stock' : 'out_of_stock',
            'image' => $this->image($product, $host),
            'shipping' => $shipping,
            'seller' => [
                'id' => $best['sellerId'],
                'name' => $best['sellerName'],
            ],
            'product_id' => data_get($product, 'productId'),
            'zip_code' => $zipCode,
            'offer_count' => count($offers),
            'offers' => $offers,
        ];
    }

    /**
     * Every seller of the product, with its price and its stock.
     *
     * @param  array<string, mixed>  $product
     * @return array<int, array<string, mixed>>
     */
    protected function offers(array $product): array
    {
        $offers = [];

        foreach (data_get($product, 'items', []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            foreach (data_get($item, 'sellers', []) as $seller) {
                if (! is_array($seller)) {
                    continue;
                }

                $offer = data_get($seller, 'commertialOffer');

                if (! is_array($offer)) {
                    continue;
                }

                $price = $this->spotPrice($offer);

                if ($price <= 0) {
                    continue;
                }

                $quantity = data_get($offer, 'AvailableQuantity');
                $available = data_get($offer, 'IsAvailable');

                $offers[] = [
                    'item' => $item,
                    'sellerId' => data_get($seller, 'sellerId'),
                    'sellerName' => data_get($seller, 'sellerName'),
                    'price' => $price,
                    'list_price' => (float) data_get($offer, 'ListPrice', 0) ?: null,
                    'quantity' => is_numeric($quantity) ? (int) $quantity : null,
                    'available' => is_bool($available)
                        ? $available
                        : (is_numeric($quantity) ? (int) $quantity > 0 : true),
                ];

                if (count($offers) >= self::MAX_OFFERS) {
                    return $offers;
                }
            }
        }

        return $offers;
    }

    /**
     * The price the buyer pays in one payment.
     *
     * The catalog of a VTEX store gives the price of the offer and the
     * installments of it. The installment of one payment is the price a
     * buyer pays with boleto or Pix, so it is the price that is followed.
     *
     * @param  array<string, mixed>  $offer
     */
    protected function spotPrice(array $offer): float
    {
        foreach (data_get($offer, 'Installments', []) as $installment) {
            if (! is_array($installment)) {
                continue;
            }

            $name = strtolower((string) data_get($installment, 'Name', ''));

            if (! str_contains($name, 'vista') && ! str_contains($name, 'boleto') && ! str_contains($name, 'pix')) {
                continue;
            }

            $value = (float) data_get($installment, 'Value', 0);

            if ($value > 0) {
                return $value;
            }
        }

        return (float) data_get($offer, 'Price', 0);
    }

    /**
     * The offer with the lowest price.
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @return array<string, mixed>|null
     */
    protected function bestOffer(array $offers): ?array
    {
        usort($offers, fn (array $a, array $b): int => $a['price'] <=> $b['price']);

        foreach ($offers as $offer) {
            if ($offer['available']) {
                return $offer;
            }
        }

        return $offers[0] ?? null;
    }

    /**
     * The delivery options of the CEP, read from the checkout API.
     *
     * The simulation endpoint is the one that answers: the single order form
     * endpoint drops the items of the request.
     *
     * @param  array<string, mixed>  $offer
     * @return array{cost: float, description: ?string, delivery_days: ?int, deliverable: bool}
     */
    protected function shipping(string $host, array $offer, ?string $zipCode): array
    {
        $empty = ['cost' => 0.0, 'description' => null, 'delivery_days' => null, 'deliverable' => true];

        if ($zipCode === null) {
            return $empty;
        }

        $skuId = data_get($offer, 'item.itemId');

        if (! is_string($skuId) || $skuId === '') {
            return $empty;
        }

        $body = [
            'items' => [
                [
                    'id' => $skuId,
                    'quantity' => 1,
                    'seller' => (string) data_get($offer, 'sellerId', '1'),
                ],
            ],
            'postalCode' => $zipCode,
            'country' => 'BRA',
        ];

        $response = $this->post($host, '/api/checkout/pub/orderForms/simulation', $body);

        if ($response === null) {
            return $empty;
        }

        $availability = data_get($response, 'items.0.availability');

        $deliverable = ! is_string($availability) || $availability !== 'outofstock';

        $best = null;

        foreach (data_get($response, 'logisticsInfo', []) as $logistics) {
            foreach (data_get($logistics, 'slas', []) as $sla) {
                if (! is_array($sla)) {
                    continue;
                }

                // Only the delivery to the address of the CEP counts.
                if (data_get($sla, 'deliveryChannel') !== null
                    && data_get($sla, 'deliveryChannel') !== 'delivery') {
                    continue;
                }

                // The price of a delivery option is in cents.
                $cost = (float) data_get($sla, 'price', 0) / 100;

                if ($best === null || $cost < $best['cost']) {
                    $best = [
                        'cost' => $cost,
                        'description' => data_get($sla, 'name'),
                        'delivery_days' => $this->deliveryDays(data_get($sla, 'shippingEstimate')),
                    ];
                }
            }
        }

        return [
            'cost' => $best['cost'] ?? 0.0,
            'description' => $best['description'] ?? null,
            'delivery_days' => $best['delivery_days'] ?? null,
            'deliverable' => $deliverable,
        ];
    }

    /**
     * The delivery time of an SLA estimate, such as "1bd" or "6h".
     */
    protected function deliveryDays(mixed $estimate): ?int
    {
        if (! is_string($estimate) || $estimate === '') {
            return null;
        }

        if (preg_match('/^(\d+)bd/i', $estimate, $matches) === 1) {
            return (int) $matches[1];
        }

        if (preg_match('/^(\d+)d/i', $estimate, $matches) === 1) {
            return (int) $matches[1];
        }

        return 1;
    }

    /**
     * The image of the product.
     *
     * @param  array<string, mixed>  $product
     */
    protected function image(array $product, string $host): ?string
    {
        $tag = data_get($product, 'items.0.images.0.imageTag');

        if (! is_string($tag) || $tag === '') {
            return null;
        }

        if (preg_match('/src="([^"]+)"/', $tag, $matches) !== 1) {
            return null;
        }

        $src = $matches[1];
        $src = str_replace(['~', '#width#', '#height#'], ['', '600', '600'], $src);
        $src = preg_replace('/\?v=\d+/', '', $src);

        if (! is_string($src) || $src === '') {
            return null;
        }

        if (str_starts_with($src, '/')) {
            $src = 'https://'.$host.$src;
        }

        return $src;
    }

    /**
     * Look the product up in the catalog API of the store.
     *
     * The id of a product is a product id, a sku id or a product reference,
     * depending on the store, so every key is tried with every field until the
     * API answers with the product.
     *
     * @param  array<int, string>  $keys
     * @return array<int, mixed>|null
     */
    protected function find(string $host, array $keys): ?array
    {
        foreach ($keys as $key) {
            foreach ($key['fields'] as $field) {
                $result = $this->get($host, '/api/catalog_system/pub/products/search?fq='.$field.':'.rawurlencode($key['value']));

                if (is_array($result) && $result !== []) {
                    return $result;
                }
            }
        }

        return null;
    }

    /**
     * A lookup key, with the fields of the catalog API it is looked up in.
     *
     * @param  array<int, string>  $fields
     * @return array{value: string, fields: array<int, string>}
     */
    protected function lookupKey(string $value, array $fields): array
    {
        return ['value' => $value, 'fields' => $fields];
    }

    /**
     * Look the product up by the slug of the URL.
     *
     * The slug is the text of the URL of the product, and the search API of the
     * store has the slug as a field, so the product is found without guessing
     * the id.
     *
     * @param  array<int, string>  $slugs
     * @return array<int, mixed>|null
     */
    protected function findBySlug(string $host, array $slugs): ?array
    {
        $candidates = [];

        foreach (array_slice($slugs, 0, 3) as $slug) {
            $words = explode('-', $this->normalizeSlug($slug));

            // The search of the catalog API is a text search, so a long slug
            // finds nothing. The first words of the slug find the candidates,
            // and the one with the slug that has the most words in common with
            // the slug of the URL is the product of the URL.
            foreach ([3, 2, 1] as $count) {
                $query = implode('-', array_slice($words, 0, $count));

                if ($query === '') {
                    continue;
                }

                $products = $this->get($host, '/api/catalog_system/pub/products/search?ft='.rawurlencode($query).'&size=10');

                if (! is_array($products)) {
                    continue;
                }

                foreach ($products as $product) {
                    if (is_array($product)) {
                        $candidates[(string) data_get($product, 'productId', count($candidates))] = $product;
                    }
                }
            }
        }

        if ($candidates === []) {
            return null;
        }

        $product = $this->bestMatch((string) $slugs[0], $candidates);

        return $product === null ? null : [$product];
    }

    /**
     * The product of a search answer whose slug is the slug of the URL.
     *
     * The search of the store is a text search, so the answer holds products
     * that are only similar to the slug. The one with the slug that starts the
     * same way is the product of the URL.
     *
     * @param  array<int, mixed>  $products
     * @return array<string, mixed>|null
     */
    protected function bestMatch(string $slug, array $products): ?array
    {
        $best = null;
        $bestScore = 0;

        foreach ($products as $product) {
            if (! is_array($product)) {
                continue;
            }

            $linkText = (string) data_get($product, 'linkText', '');
            $score = $this->slugScore($slug, $linkText);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $product;
            }
        }

        // One word in common is enough when the search had only one word.
        return $bestScore >= 1 ? $best : null;
    }

    /**
     * How many words of the slug of the URL the slug of the product shares.
     */
    protected function slugScore(string $slug, string $linkText): int
    {
        $slug = $this->normalizeSlug($slug);
        $linkText = $this->normalizeSlug($linkText);

        if ($slug === '' || $linkText === '') {
            return 0;
        }

        $words = array_unique(array_filter(explode('-', $linkText)));
        $score = 0;

        foreach (array_unique(array_filter(explode('-', $slug))) as $word) {
            if (in_array($word, $words, true)) {
                $score++;
            }
        }

        return $score;
    }

    /**
     * A slug without the accents and the punctuation.
     */
    protected function normalizeSlug(string $slug): string
    {
        $slug = mb_strtolower(trim($slug));
        $slug = preg_replace('/[^a-z0-9]+/u', '-', $slug) ?? $slug;

        return trim($slug, '-');
    }

    /**
     * A path segment without the extension of the file, like ".html" or ".p".
     *
     * The stores use several shapes of URL for the same product, and the
     * extension is not part of the name of the product.
     */
    protected function stripExtension(string $segment): string
    {
        return preg_replace('/\.(html?|p|php)$/i', '', $segment) ?? $segment;
    }

    /**
     * The keys a product URL can give to look the product up.
     *
     * A VTEX product URL holds the id of the product in one of these shapes:
     *
     *   /slug/40979/p           the product id after the /p/
     *   /produto/slug/123456.p  the product id before the .p
     *   /p/slug-with-sku        the sku at the end of the slug
     *
     * @return array<int, string>
     */
    protected function lookupKeys(string $url): array
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path)) {
            return [];
        }

        $segments = array_values(array_filter(explode('/', $path), fn ($segment) => $segment !== ''));
        $keys = $this->queryKeys($url);

        foreach ($segments as $index => $segment) {
            $segment = $this->stripExtension($segment);

            if (! is_string($segment) || $segment === '') {
                continue;
            }

            // The token after the /p/ of the modern product URL.
            if ($index > 0 && $segments[$index - 1] === 'p') {
                $keys[] = $this->lookupKey($segment, ['productId', 'skuId', 'productReference']);

                // The sku is the last part of the slug, like 2FU-8377-114.
                $parts = explode('-', $segment);
                $count = count($parts);

                if ($count >= 3
                    && preg_match('/^\d+$/', $parts[$count - 1]) === 1
                    && preg_match('/^\d+$/', $parts[$count - 2]) === 1) {
                    $keys[] = $this->lookupKey(implode('-', array_slice($parts, -3)), ['skuId']);
                }
            }

            // A path that is only a number is the id of the product.
            if (preg_match('/^\d{3,}$/', $segment) === 1) {
                $keys[] = $this->lookupKey($segment, ['productId', 'skuId', 'productReference']);
            }

            // A URL that ends with the id of the product, like
            // /shampoo-seda-colageno-300ml-1359819.html. The number is a part
            // of the sku of the product, so it is only looked up as a sku: as a
            // product id it would answer with another product of the store.
            if (preg_match('/-(\d{3,})$/', $segment, $matches) === 1) {
                $keys[] = $this->lookupKey($matches[1], ['skuId']);
            }
        }

        return $keys;
    }

    /**
     * The id of the product in the query string of the URL.
     *
     * A VTEX product URL can carry the id of the product in the query string,
     * like "/sabonete/p?skuId=54909". The id is exact, so the product is found
     * without a text search that can land on another product with a similar
     * name.
     *
     * @return array<int, string>
     */
    protected function queryKeys(string $url): array
    {
        $query = parse_url($url, PHP_URL_QUERY);

        if (! is_string($query) || $query === '') {
            return [];
        }

        parse_str($query, $params);

        $keys = [];

        // The name of the parameter says what the value is, so it is looked up
        // in the field of the catalog API that holds it.
        $fields = [
            'skuId' => ['skuId'],
            'skuid' => ['skuId'],
            'sku' => ['skuId'],
            'productId' => ['productId'],
            'productid' => ['productId'],
            'pid' => ['productId', 'skuId'],
            'productReference' => ['productReference'],
        ];

        foreach ($fields as $name => $field) {
            $value = $params[$name] ?? null;

            if (! is_string($value) && ! is_int($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value === '' || ! preg_match('/^[A-Za-z0-9._-]+$/', $value)) {
                continue;
            }

            $keys[] = $this->lookupKey($value, $field);
        }

        return $keys;
    }

    /**
     * The slugs of a product URL, the longest first.
     *
     * @return array<int, string>
     */
    protected function slugs(string $url): array
    {
        $path = parse_url($url, PHP_URL_PATH);

        if (! is_string($path)) {
            return [];
        }

        $slugs = [];

        foreach (explode('/', $path) as $segment) {
            $segment = $this->stripExtension($segment);

            if (! is_string($segment) || $segment === '') {
                continue;
            }

            if (preg_match('/^[a-z0-9]+(-[a-z0-9]+)+$/i', $segment) === 1) {
                $slugs[] = $segment;
            }
        }

        usort($slugs, fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return array_values(array_unique($slugs));
    }

    /**
     * The host of the API of the store.
     *
     * The API of a store is served by the store itself, so its own domain is
     * enough. A store whose domain is behind a bot protection can use the host
     * of its VTEX account instead, which is not blocked.
     */
    protected function host(string $url): ?string
    {
        $account = $this->option('vtex_account');

        if ($account !== null && $account !== '') {
            return $account.'.vtexcommercestable.com.br';
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return null;
        }

        return $host;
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
     * A GET on the API of the store, or null when it fails.
     *
     * @return array<int, mixed>|null
     */
    protected function get(string $host, string $path): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => 'PriceBuddy/1.0'])
                ->withOptions($this->requestOptions())
                ->timeout(20)
                ->get('https://'.$host.$path);
        } catch (\Throwable $e) {
            logger()->warning('VTEX API request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            logger()->warning('VTEX API error', ['path' => $path, 'status' => $response->status()]);

            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }

    /**
     * A POST on the API of the store, or null when it fails.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>|null
     */
    protected function post(string $host, string $path, array $body): ?array
    {
        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => 'PriceBuddy/1.0'])
                ->withOptions($this->requestOptions())
                ->timeout(25)
                ->post('https://'.$host.$path, $body);
        } catch (\Throwable $e) {
            logger()->warning('VTEX checkout request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            logger()->warning('VTEX checkout error', ['path' => $path, 'status' => $response->status()]);

            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }
}
