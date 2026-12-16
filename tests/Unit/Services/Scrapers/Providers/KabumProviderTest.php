<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\KabumProvider;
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
                'description' => 'Use o cupom AMDNATALINO e ganhe 12% OFF neste item',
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

    public function test_reads_the_price_with_the_discount_of_the_coupon(): void
    {
        Http::fake([
            '*' => Http::response($this->page()),
        ]);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(1099.99, $product['price']);
        $this->assertSame(1352.93, $product['list_price']);
        $this->assertSame(15, $product['discount_percentage']);
        $this->assertSame('Processador AMD Ryzen 7 5700', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame('AMDNATALINO', $product['coupon']);
        $this->assertTrue($product['coupon_found']);
    }

    public function test_the_price_falls_back_to_the_price_of_the_product(): void
    {
        Http::fake([
            '*' => Http::response($this->page([
                'prices' => ['priceWithDiscount' => 0, 'price' => 1294.11, 'oldPrice' => 1352.93],
                'stamps' => null,
            ])),
        ]);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(1294.11, $product['price']);
        $this->assertNull($product['coupon']);
    }

    public function test_a_product_without_stock_is_out_of_stock(): void
    {
        Http::fake([
            '*' => Http::response($this->page(['available' => false])),
        ]);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame('out_of_stock', $product['availability']);
    }

    public function test_the_coupon_of_the_store_is_reported_when_it_is_not_the_one_of_the_product(): void
    {
        Http::fake([
            '*' => Http::response($this->page()),
        ]);

        $product = $this->provider('OUTROCUPOM')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame('AMDNATALINO', $product['coupon']);
        $this->assertFalse($product['coupon_found']);
    }

    public function test_no_product_when_the_page_has_no_price(): void
    {
        Http::fake([
            '*' => Http::response($this->page([
                'price' => 0,
                'prices' => ['priceWithDiscount' => 0, 'price' => 0, 'oldPrice' => 0],
            ])),
        ]);

        $this->assertNull($this->provider()->fetchProduct(self::URL));
    }

    public function test_no_product_when_the_page_has_no_product_data(): void
    {
        Http::fake([
            '*' => Http::response('<html><body>Blocked</body></html>'),
        ]);

        $this->assertNull($this->provider()->fetchProduct(self::URL));
    }
}
