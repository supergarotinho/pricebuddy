<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\ShopeeProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopeeProviderTest extends TestCase
{
    private const string URL = 'https://shopee.com.br/Mochila-com-Corda%C3%A3o-i.1512212414.20998319133';

    private function provider(?string $zipCode = null): ShopeeProvider
    {
        $provider = new ShopeeProvider;

        if ($zipCode !== null) {
            $provider->withOptions(['zip_code' => $zipCode]);
        }

        return $provider;
    }

    /**
     * The product of the API of Shopee, with the prices in cents.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function item(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Mochila com Cordão Leve e Grande',
            'description' => 'Mochila impermeável para praia e piscina.',
            'price' => 3590,
            'price_min' => 3590,
            'price_before_discount' => 5000,
            'raw_normal_price' => 5000,
            'stock' => 100,
            'images' => ['https://down-id.img.susercontent.com/file/mochila.jpg'],
            'models' => [
                [
                    'modelid' => 0,
                    'name' => 'Azul',
                    'price' => 3590,
                    'stock' => 10,
                    'options' => [['name' => 'Cor', 'value' => 'Azul']],
                ],
                [
                    'modelid' => 1,
                    'name' => 'Preto',
                    'price' => 4500,
                    'stock' => 5,
                    'options' => [['name' => 'Cor', 'value' => 'Preto']],
                ],
            ],
        ], $overrides);
    }

    public function test_the_cookies_of_the_store_are_sent_with_the_request(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/api/article')) {
                return Http::response(['cookies' => 'SPC_F=do-navegador']);
            }

            if (str_contains($request->url(), '/api/v4/logistics/calculate')) {
                return Http::response(['data' => ['cost' => 0, 'description' => 'Frete grátis', 'estimated_days' => 3]]);
            }

            $this->assertSame('SPC_F=da-loja', $request->header('Cookie')[0] ?? '');

            return Http::response(['data' => ['item' => $this->item()]]);
        });

        $provider = new ShopeeProvider;
        $provider->withCookies('SPC_F=da-loja');

        $product = $provider->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(35.9, $product['price']);
    }

    public function test_the_cookies_of_the_session_of_the_browser_are_used(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/api/article')) {
                return Http::response(['cookies' => 'SPC_F=do-navegador']);
            }

            if (str_contains($request->url(), '/api/v4/logistics/calculate')) {
                return Http::response(['data' => ['cost' => 0, 'description' => 'Frete grátis', 'estimated_days' => 3]]);
            }

            $this->assertSame('SPC_F=do-navegador', $request->header('Cookie')[0] ?? '');

            return Http::response(['data' => ['item' => $this->item()]]);
        });

        $product = (new ShopeeProvider)->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(35.9, $product['price']);
    }

    /**
     * The shipping of the CEP, with the cost in cents.
     *
     * @param  array<string, mixed>  $logistics
     */
    private function fake(array $item = [], array $logistics = []): void
    {
        Http::fake(function (Request $request) use ($item, $logistics) {
            if (str_contains($request->url(), '/api/v4/logistics/calculate')) {
                return Http::response(['data' => array_merge([
                    'cost' => 0,
                    'description' => 'Frete grátis',
                    'estimated_days' => 3,
                ], $logistics)]);
            }

            return Http::response(['data' => ['item' => $item !== [] ? $item : $this->item()]]);
        });
    }

    public function test_reads_the_shop_id_and_the_item_id_of_the_url(): void
    {
        $provider = $this->provider();

        $this->assertTrue($provider->supportsUrl(self::URL));
        $this->assertTrue($provider->supportsUrl('https://shopee.com.br/GABINETE-i.283048224.20599889977'));
        $this->assertFalse($provider->supportsUrl('https://shopee.com.br/'));
    }

    public function test_the_cheapest_variation_of_the_product_is_used(): void
    {
        $this->fake();

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(35.9, $product['price']);
        $this->assertSame(35.9, $product['product_price']);
        $this->assertSame('Mochila com Cordão Leve e Grande', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame(2, $product['variation_count']);
    }

    public function test_the_shipping_of_the_cep_is_added_to_the_price(): void
    {
        $this->fake([], ['cost' => 1990, 'description' => 'Envio padrão', 'estimated_days' => 6]);

        $product = $this->provider('40040-090')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(35.9, $product['product_price']);
        $this->assertSame(55.8, $product['price']);
        $this->assertSame(19.9, $product['shipping']['cost']);
        $this->assertSame('Envio padrão', $product['shipping']['description']);
        $this->assertSame(6, $product['shipping']['delivery_days']);
        $this->assertSame('40040090', $product['zip_code']);
    }

    public function test_a_product_sold_in_brazil_pays_no_tax(): void
    {
        $this->fake();

        $product = $this->provider('40040-090')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(0.0, $product['tax']);
        $this->assertSame(35.9, $product['price']);
    }

    public function test_the_tax_of_the_import_is_added_to_the_price(): void
    {
        $this->fake($this->item(['tax_info' => ['amount' => 1072]]));

        $product = $this->provider('40040-090')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(10.72, $product['tax']);
        $this->assertSame(35.9, $product['product_price']);
        $this->assertSame(46.62, $product['price']);
    }

    public function test_a_product_without_stock_is_out_of_stock(): void
    {
        $this->fake($this->item([
            'models' => [
                ['modelid' => 0, 'name' => 'Azul', 'price' => 3590, 'stock' => 0, 'options' => []],
            ],
        ]));

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame('out_of_stock', $product['availability']);
    }

    public function test_a_url_without_a_product_is_not_read(): void
    {
        Http::fake([
            'shopee.com.br/*' => Http::response(['error' => 90309999]),
        ]);

        $this->assertNull($this->provider()->fetchProduct(self::URL));
    }
}
