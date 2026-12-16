<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\KabumProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class KabumProviderTest extends TestCase
{
    private const string URL = 'https://www.kabum.com.br/produto/938497/processador-amd-ryzen-7-5700';

    private function provider(?string $coupon = null): KabumProvider
    {
        $provider = new KabumProvider;

        if ($coupon !== null) {
            $provider->withOptions(['coupon' => $coupon]);
        }

        return $provider;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private function page(array $product = []): string
    {
        $product = array_merge([
            'id' => 938497,
            'title' => 'Processador AMD Ryzen 7 5700',
            'tagDescription' => 'O processador AMD Ryzen 7 5700 tem 8 núcleos.',
            'available' => true,
            'price' => 1294.11,
            'prices' => [
                'oldPrice' => 1352.93,
                'priceWithDiscount' => 1099.99,
                'price' => 1294.11,
                'discountPercentage' => 15,
            ],
            'installment' => ['installment' => 10, 'amount' => 129.41],
            'thumbnail' => 'https://images.kabum.com.br/produtos/fotos/938497/x_m.jpg',
            'medias' => [['images' => ['p' => 'https://images.kabum.com.br/produtos/fotos/938497/x_p.jpg']]],
            'stamps' => [
                'title' => 'CUPOM AMDNATALINO',
                'description' => 'Use o cupom AMDNATALINO e ganhe 12% OFF neste item, corre que os cupons são limitados. *Consulte condições completas.',
            ],
        ], $product);

        $next = json_encode([
            'props' => [
                'pageProps' => [
                    'product' => $product,
                ],
            ],
        ], JSON_UNESCAPED_UNICODE);

        return '<html><head><script id="__NEXT_DATA__" type="application/json">'.$next.'</script></head><body></body></html>';
    }

    /**
     * The answer of the coupon service of KaBuM.
     *
     * @param  array<string, mixed>  $data
     */
    private function couponService(array $data = []): array
    {
        return array_merge([
            'coupon_id' => 'AMDNATALINO',
            'validity' => [
                'start' => '2026-12-14T10:45:00-03:00',
                'end' => '2099-12-18T23:59:00-03:00',
            ],
            'regulation' => 'Válido 1 cupom por CPF e limitado a 1 unidade de produto.',
            'registered_quantity' => 200,
        ], $data);
    }

    /**
     * The page of the product and the coupon service.
     */
    private function fake(string $page, ?array $coupon = null, int $couponStatus = 200): void
    {
        Http::fake(function (Request $request) use ($page, $coupon, $couponStatus) {
            if (str_contains($request->url(), 'themes.kabum.com.br/cupom/')) {
                if ($coupon === null) {
                    return Http::response('', $couponStatus);
                }

                // The coupon service only knows the coupon of the product.
                if (! str_contains($request->url(), (string) $coupon['coupon_id'])) {
                    return Http::response('', 403);
                }

                return Http::response($coupon);
            }

            return Http::response($page);
        });
    }

    public function test_reads_the_price_with_the_discount_of_the_coupon(): void
    {
        $this->fake($this->page());

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(967.99, $product['price']);
        $this->assertSame(1099.99, $product['product_price']);
        $this->assertSame(1352.93, $product['list_price']);
        $this->assertSame(15, $product['discount_percentage']);
        $this->assertSame('Processador AMD Ryzen 7 5700', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
    }

    public function test_the_coupon_is_detected_from_the_page(): void
    {
        $this->fake($this->page());

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame('AMDNATALINO', $product['coupon']);
        $this->assertSame(12.0, $product['coupon_discount_percentage']);
        $this->assertTrue($product['coupon_discount_applied']);
        $this->assertTrue($product['coupon_found']);
        $this->assertStringContainsString('12% OFF', $product['coupon_description']);
    }

    public function test_the_coupon_is_checked_in_the_coupon_service(): void
    {
        $this->fake($this->page(), $this->couponService());

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertTrue($product['coupon_valid']);
        $this->assertSame('2099-12-18T23:59:00-03:00', $product['coupon_valid_until']);
        $this->assertSame(200, $product['coupon_remaining']);
        $this->assertStringContainsString('1 cupom por CPF', $product['coupon_conditions']);
    }

    public function test_an_expired_coupon_is_not_valid(): void
    {
        $this->fake($this->page(), $this->couponService([
            'validity' => [
                'start' => '2020-12-14T10:45:00-03:00',
                'end' => '2020-12-18T23:59:00-03:00',
            ],
        ]));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertFalse($product['coupon_valid']);
    }

    public function test_a_coupon_that_does_not_exist_is_not_valid(): void
    {
        $this->fake($this->page(), null, 403);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertFalse($product['coupon_valid']);
    }

    public function test_a_coupon_with_an_amount_takes_the_amount_off_the_price(): void
    {
        $this->fake($this->page([
            'stamps' => [
                'title' => 'CUPOM DEZEVOTES',
                'description' => 'Use o cupom DEZEVOTES e ganhe R$ 50 OFF neste item.',
            ],
        ]));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(1049.99, $product['price']);
        $this->assertSame(50.0, $product['coupon_discount_amount']);
        $this->assertNull($product['coupon_discount_percentage']);
    }

    public function test_the_price_falls_back_to_the_price_of_the_product(): void
    {
        $this->fake($this->page([
            'prices' => ['priceWithDiscount' => 0, 'price' => 1294.11, 'oldPrice' => 1352.93],
            'stamps' => null,
        ]));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(1294.11, $product['price']);
        $this->assertNull($product['coupon']);
        $this->assertNull($product['coupon_discount_percentage']);
    }

    public function test_a_product_without_stock_is_out_of_stock(): void
    {
        $this->fake($this->page(['available' => false]));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame('out_of_stock', $product['availability']);
    }

    public function test_the_coupon_of_the_store_is_reported_when_it_is_not_the_one_of_the_product(): void
    {
        $this->fake($this->page(), $this->couponService());

        $product = $this->provider('OUTROCUPOM')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame('AMDNATALINO', $product['coupon']);
        $this->assertFalse($product['coupon_found']);
        $this->assertFalse($product['coupon_configured_valid']);
        $this->assertSame(967.99, $product['price']);
    }

    public function test_the_coupon_of_the_store_is_checked_on_its_own(): void
    {
        $this->fake($this->page(), $this->couponService());

        $product = $this->provider('AMDNATALINO')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertTrue($product['coupon_found']);
        $this->assertTrue($product['coupon_valid']);
        $this->assertSame(967.99, $product['price']);
    }

    public function test_no_product_when_the_page_has_no_price(): void
    {
        $this->fake($this->page([
            'price' => 0,
            'prices' => ['priceWithDiscount' => 0, 'price' => 0, 'oldPrice' => 0],
        ]));

        $this->assertNull($this->provider()->fetchProduct(self::URL));
    }

    public function test_no_product_when_the_page_has_no_product_data(): void
    {
        $this->fake('<html><body>Blocked</body></html>');

        $this->assertNull($this->provider()->fetchProduct(self::URL));
    }
}
