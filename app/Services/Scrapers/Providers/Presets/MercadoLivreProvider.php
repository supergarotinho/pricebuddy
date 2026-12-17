<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\StoreApiProvider;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Http;

/**
 * Mercado Livre through its public API.
 *
 * The same product is sold by many sellers, so the provider reads the item and
 * compares the offers of the sellers of its catalog product. When the store has
 * a CEP, the shipping cost of every offer is read from the shipping options
 * endpoint, which is the data behind the "formas de envio" button of the item
 * page, and the cheapest total price wins.
 *
 * The item and the shipping options are public. The list of the offers of a
 * catalog product needs a token, so the client id and the client secret of a
 * free application can be set in the provider; without them the price of the
 * item of the URL is used.
 */
class MercadoLivreProvider extends StoreApiProvider
{
    /**
     * The public API of Mercado Livre.
     */
    protected const string API = 'https://api.mercadolibre.com';

    /**
     * How many offers are checked for the shipping cost. The offers with the
     * lowest price come first, so the cheapest total price is in the first ones.
     */
    protected const int MAX_SHIPPING_CHECKS = 5;

    /**
     * How many offers of a catalog product are read.
     */
    protected const int MAX_OFFERS = 20;

    /**
     * The token of the application, read once per scrape.
     */
    protected ?string $token = null;

    public function typeKey(): string
    {
        return 'mercadolivre';
    }

    public function typeLabel(): string
    {
        return 'Mercado Livre';
    }

    public function description(): string
    {
        return __('Read the price from the Mercado Livre API. The offers of every seller are compared and the shipping cost of the CEP is added to the price.');
    }

    protected function monogram(): string
    {
        return 'ML';
    }

    protected function colour(): string
    {
        return '#FFE600';
    }

    protected function sites(): ?array
    {
        return ['mercadolivre.com.br'];
    }

    /**
     * The store options this provider reads: the CEP of the shipping cost.
     */
    public function storeOptionKeys(): array
    {
        return array_merge(parent::storeOptionKeys(), ['zip_code']);
    }

    /**
     * The settings of the provider: the application that reads the offers of
     * the sellers.
     */
    public function settingsFields(): array
    {
        return [
            ...parent::settingsFields(),
            $this->zipCodeField(),
            TextInput::make('client_id')
                ->label(__('Client ID'))
                ->helperText(__('The client id of a free application of Mercado Livre. With it the offers of every seller of the product are compared. Without it only the offer of the URL is used.')),
            TextInput::make('client_secret')
                ->label(__('Client secret'))
                ->password()
                ->helperText(__('The client secret of the application of Mercado Livre.')),
        ];
    }

    public function secretFields(): array
    {
        return ['client_secret'];
    }

    public function supportsUrl(string $url): bool
    {
        return $this->itemId($url) !== null;
    }

    /**
     * Read the product and the offers of its sellers.
     *
     * @return array<string, mixed>|null
     */
    public function fetchProduct(string $url): ?array
    {
        $itemId = $this->itemId($url);

        if ($itemId === null) {
            return null;
        }

        $item = $this->get('/items/'.$itemId);

        if ($item === null) {
            return null;
        }

        $zipCode = $this->zipCode();
        $offers = $this->offers($item, $url);

        if ($offers === []) {
            return null;
        }

        $best = $this->bestOffer($offers, $zipCode);

        if ($best === null) {
            return null;
        }

        $bestItem = $best['item'];

        return [
            'title' => data_get($bestItem, 'title'),
            'description' => data_get($bestItem, 'description'),
            'price' => $best['total_price'],
            'product_price' => $this->price($bestItem),
            'total_price' => $best['total_price'],
            'currency' => data_get($bestItem, 'currency_id', 'BRL'),
            'availability' => $best['available'] ? 'in_stock' : 'out_of_stock',
            'image' => $this->image($bestItem),
            'shipping' => $best['shipping'],
            'seller' => [
                'id' => data_get($bestItem, 'seller_id'),
                'name' => data_get($bestItem, 'seller_name'),
            ],
            'item_id' => data_get($bestItem, 'id'),
            'catalog_product_id' => data_get($bestItem, 'catalog_product_id'),
            'zip_code' => $zipCode,
            'offer_count' => count($offers),
            'offers' => $best['offers'],
        ];
    }

    /**
     * The item id of a product URL, such as MLB1234567890.
     */
    protected function itemId(string $url): ?string
    {
        preg_match_all('/\b(ML[A-Z]-?\d{6,})\b/', $url, $matches);

        $ids = $matches[1] ?? [];

        if ($ids === []) {
            return null;
        }

        // The item id is written as MLB1234567890 and as MLB-1234567890.
        return str_replace('-', '', (string) $ids[0]);
    }

