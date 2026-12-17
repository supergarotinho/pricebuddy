<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\VtexProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VtexProviderTest extends TestCase
{
    private function provider(?string $zipCode = null, ?string $account = null): VtexProvider
    {
        $provider = new VtexProvider;
        $options = [];

        if ($zipCode !== null) {
            $options['zip_code'] = $zipCode;
        }

        if ($account !== null) {
            $options['vtex_account'] = $account;
        }

        if ($options !== []) {
            $provider->withOptions($options);
        }

        return $provider;
    }

    /**
     * A product of the catalog API of a VTEX store.
     *
     * @param  array<int, array<string, mixed>>  $sellers
     * @return array<string, mixed>
     */
    private function product(?array $sellers = null): array
    {
        $sellers ??= [[
            'sellerId' => '1',
            'sellerName' => 'Loja',
            'commertialOffer' => [
                'Price' => 45.99,
                'ListPrice' => 59.9,
                'AvailableQuantity' => 10,
                'IsAvailable' => true,
            ],
        ]];

        return [
            'productId' => '40979',
            'productName' => 'Vitamina Power Vita Cálcio 600mg',
            'description' => '<p>Vitamina</p>',
            'linkText' => 'power-calcio-600mg-com-60-comprimidos',
            'items' => [
                [
                    'itemId' => '40979',
                    'name' => 'Vitamina Power Vita Cálcio 600mg',
                    'images' => [
                        ['imageTag' => '<img src="~/arquivos/ids/640226-#width#-#height#/vitamina.jpg?v=638" width="#width#" height="#height#" alt="vitamina">'],
                    ],
                    'sellers' => $sellers,
                ],
            ],
        ];
    }

    public function test_reads_the_price_of_the_product(): void
    {
        Http::fake([
            '*' => Http::response([$this->product()]),
        ]);

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
        $this->assertSame('Vitamina Power Vita Cálcio 600mg', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame('1', $product['seller']['id']);
        $this->assertStringContainsString('arquivos/ids/640226-600-600', $product['image']);
    }

    public function test_the_cash_price_of_the_installment_is_the_price_that_is_followed(): void
    {
        Http::fake([
            '*' => Http::response([$this->product([[
                'sellerId' => '1',
                'sellerName' => 'Loja',
                'commertialOffer' => [
                    'Price' => 59.90,
                    'ListPrice' => 79.90,
                    'AvailableQuantity' => 10,
                    'IsAvailable' => true,
                    'Installments' => [
                        ['Name' => 'Boleto à vista', 'Value' => 53.91],
                        ['Name' => '2x de R$ 29,95', 'Value' => 59.90],
                    ],
                ],
            ]])]),
        ]);

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(53.91, $product['price']);
    }

    public function test_the_price_of_the_offer_is_used_when_there_is_no_cash_installment(): void
    {
        Http::fake([
            '*' => Http::response([$this->product([[
                'sellerId' => '1',
                'sellerName' => 'Loja',
                'commertialOffer' => [
                    'Price' => 59.90,
                    'AvailableQuantity' => 10,
                    'IsAvailable' => true,
                    'Installments' => [
                        ['Name' => '2x de R$ 29,95', 'Value' => 59.90],
                    ],
                ],
            ]])]),
        ]);

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(59.90, $product['price']);
    }

    public function test_looks_the_product_up_by_the_id_after_the_p(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'productId:40979')) {
                return Http::response([$this->product()]);
            }

            return Http::response([]);
        });

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
    }

    public function test_looks_the_product_up_by_an_id_that_is_not_a_number(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'productId:cb167fbh9g')) {
                return Http::response([$this->product()]);
            }

            return Http::response([]);
        });

        $product = $this->provider()->fetchProduct('https://www.magazineluiza.com.br/console/p/cb167fbh9g/ga/gap5/');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
    }

    public function test_looks_the_product_up_by_the_sku_at_the_end_of_the_slug(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'skuId:2FU-8377-114')) {
                return Http::response([$this->product()]);
            }

            return Http::response([]);
        });

        $product = $this->provider()->fetchProduct('https://www.netshoes.com.br/p/chuteira-campo-mizuno-morelia-classic-unissex-2FU-8377-114');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
    }

    public function test_looks_the_product_up_by_the_slug_of_the_url(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'ft=chuteira-campo-mizuno')) {
                $product = $this->product();
                $product['linkText'] = 'chuteira-campo-mizuno-morelia-classic-unissex';

                return Http::response([$product]);
            }

            return Http::response([]);
        });

        $product = $this->provider()->fetchProduct('https://www.netshoes.com.br/p/chuteira-campo-mizuno-morelia-classic-unissex');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
    }

    public function test_looks_the_product_up_by_the_slug_of_a_url_with_an_html_extension(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'ft=dr-good-melatonina')) {
                $product = $this->product();
                $product['linkText'] = 'dr-good-melatonina-0-21mg-60-unidades';

                return Http::response([$product]);
            }

            return Http::response([]);
        });

        $product = $this->provider()->fetchProduct('https://www.drogasil.com.br/dr-good-melatonina-0-21mg-60-unidades.html');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
    }

    public function test_reads_the_api_of_the_account_of_the_store(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'drogariasp.vtexcommercestable.com.br')) {
                return Http::response([$this->product()]);
            }

            return Http::response([]);
        });

        $product = $this->provider('01310-100', 'drogariasp')->fetchProduct('https://www.drogasil.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
    }

    public function test_the_cheapest_seller_wins(): void
    {
        Http::fake([
            '*' => Http::response([$this->product([
                [
                    'sellerId' => '1',
                    'sellerName' => 'Loja',
                    'commertialOffer' => ['Price' => 99.9, 'AvailableQuantity' => 3, 'IsAvailable' => true],
                ],
                [
                    'sellerId' => '2',
                    'sellerName' => 'Marketplace',
                    'commertialOffer' => ['Price' => 79.9, 'AvailableQuantity' => 5, 'IsAvailable' => true],
                ],
            ])]),
        ]);

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(79.9, $product['price']);
        $this->assertSame('2', $product['seller']['id']);
        $this->assertSame(2, $product['offer_count']);
    }

    public function test_a_seller_without_stock_is_not_chosen(): void
    {
        Http::fake([
            '*' => Http::response([$this->product([
                [
                    'sellerId' => '1',
                    'sellerName' => 'Loja',
                    'commertialOffer' => ['Price' => 19.9, 'AvailableQuantity' => 0, 'IsAvailable' => false],
                ],
                [
                    'sellerId' => '2',
                    'sellerName' => 'Marketplace',
                    'commertialOffer' => ['Price' => 29.9, 'AvailableQuantity' => 4, 'IsAvailable' => true],
                ],
            ])]),
        ]);

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(29.9, $product['price']);
    }

    public function test_reads_the_delivery_options_of_the_cep(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/api/checkout/pub/orderForms/simulation')) {
                return Http::response([
                    'items' => [['id' => '40979', 'availability' => 'available']],
                    'logisticsInfo' => [
                        [
                            'slas' => [
                                ['name' => 'EXPRESSA', 'price' => 1990, 'deliveryChannel' => 'delivery', 'shippingEstimate' => '6h'],
                                ['name' => 'NORMAL', 'price' => 990, 'deliveryChannel' => 'delivery', 'shippingEstimate' => '1bd'],
                                ['name' => 'RETIRE NA LOJA', 'price' => 0, 'deliveryChannel' => 'pickup-in-point', 'shippingEstimate' => '1bd'],
                            ],
                        ],
                    ],
                ]);
            }

            return Http::response([$this->product()]);
        });

        $product = $this->provider('01310-100')->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame(9.9, $product['shipping']['cost']);
        $this->assertSame(1, $product['shipping']['delivery_days']);
        $this->assertSame('NORMAL', $product['shipping']['description']);
        $this->assertSame('01310100', $product['zip_code']);
    }

    public function test_an_item_without_stock_for_the_cep_is_out_of_stock(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/api/checkout/pub/orderForms/simulation')) {
                return Http::response([
                    'items' => [['id' => '40979', 'availability' => 'outofstock']],
                    'logisticsInfo' => [],
                ]);
            }

            return Http::response([$this->product()]);
        });

        $product = $this->provider('01310-100')->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979');

        $this->assertNotNull($product);
        $this->assertSame('out_of_stock', $product['availability']);
    }

    public function test_no_product_when_the_api_does_not_answer(): void
    {
        Http::fake([
            '*' => Http::response([]),
        ]);

        $this->assertNull($this->provider()->fetchProduct('https://www.paguemenos.com.br/power-calcio/p/40979'));
    }

    public function test_looks_the_product_up_by_the_sku_of_the_query_string(): void
    {
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), 'skuId:54909')) {
                return Http::response([$this->product()]);
            }

            return Http::response([]);
        });

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/sabonete-em-barra/p?skuId=54909');

        $this->assertNotNull($product);
        $this->assertSame(45.99, $product['price']);
    }

    public function test_the_sku_of_the_query_string_wins_over_the_slug(): void
    {
        Http::fake(function (Request $request) {
            // The search by text would answer with another product.
            if (str_contains($request->url(), 'ft=')) {
                return Http::response([]);
            }

            if (str_contains($request->url(), 'skuId:54909')) {
                return Http::response([$this->product()]);
            }

            return Http::response([]);
        });

        $product = $this->provider()->fetchProduct('https://www.paguemenos.com.br/sabonete-em-barra/p?skuId=54909');

        $this->assertNotNull($product);
        $this->assertSame('40979', $product['product_id']);
    }
}
