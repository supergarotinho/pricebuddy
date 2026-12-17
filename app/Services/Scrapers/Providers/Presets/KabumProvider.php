<?php

namespace App\Services\Scrapers\Providers\Presets;

use App\Services\Scrapers\Providers\StoreApiProvider;
use Filament\Forms\Components\Component;
use Filament\Forms\Components\TextInput;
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
        return array_merge(parent::storeOptionKeys(), ['coupon']);
    }

    /**
     * The default coupon of the stores of KaBuM.
     *
     * @return array<int, Component>
     */
    public function settingsFields(): array
    {
        return [
            ...parent::settingsFields(),
            TextInput::make('coupon')
                ->label(__('Default coupon'))
                ->helperText(__('The coupon code to check against the coupon of the product. The coupon of the product is found on the page itself, so this is only needed to confirm that the product has the coupon you want.')),
        ];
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

        $productPrice = (float) data_get($product, 'prices.priceWithDiscount');
        $listPrice = (float) data_get($product, 'prices.oldPrice');

        if ($productPrice <= 0) {
            $productPrice = (float) data_get($product, 'price');
        }

        // A page without a price has no product to follow.
        if ($productPrice <= 0) {
            return null;
        }

        // The coupon of the product is on the page, in the stamp. The page
        // shows the price without it, so the price the buyer pays is the price
        // of the product with the discount of the coupon applied.
        $coupon = $this->coupon($product);
        $price = $this->priceWithCoupon($productPrice, $coupon);

        $wanted = $this->option('coupon');
        $code = (string) ($coupon['code'] ?? '');

        if ($wanted !== null && $code !== '' && strcasecmp($wanted, $code) !== 0) {
            // The coupon of the store is not the coupon of the product. The
            // price keeps the discount of the coupon of the product, which is
            // the one KaBuM offers on it, and the coupon of the store is
            // checked on its own.
            $coupon = array_merge($coupon, $this->checkCoupon($code));
            $configured = $this->checkCoupon($wanted);

            $coupon['configured_valid'] = $configured['valid'];
            $coupon['configured_conditions'] = $configured['conditions'];
            $coupon['configured_valid_until'] = $configured['valid_until'];
            $coupon['configured_remaining'] = $configured['remaining'];
        } else {
            $coupon = array_merge($coupon, $this->checkCoupon($wanted ?? $code));
        }

        return [
            'title' => data_get($product, 'title'),
            'description' => $this->productDescription($product),
            'price' => $price,
            'product_price' => $productPrice,
            'list_price' => $listPrice > 0 ? $listPrice : null,
            'discount_percentage' => data_get($product, 'prices.discountPercentage'),
            'currency' => 'BRL',
            'availability' => data_get($product, 'available') ? 'in_stock' : 'out_of_stock',
            'image' => data_get($product, 'medias.0.images.p') ?? data_get($product, 'thumbnail'),
            'coupon' => $coupon['code'],
            'coupon_description' => $coupon['description'],
            'coupon_discount_percentage' => $coupon['discount_percentage'],
            'coupon_discount_amount' => $coupon['discount_amount'],
            'coupon_discount_applied' => $coupon['discount_applied'],
            'coupon_found' => $coupon['found'],
            'coupon_valid' => $coupon['valid'],
            'coupon_conditions' => $coupon['conditions'],
            'coupon_valid_until' => $coupon['valid_until'],
            'coupon_remaining' => $coupon['remaining'],
            'coupon_configured_valid' => $coupon['configured_valid'] ?? null,
            'coupon_configured_conditions' => $coupon['configured_conditions'] ?? null,
            'coupon_configured_valid_until' => $coupon['configured_valid_until'] ?? null,
            'coupon_configured_remaining' => $coupon['configured_remaining'] ?? null,
            'installments' => data_get($product, 'installment.installment'),
            'product_id' => $productId,
        ];
    }

    /**
     * The price of the product with the discount of the coupon applied.
     *
     * The stamp of the product says how much the coupon gives, as a percentage
     * or as an amount, so the price the buyer pays is the price of the product
     * with that discount.
     *
     * @param  array<string, mixed>  $coupon
     */
    protected function priceWithCoupon(float $price, array $coupon): float
    {
        $percentage = $coupon['discount_percentage'] ?? null;

        if (is_numeric($percentage) && (float) $percentage > 0) {
            return round($price * (1 - (float) $percentage / 100), 2);
        }

        $amount = $coupon['discount_amount'] ?? null;

        if (is_numeric($amount) && (float) $amount > 0) {
            return round(max(0.0, $price - (float) $amount), 2);
        }

        return $price;
    }

    /**
     * The coupon of the product and whether it is the coupon of the store.
     *
     * KaBuM attaches the coupon to the product as a stamp, so the coupon is
     * read from the page, without anyone telling the code. The stamp also says
     * how much the coupon gives, as a percentage or as an amount.
     *
     * @param  array<string, mixed>  $product
     * @return array{code: ?string, description: ?string, discount_percentage: ?float, discount_amount: ?float, discount_applied: bool, found: bool}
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

        [$percentage, $amount] = $this->couponDiscount($description);

        $wanted = $this->option('coupon');

        $found = true;

        if ($wanted !== null) {
            $found = is_string($code) && strcasecmp($code, $wanted) === 0;
        }

        return [
            'code' => is_string($code) && $code !== '' ? $code : null,
            'description' => is_string($description) ? $description : null,
            'discount_percentage' => $percentage,
            'discount_amount' => $amount,
            'discount_applied' => $percentage !== null || $amount !== null,
            'found' => $found,
            'valid' => null,
            'conditions' => null,
            'valid_until' => null,
            'remaining' => null,
        ];
    }

    /**
     * The discount of the coupon, from the text of the stamp.
     *
     * The stamp says how much the coupon gives, as a percentage, like "ganhe
     * 12% OFF neste item", or as an amount, like "ganhe R$ 50 OFF".
     *
     * @return array{0: ?float, 1: ?float} The percentage and the amount.
     */
    protected function couponDiscount(mixed $description): array
    {
        if (! is_string($description) || $description === '') {
            return [null, null];
        }

        if (preg_match('/(\d{1,2}(?:[.,]\d+)?)\s*%\s*(?:de\s*)?(?:off|desconto)/i', $description, $matches) === 1) {
            return [(float) str_replace(',', '.', $matches[1]), null];
        }

        if (preg_match('/R\$\s*(\d{1,3}(?:\.\d{3})*(?:,\d{2})?|\d+(?:,\d{2})?)/i', $description, $matches) === 1) {
            return [null, (float) str_replace(['.', ','], ['', '.'], $matches[1])];
        }

        return [null, null];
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

        if (trim($code) === '') {
            return $empty;
        }

        try {
            $response = Http::acceptJson()
                ->withHeaders(['User-Agent' => 'PriceBuddy/1.0'])
                ->withOptions($this->requestOptions())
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
        $validUntil = data_get($data, 'validity.end');

        return [
            'valid' => $this->couponIsLive($validUntil),
            'conditions' => data_get($data, 'regulation'),
            'valid_until' => is_string($validUntil) ? $validUntil : null,
            'remaining' => is_numeric($remaining) ? (int) $remaining : null,
        ];
    }

    /**
     * Whether the coupon is still live at the moment of the scrape.
     *
     * The coupon service keeps the coupons it knows about, so a coupon that
     * has ended is still there. Only the end of its validity tells that it is
     * over.
     */
    protected function couponIsLive(mixed $validUntil): bool
    {
        if (! is_string($validUntil) || $validUntil === '') {
            return true;
        }

        $end = strtotime($validUntil);

        if ($end === false) {
            return true;
        }

        return $end >= time();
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
                ->withOptions($this->requestOptions())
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