    /**
     * The catalog product id of a URL, which is the id after the /p/ of the
     * product page.
     */
    protected function catalogProductId(string $url): ?string
    {
        if (preg_match('#/p/(ML[A-Z]-?\d{6,})#', $url, $matches) === 1) {
            return str_replace('-', '', $matches[1]);
        }

        return null;
    }

    /**
     * The offers of the sellers of the product: the item itself and the other
     * items of its catalog product.
     *
     * @param  array<string, mixed>  $item
     * @return array<int, array<string, mixed>>
     */
    protected function offers(array $item, string $url): array
    {
        $offers = [$item];

        $catalogProductId = data_get($item, 'catalog_product_id') ?? $this->catalogProductId($url);

        if (! is_string($catalogProductId) || $catalogProductId === '') {
            return $offers;
        }

        $product = $this->get('/products/'.$catalogProductId.'/items?limit='.self::MAX_OFFERS);

        if ($product === null) {
            return $offers;
        }

        foreach (data_get($product, 'results', []) as $result) {
            if (! is_array($result)) {
                continue;
            }

            $offers[] = $result;
        }

        return $offers;
    }

    /**
     * The offer with the lowest total price for the CEP.
     *
     * @param  array<int, array<string, mixed>>  $offers
     * @return array<string, mixed>|null
     */
    protected function bestOffer(array $offers, ?string $zipCode): ?array
    {
        usort($offers, fn (array $a, array $b): int => $this->price($a) <=> $this->price($b));

        $best = null;
        $checked = 0;
        $summary = [];

        foreach ($offers as $offer) {
            $available = $this->available($offer);

            $price = $this->price($offer);
            $shipping = $this->shipping($offer, $zipCode);

            $summary[] = [
                'item_id' => data_get($offer, 'id'),
                'price' => $price,
                'shipping_cost' => $shipping['cost'],
                'total_price' => $price + $shipping['cost'],
                'seller_id' => data_get($offer, 'seller_id'),
                'free_shipping' => $shipping['free'],
                'available' => $available,
            ];

            if (! $available || $price <= 0) {
                continue;
            }

            if ($checked >= self::MAX_SHIPPING_CHECKS) {
                // Too many offers to check every one of them: the shipping of
                // the offers after the first ones is not read.
                $shipping = [
                    'cost' => 0.0,
                    'free' => (bool) data_get($offer, 'shipping.free_shipping', false),
                    'description' => data_get($offer, 'shipping.logistic_type'),
                    'delivery_days' => null,
                    'method' => null,
                    'deliverable' => true,
                ];
            }

            $checked++;

            // An item that cannot be delivered to the CEP is not an offer for it.
            $available = $available && $shipping['deliverable'];

            $total = $price + $shipping['cost'];

            if ($best === null || $total < $best['total_price']) {
                $best = [
                    'item' => $offer,
                    'shipping' => $shipping,
                    'total_price' => $total,
                    'available' => $available,
                    'offers' => $summary,
                ];
            }
        }

        return $best;
    }

    /**
     * Whether the offer can be bought. The quantity of an item is only
     * published for the owner of the item, so the status of the item decides.
     *
     * @param  array<string, mixed>  $offer
     */
    protected function available(array $offer): bool
    {
        $status = data_get($offer, 'status');

        if (is_string($status) && $status !== '') {
            return $status === 'active' || $status === 'available';
        }

        $quantity = data_get($offer, 'available_quantity');

        if (is_numeric($quantity)) {
            return (int) $quantity > 0;
        }

        return true;
    }

    /**
     * The price of an offer.
     *
     * @param  array<string, mixed>  $offer
     */
    protected function price(array $offer): float
    {
        return (float) data_get($offer, 'price', 0);
    }

