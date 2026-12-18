<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\AliExpressProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AliExpressProviderTest extends TestCase
{
    private const string URL = 'https://pt.aliexpress.com/item/1005008187017898.html';

    private function provider(): AliExpressProvider
    {
        return new AliExpressProvider;
    }

    /**
     * The page of the product, with the data that the page carries.
     *
     * @param  array<string, mixed>  $price
     * @param  array<string, mixed>  $product
     */
    private function page(array $price = [], array $product = []): string
    {
        $data = [
            'product' => array_merge([
                'subject' => 'Fone de Ouvido Bluetooth Sem Fio',
                'description' => 'Bluetooth 5.3 com 30 horas de bateria.',
                'imageUrl' => 'https://ae01.alicdn.com/kf/fone.jpg',
                'availability' => 'in stock',
            ], $product),
            'price' => array_merge([
                'formatedPrice' => '42.73',
                'newUserPrice' => '35.00',
                'taxAmount' => '10.72',
                'shippingCost' => '12.00',
            ], $price),
        ];

        return '<html><body><script>window._d_c_.DCData = '
            .json_encode($data, JSON_UNESCAPED_UNICODE)
            .';</script></body></html>';
    }

    private function fake(string $page): void
    {
        Http::fake(function (Request $request) use ($page) {
            return Http::response($page);
        });
    }

    public function test_reads_the_item_id_of_the_url(): void
    {
        $provider = $this->provider();

        $this->assertTrue($provider->supportsUrl(self::URL));
        $this->assertTrue($provider->supportsUrl('https://www.aliexpress.com/item/1005009898812795.html'));
        $this->assertFalse($provider->supportsUrl('https://pt.aliexpress.com/wholesale'));
    }

    public function test_the_tax_of_the_import_and_the_shipping_are_added_to_the_price(): void
    {
        $this->fake($this->page());

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(65.45, $product['price']);
        $this->assertSame(42.73, $product['product_price']);
        $this->assertSame(10.72, $product['tax']);
        $this->assertSame(12.0, $product['shipping']['cost']);
        $this->assertTrue($product['tax_applied']);
        $this->assertSame('Fone de Ouvido Bluetooth Sem Fio', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame('https://ae01.alicdn.com/kf/fone.jpg', $product['image']);
    }

    public function test_it_reads_the_price_of_the_schema_of_the_page_when_the_data_has_no_price(): void
    {
        $html = '<html><head><script type="application/ld+json">'
            .json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'Product',
                'name' => 'Mochila de malha com cordão',
                'image' => ['https://ae01.alicdn.com/kf/mochila.jpg'],
                'offers' => [
                    '@type' => 'Offer',
                    'priceCurrency' => 'BRL',
                    'price' => '41.27',
                    'availability' => 'https://schema.org/InStock',
                ],
            ], JSON_UNESCAPED_UNICODE)
            .'</script></head><body><script>window._d_c_.DCData = {};</script></body></html>';

        $this->fake($html);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(41.27, $product['price']);
        $this->assertSame('Mochila de malha com cordão', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame('https://ae01.alicdn.com/kf/mochila.jpg', $product['image']);
    }

    public function test_the_price_of_a_first_order_is_not_used(): void
    {
        $this->fake($this->page(['newUserPrice' => '30.00']));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(42.73, $product['product_price']);
    }

    public function test_a_product_from_brazil_pays_no_tax(): void
    {
        $this->fake($this->page(['taxAmount' => '0', 'formatedPrice' => '139.60', 'shippingCost' => '47.70']));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(139.60, $product['product_price']);
        $this->assertSame(187.30, $product['price']);
        $this->assertSame(0.0, $product['tax']);
        $this->assertFalse($product['tax_applied']);
    }

    public function test_the_page_is_asked_for_brazil_in_reais(): void
    {
        Http::fake(function (Request $request) {
            $cookie = $request->header('Cookie')[0] ?? '';
            $this->assertStringContainsString('aep_usuc_f=', $cookie);
            $this->assertStringContainsString('c_tp%22%3A%22BRL', $cookie);
            $this->assertStringContainsString('country%22%3A%22br', $cookie);

            return Http::response($this->page());
        });

        $this->assertNotNull($this->provider()->fetchProduct(self::URL));
    }

    public function test_the_state_of_the_cep_is_the_destination(): void
    {
        $provider = new AliExpressProvider;
        $provider->withOptions(['zip_code' => '40040-090', 'city' => 'Salvador']);

        $method = new \ReflectionMethod($provider, 'destination');
        $method->setAccessible(true);

        $destination = $method->invoke($provider);

        $this->assertSame('BA', $destination['region']);
        $this->assertSame('Salvador', $destination['city']);
        $this->assertSame('BRL', $destination['c_tp']);
    }

    public function test_a_page_without_the_data_of_the_product_is_not_read(): void
    {
        $this->fake('<html><body></body></html>');

        $this->assertNull($this->provider()->fetchProduct(self::URL));
    }
}
