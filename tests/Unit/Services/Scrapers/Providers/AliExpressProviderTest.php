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

    /**
     * The page as the browser renders it: the block of the price, the block of
     * the shipping of the destination and the block of the tax.
     */
    private function rendered(string $price, string $shipping, string $tax): string
    {
        return '<html><head>'
            .'<meta property="og:image" content="https://ae-pic-a1.aliexpress-media.com/kf/gabinete.jpeg"/>'
            .'<meta name="description" content="Compre Gabinete Gamer Aquário no AliExpress"/>'
            .'</head><body>'
            .'<h1 data-pl="product-title" data-tticheck="true">Gabinete Gamer Aquário M-ATX Preto G-Fire</h1>'
            .'<div class="price-default--wrap--uwQneeq"><div class="price-default--defaultPriceWrap--KDy9nWP">'
            .'<span class="price-default--original--CWcHOit">R$179,60</span>'
            .'<span class="price-default--current--F8OlYIo" style="color: rgb(235, 40, 31);">'.$price.'</span>'
            .'</div></div>'
            .'<div class="shipping--content--ulA3urO"><div class="dynamic-shipping">'
            .'<div class="dynamic-shipping-line dynamic-shipping-titleLayout">'
            .'<span><span style="color: #191919;"><strong>'.$shipping.'</strong></span></span>'
            .'&nbsp;<span>·</span>&nbsp;<span><span style="color: #191919;">Do Brasil</span></span>'
            .'</div>'
            .'<div class="dynamic-shipping-line dynamic-shipping-contentLayout">'
            .'<span><strong>Entrega: 21 - 30 de Dez.</strong></span></div>'
            .'</div></div>'
            .'<div class="vat-installment--wrap--MyYzjZo "><span class="vat-installment--item--Fgco36c">'.$tax.'</span></div>'
            .'</body></html>';
    }

    /**
     * The page as the browser of the scraper service answers it.
     */
    private function fakeBrowser(string $html): void
    {
        Http::fake(['*' => Http::response(['fullContent' => $html])]);
    }

    public function test_it_reads_the_price_the_shipping_and_the_tax_of_the_rendered_page(): void
    {
        $this->fakeBrowser($this->rendered('R$139,60', 'Frete: R$47,70', 'Produto já no Brasil'));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(139.6, $product['product_price']);
        $this->assertSame(47.7, $product['shipping']['cost']);
        $this->assertSame(0.0, $product['tax']);
        $this->assertFalse($product['tax_applied']);
        $this->assertSame(187.3, $product['price']);
        $this->assertSame('Gabinete Gamer Aquário M-ATX Preto G-Fire', $product['title']);
        $this->assertSame('https://ae-pic-a1.aliexpress-media.com/kf/gabinete.jpeg', $product['image']);
    }

    public function test_the_tax_of_an_international_product_is_added_to_the_price(): void
    {
        $this->fakeBrowser($this->rendered('R$40,97', 'Frete grátis', 'Compra internacional, R$10,41+ em impostos estimados.'));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(40.97, $product['product_price']);
        $this->assertSame(10.41, $product['tax']);
        $this->assertSame(0.0, $product['shipping']['cost']);
        $this->assertTrue($product['tax_applied']);
        $this->assertSame(51.38, $product['price']);
    }

    public function test_the_shipping_of_the_rendered_page_wins_over_the_data_of_the_page(): void
    {
        $this->fakeBrowser($this->rendered('R$139,60', 'Frete: R$47,70', 'Produto já no Brasil'));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertStringContainsString('Frete: R$47,70', (string) $product['shipping']['description']);
    }

    public function test_the_cookies_of_the_store_are_sent_to_the_browser(): void
    {
        Http::fake(function (Request $request) {
            $url = urldecode((string) $request->url());

            $this->assertStringContainsString('Cookie:aep_usuc_f={"site":"glo"', $url);
            $this->assertStringContainsString('"city":"Salvador"', $url);

            return Http::response(['fullContent' => $this->rendered('R$139,60', 'Frete: R$47,70', 'Produto já no Brasil')]);
        });

        $provider = new AliExpressProvider;
        $provider->withCookies('aep_usuc_f={"site":"glo","c_tp":"BRL","region":"BA","b_locale":"pt_BR","continent":"SA","country":"br","city":"Salvador"}');

        $this->assertNotNull($provider->fetchProduct(self::URL));
    }
}