    /**
     * The shipping of an offer for the CEP.
     *
     * The shipping options endpoint is public and is the data of the "formas de
     * envio" button of the item page. It answers with an error when the item
     * has no stock for the CEP, which means the item cannot be delivered
     * there.
     *
     * @param  array<string, mixed>  $offer
     * @return array{cost: float, free: bool, description: ?string, delivery_days: ?int, method: ?string, deliverable: bool}
     */
    protected function shipping(array $offer, ?string $zipCode): array
    {
        $free = (bool) data_get($offer, 'shipping.free_shipping', false);
        $empty = [
            'cost' => 0.0,
            'free' => $free,
            'description' => data_get($offer, 'shipping.logistic_type'),
            'delivery_days' => null,
            'method' => null,
            'deliverable' => true,
        ];

        if ($zipCode === null) {
            return $empty;
        }

        $itemId = data_get($offer, 'id');

        if (! is_string($itemId) || $itemId === '') {
            return $empty;
        }

        $options = $this->get('/items/'.$itemId.'/shipping_options?zip_code='.$zipCode);

        if ($options === null) {
            // The item has no stock for this CEP, so it cannot be delivered
            // there and the price of the item does not count.
            return [
                'cost' => 0.0,
                'free' => false,
                'description' => null,
                'delivery_days' => null,
                'method' => null,
                'deliverable' => false,
            ];
        }

        $best = null;

        foreach (data_get($options, 'options', []) as $option) {
            if (! is_array($option)) {
                continue;
            }

            $cost = (float) data_get($option, 'cost', 0);
            $days = $this->deliveryDays($option);

            if ($best === null
                || $cost < $best['cost']
                || ($cost === $best['cost'] && ($days ?? 99) < ($best['delivery_days'] ?? 99))) {
                $best = [
                    'cost' => $cost,
                    'delivery_days' => $days,
                    'description' => data_get($option, 'name'),
                    'method' => data_get($option, 'shipping_method_type'),
                ];
            }
        }

        if ($best === null) {
            return [
                'cost' => 0.0,
                'free' => $free,
                'description' => null,
                'delivery_days' => null,
                'method' => null,
                'deliverable' => false,
            ];
        }

        return [
            'cost' => $best['cost'],
            'free' => $best['cost'] == 0.0,
            'description' => $best['description'],
            'delivery_days' => $best['delivery_days'],
            'method' => $best['method'],
            'deliverable' => true,
        ];
    }

    /**
     * The delivery time of a shipping option, in days.
     *
     * @param  array<string, mixed>  $option
     */
    protected function deliveryDays(array $option): ?int
    {
        $hours = data_get($option, 'estimated_delivery_time.offset.shipping');

        if (is_numeric($hours)) {
            return max(1, (int) ceil((int) $hours / 24));
        }

        $date = data_get($option, 'estimated_delivery_time.date');

        if (is_string($date) && $date !== '') {
            $timestamp = strtotime($date);

            if ($timestamp !== false) {
                return max(1, (int) ceil(($timestamp - time()) / 86400));
            }
        }

        return null;
    }

    /**
     * The image of an offer, in the largest size the API gives.
     *
     * @param  array<string, mixed>  $offer
     */
    protected function image(array $offer): ?string
    {
        $image = data_get($offer, 'thumbnail') ?? data_get($offer, 'secure_thumbnail');

        if (! is_string($image) || $image === '') {
            return null;
        }

        return str_replace('-I.jpg', '-O.jpg', $image);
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
     * The token of the application, or null when there is no application.
     */
    protected function token(): ?string
    {
        if ($this->token !== null) {
            return $this->token === '' ? null : $this->token;
        }

        $this->token = '';

        $clientId = $this->setting('client_id');
        $clientSecret = $this->setting('client_secret');

        if (! is_string($clientId) || $clientId === '' || ! is_string($clientSecret) || $clientSecret === '') {
            return null;
        }

        try {
            $response = Http::asForm()
                ->acceptJson()
                ->withOptions($this->requestOptions())
                ->timeout(20)
                ->post(self::API.'/oauth/token', [
                    'grant_type' => 'client_credentials',
                    'client_id' => $clientId,
                    'client_secret' => $clientSecret,
                ]);
        } catch (\Throwable $e) {
            logger()->warning('Mercado Livre token request failed', ['error' => $e->getMessage()]);

            return null;
        }

        $token = $response->json('access_token');

        if (! is_string($token) || $token === '') {
            return null;
        }

        $this->token = $token;

        return $token;
    }

    /**
     * A GET on the API, or null when it fails.
     *
     * @return array<string, mixed>|null
     */
    protected function get(string $path): ?array
    {
        $request = Http::acceptJson()
            ->withHeaders(['User-Agent' => 'PriceBuddy/1.0'])
            ->withOptions($this->requestOptions())
            ->timeout(20);

        $token = $this->token();

        if ($token !== null) {
            $request = $request->withToken($token);
        }

        try {
            $response = $request->get(self::API.$path);
        } catch (\Throwable $e) {
            logger()->warning('Mercado Livre API request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            logger()->warning('Mercado Livre API error', ['path' => $path, 'status' => $response->status()]);

            return null;
        }

        $data = $response->json();

        return is_array($data) ? $data : null;
    }
}
