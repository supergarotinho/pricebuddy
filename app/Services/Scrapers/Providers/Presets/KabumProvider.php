<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\StoreApiProvider;
use Filament\Forms\Components\Component;
use Illuminate\Support\Facades\Http;

/**
 * KaBuM through the data of its product page.
 *
 * The page is built with Next.js and carries the whole product in its
 * __NEXT_DATA__ element, including the price with the discount of the coupon
 * that is attached to the product, the old price and the conditions of the
 * coupon. The coupon of a product is applied by KaBuM itself, so the price of
 * the page is already the price with the coupon.
 */
class KabumProvider extends StoreApiProvider
{
    /**
     * The coupon service of KaBuM.
     */
    protected const string COUPONS = 'https://themes.kabum.com.br/cupom';

    public function typeKey(): string
    {
        return 'kabum';
    }

    public function typeLabel(): string
    {
        return 'KaBuM';
    }

    public function description(): string
    {
        return __('Read the price from the data of the KaBuM product page, with the discount of the coupon of the product.');
    }

    protected function monogram(): string
    {
        return 'KB';
    }

    protected function colour(): string
    {
        return '#F5A800';
    }

    protected function sites(): ?array
    {
        return ['kabum.com.br'];
    }

    /**
     * The store options this provider reads: the coupon of the store.
     */
    public function storeOptionKeys(): array
    {
        return ['coupon'];
    }

    /**
     * The default coupon of the stores of KaBuM.
     *
     * @return array<int, Component>
     */
    public function settingsFields(): array
    {
        return [$this->couponField()];
    }

    public function supportsUrl(string $url): bool
    {
        return $this->productId($url) !== null;
    }

    /**
     * Read the product of the page.
     *
     * @return array<string, mixed>|null
     */
    public function fetchProduct(string $url): ?array
    {
        $productId = $this->productId($url);

        if ($productId === null) {
            return null;
        }

        $html = $this->fetch($url);

        if ($html === null) {
            return null;
        }

        $product = $this->product($html);

        if ($product === null) {
            return null;
        }

        $price = (float) data_get($product, 'prices.priceWithDiscount');
        $listPrice = (float) data_get($product, 'prices.oldPrice');

        if ($price <= 0) {
            $price = (float) data_get($product, 'price');
        }

        // A page without a price has no product to follow.
        if ($price <= 0) {
            return null;
        }

        $coupon = $this->coupon($product);
        $wanted = $this->option('coupon');

        if ($wanted !== null) {
            $coupon = array_merge($coupon, $this->checkCoupon($wanted));
        }

        return [
            'title' => data_get($product, 'title'),
            'description' => $this->productDescription($product),
            'price' => $price,
            'list_price' => $listPrice > 0 ? $listPrice : null,
            'discount_percentage' => data_get($product, 'prices.discountPercentage'),
            'currency' => 'BRL',
            'availability' => data_get($product, 'available') ? 'in_stock' : 'out_of_stock',
            'image' => data_get($product, 'medias.0.images.p') ?? data_get($product, 'thumbnail'),
            'coupon' => $coupon['code'],
            'coupon_description' => $coupon['description'],
            'coupon_found' => $coupon['found'],
            'coupon_valid' => $coupon['valid'],
            'coupon_conditions' => $coupon['conditions'],
            'coupon_valid_until' => $coupon['valid_until'],
            'coupon_remaining' => $coupon['remaining'],
            'installments' => data_get($product, 'installment.installment'),
            'product_id' => $productId,
        ];
    }

    /**
     * The coupon of the product and whether it is the coupon of the store.
     *
     * @param  array<string, mixed>  $product
     * @return array{code: ?string, description: ?string, found: bool}
     */
    protected function coupon(array $product): array
    {
        $title = data_get($product, 'stamps.title');
        $description = data_get($product, 'stamps.description');

        $code = null;

        if (is_string($title) && $title !== '') {
            $code = preg_replace('/^CUPOM\s*/i', '', trim($title));
        }

        if (! is_string($code) || $code === '') {
            if (is_string($description) && preg_match('/cupom\s+([A-Z0-9]{3,})/i', $description, $matches) === 1) {
                $code = $matches[1];
            }
        }

        $wanted = $this->option('coupon');

        $found = true;

        if ($wanted !== null) {
            $found = is_string($code) && strcasecmp($code, $wanted) === 0;
        }

        return [
            'code' => is_string($code) && $code !== '' ? $code : null,
            'description' => is_string($description) ? $description : null,
            'found' => $found,
            'valid' => null,
            'conditions' => null,
            'valid_until' => null,
            'remaining' => null,
        ];
    }

    /**
     * Check a coupon code in the coupon service of KaBuM.
     *
     * The service answers with the validity, the conditions and the remaining
     * uses of the coupon. A coupon that does not exist answers with a 403.
     *
     * @return array{valid: ?bool, conditions: ?string, valid_until: ?string, remaining: ?int}
     */
    protected function checkCoupon(string $code): array
    {
        $empty = ['valid' => null, 'conditions' => null, 'valid_until' => null, 'remaining' => null];

        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => 'PriceBuddy/1.0'])
                ->timeout(20)
                ->get(self::COUPONS.'/'.rawurlencode($code).'.json');
        } catch (\Throwable $e) {
            logger()->warning('KaBuM coupon request failed', ['coupon' => $code, 'error' => $e->getMessage()]);

            return $empty;
        }

        if (! $response->successful()) {
            return array_merge($empty, ['valid' => false]);
        }

        $data = $response->json();

        if (! is_array($data)) {
            return $empty;
        }

        $remaining = data_get($data, 'registered_quantity');

        return [
            'valid' => true,
            'conditions' => data_get($data, 'regulation'),
            'valid_until' => data_get($data, 'validity.end'),
            'remaining' => is_numeric($remaining) ? (int) $remaining : null,
        ];
    }

    /**
     * The short description of the product, without the HTML tags.
     *
     * @param  array<string, mixed>  $product
     */
    protected function productDescription(array $product): ?string
    {
        $description = data_get($product, 'tagDescription');

        if (! is_string($description) || $description === '') {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', strip_tags($description)) ?? '');

        return $text === '' ? null : $text;
    }

    /**
     * The product data of the page.
     *
     * @return array<string, mixed>|null
     */
    protected function product(string $html): ?array
    {
        if (preg_match('/id="__NEXT_DATA__"[^>]*>(.*?)<\/script>/s', $html, $matches) !== 1) {
            return null;
        }

        $data = json_decode($matches[1], true);

        if (! is_array($data)) {
            return null;
        }

        $product = data_get($data, 'props.pageProps.product');

        return is_array($product) ? $product : null;
    }

    /**
     * The product id of a product URL, such as 938497.
     */
    protected function productId(string $url): ?string
    {
        if (preg_match('#/produto/(\d+)#', $url, $matches) === 1) {
            return $matches[1];
        }

        return null;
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
                ->timeout(25)
                ->get($url);
        } catch (\Throwable $e) {
            logger()->warning('KaBuM page request failed', ['url' => $url, 'error' => $e->getMessage()]);

            return null;
        }

        if (! $response->successful()) {
            logger()->warning('KaBuM page error', ['url' => $url, 'status' => $response->status()]);

            return null;
        }

        return $response->body();
    }
}
