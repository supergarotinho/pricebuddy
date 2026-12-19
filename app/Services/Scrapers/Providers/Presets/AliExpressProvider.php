<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Enums\ScraperService;
use App\Services\Helpers\CurrencyHelper;
use App\Services\Scrapers\Providers\StoreApiProvider;
use Illuminate\Support\Facades\Http;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperApi;
use Symfony\Component\DomCrawler\Crawler;

/**
 * AliExpress through the page of the product.
 *
 * The page of a product is built by JavaScript, so the browser of the scraper
 * service reads it: the price, the shipping of the destination and the tax of
 * the import are only in the page the browser renders. The price that is
 * followed is the price of the product itself, and not the price of a first
 * order, and the tax and the shipping are added to it.
 *
 * The cookie of the store says where the buyer is, so the page answers with
 * the price in reais and with the shipping of that destination. A plain
 * request is the fallback for a setup without the browser: it reads the data
 * the page carries without the browser.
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
        return array_merge(parent::storeOptionKeys(), ['zip_code', 'city']);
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

        // The page the browser renders carries the price, the shipping of the
        // destination and the tax. The page of a plain request is the fallback.
        $html = $this->renderedPage($url) ?? $this->fetch($url);

        if ($html === null) {
            return null;
        }

        $data = $this->pageData($html) ?? [];
        $schema = $this->jsonLdProduct($html);

        $price = $this->domPrice($html);

        if ($price <= 0) {
            $price = $this->price($data);
        }

        // The data of the page does not always carry the price. The Schema.org
        // data of the page carries it when the server writes it.
        if ($price <= 0 && $schema !== null) {
            $price = $this->schemaPrice($schema);
        }

        if ($price <= 0) {
            return null;
        }

        $tax = $this->domTax($html);

        if ($tax <= 0) {
            $tax = $this->tax($data);
        }

        $shipping = $this->domShipping($html);

        if ($shipping['description'] === null) {
            $shipping = $this->shipping($data);
        }

        return [
            'title' => $this->domText($html, 'h1[data-pl=product-title]')
                ?? $this->title($data)
                ?? (is_array($schema) ? data_get($schema, 'name') : null),
            'description' => $this->productDescription($data) ?? $this->domAttribute($html, 'meta[name="description"]', 'content'),
            'price' => round($price + $tax + $shipping['cost'], 2),
            'product_price' => $price,
            'currency' => 'BRL',
            'availability' => $this->available($data, is_array($schema) ? $schema : null) ? 'in_stock' : 'out_of_stock',
            'image' => $this->domAttribute($html, 'meta[property="og:image"]', 'content')
                ?? $this->image($data)
                ?? (is_array($schema) ? data_get($schema, 'image.0') : null),
            'shipping' => $shipping,
            'tax' => $tax,
            'tax_applied' => $tax > 0,
            'item_id' => $itemId,
            'zip_code' => $this->zipCode(),
        ];
    }

    /**
     * The page of the product as the browser of the scraper service renders it.
     *
     * The page of AliExpress is built by JavaScript, and the shipping and the
     * tax of the destination only exist after it runs, so the browser reads it
     * with the cookie of the store.
     */
    protected function renderedPage(string $url): ?string
    {
        try {
            $scraper = WebScraper::make(ScraperService::Api->value)
                ->setConnectTimeout(30)
                ->setRequestTimeout(120);

            if ($scraper instanceof WebScraperApi) {
                $scraper->setScraperApiBaseUrl(
                    config('price_buddy.scraper_api_url', 'http://scraper:3000')
                );
            }

            // from() answers with a copy of the scraper that knows the URL.
            $scraper = $scraper->from($url)
                ->setUseCache(false)
                ->setOptions($this->browserOptions());

            if ($this->cookies() !== '') {
                $scraper->setCookies($this->cookies());
            }

            $scraper->get();

            $body = $scraper->getBody();

            return is_string($body) && $body !== '' ? $body : null;
        } catch (\Throwable $e) {
            logger()->warning('AliExpress browser request failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * The options of the browser: the time the page takes to render and the
     * proxy of the store.
     *
     * @return array<string, mixed>
     */
    protected function browserOptions(): array
    {
        $options = [
            'wait-until' => 'domcontentloaded',
            'sleep' => 8000,
        ];

        $proxy = $this->proxyUrl();

        if ($proxy !== null) {
            $options['proxy'] = $proxy;
        }

        return $options;
    }

    /**
     * The text of the first element of the page that a selector matches.
     */
    protected function domText(string $html, string $selector): ?string
    {
        try {
            $node = (new Crawler($html))->filter($selector)->first();

            return $node->count() ? trim($node->text()) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * An attribute of the first element of the page that a selector matches.
     */
    protected function domAttribute(string $html, string $selector, string $attribute): ?string
    {
        try {
            $node = (new Crawler($html))->filter($selector)->first();

            return $node->count() ? $node->attr($attribute) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * The price of the product in the page the browser renders.
     *
     * The block of the price holds the price of the product, and the price
     * before the discount is in a block of its own.
     */
    protected function domPrice(string $html): float
    {
        return $this->money($this->domText($html, '[class*="price-default--current--"]'));
    }

    /**
     * The shipping of the destination in the page the browser renders.
     *
     * The page says "Frete: R$ 47,70" when the shipping is paid and "Frete
     * grátis" when it is not.
     *
     * @return array{cost: float, description: ?string, delivery_days: ?int}
     */
    protected function domShipping(string $html): array
    {
        $text = $this->domText($html, '.dynamic-shipping .dynamic-shipping-titleLayout');

        if ($text === null) {
            return ['cost' => 0.0, 'description' => null, 'delivery_days' => null];
        }

        $free = preg_match('/gr[aá]tis|free/i', $text) === 1;

        return [
            'cost' => $free ? 0.0 : $this->money($text),
            'description' => $text,
            'delivery_days' => null,
        ];
    }

    /**
     * The tax of the import in the page the browser renders.
     *
     * The page says "Compra internacional, R$ 10,41+ em impostos estimados."
     * when the product comes from abroad, and "Produto já no Brasil" when it
     * does not pay the tax.
     */
    protected function domTax(string $html): float
    {
        return $this->money($this->domText($html, '[class*="vat-installment--item--"]'));
    }

    /**
     * The first value in reais of a text, or zero when it has none.
     */
    protected function money(?string $text): float
    {
        if ($text === null || preg_match('/R\$\s*([0-9][0-9.,]*)/u', $text, $matches) !== 1) {
            return 0.0;
        }

        return (float) CurrencyHelper::toFloat($matches[1], 'pt_BR', 'BRL');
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
    protected function schemaAvailable(array $schema): bool
    {
        $value = data_get($schema, 'offers.availability');

        if (! is_string($value) || $value === '') {
            return true;
        }

        return ! str_contains(strtolower($value), 'outofstock');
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
    protected function available(array $data, ?array $schema = null): bool
    {
        $availability = $this->find($data, ['availability', 'stock']);

        if (is_string($availability) && $availability !== '') {
            return ! str_contains(strtolower($availability), 'out');
        }

        if (is_numeric($availability)) {
            return (int) $availability > 0;
        }

        if ($schema !== null) {
            return $this->schemaAvailable($schema);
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
     * The destination of the page: Brazil, in reais, for the city of the store.
     *
     * The site reads the destination from a cookie, so without it the page
     * answers with the price in the currency of the country of the connection.
     *
     * @return array<string, string>
     */
    protected function destination(): array
    {
        $destination = [
            'site' => 'glo',
            'c_tp' => 'BRL',
            'region' => $this->region(),
            'b_locale' => 'pt_BR',
            'continent' => 'SA',
            'country' => 'br',
        ];

        $city = $this->option('city');

        if ($city !== null && $city !== '') {
            $destination['city'] = $city;
        }

        return $destination;
    }

    /**
     * The cookie with the destination of the buyer.
     */
    protected function destinationCookie(): string
    {
        return 'aep_usuc_f='.rawurlencode((string) json_encode($this->destination()));
    }

    /**
     * The cookies of the request: the destination of the buyer and the cookies
     * of the store, which say the destination the store is set to.
     */
    protected function requestCookies(): string
    {
        $cookies = [$this->destinationCookie()];

        if ($this->cookies() !== '') {
            $cookies[] = $this->cookies();
        }

        return implode('; ', $cookies);
    }

    /**
     * The state of the CEP of the store.
     *
     * The CEP of Brazil starts with the state, so the first digits of the CEP
     * say which state it is.
     */
    protected function region(): string
    {
        $zipCode = $this->zipCode();

        if ($zipCode === null) {
            return '';
        }

        $prefix = (int) substr($zipCode, 0, 2);

        return match (true) {
            $prefix >= 1 && $prefix <= 19 => 'SP',
            $prefix >= 20 && $prefix <= 28 => 'RJ',
            $prefix === 29 => 'ES',
            $prefix >= 30 && $prefix <= 39 => 'MG',
            $prefix >= 40 && $prefix <= 48 => 'BA',
            $prefix >= 49 && $prefix <= 52 => 'SE',
            $prefix >= 53 && $prefix <= 56 => 'PE',
            $prefix === 57 => 'AL',
            $prefix === 58 => 'PB',
            $prefix === 59 => 'RN',
            $prefix >= 60 && $prefix <= 63 => 'CE',
            $prefix === 64 => 'PI',
            $prefix === 65 => 'MA',
            $prefix >= 66 && $prefix <= 68 => 'PA',
            $prefix === 69 => 'AM',
            $prefix === 70 => 'DF',
            $prefix === 71 => 'TO',
            $prefix >= 72 && $prefix <= 75 => 'GO',
            $prefix >= 76 && $prefix <= 77 => 'RO',
            $prefix === 78 => 'MT',
            $prefix === 79 => 'MS',
            $prefix >= 80 && $prefix <= 87 => 'PR',
            $prefix >= 88 && $prefix <= 89 => 'SC',
            $prefix >= 90 => 'RS',
            default => '',
        };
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
                'Cookie' => $this->requestCookies(),
            ])
                ->withOptions($this->requestOptions())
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
