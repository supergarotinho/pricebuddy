<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\MercadoLivreProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MercadoLivreProviderTest extends TestCase
{
    private const string ITEM_ID = 'MLB1234567890';

    private const string URL = 'https://produto.mercadolivre.com.br/MLB-1234567890-notebook-gamer';

    private function provider(?string $zipCode = null): MercadoLivreProvider
    {
        $provider = new MercadoLivreProvider;

        if ($zipCode !== null) {
            $provider->withOptions(['zip_code' => $zipCode]);
        }

        return $provider;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function item(array $overrides = []): array
    {
        return array_merge([
            'id' => self::ITEM_ID,
            'title' => 'Notebook Gamer',
            'price' => 3000.0,
            'currency_id' => 'BRL',
            'status' => 'active',
            'seller_id' => 10,
            'catalog_product_id' => 'MLB9999999999',
            'thumbnail' => 'https://http2.mlstatic.com/D_NQ_NP_2X_1234V-I.jpg',
            'shipping' => [
                'free_shipping' => false,
                'logistic_type' => 'fulfillment',
            ],
        ], $overrides);
    }

    /**
     * The shipping options of the CEP.
     *
     * @return array<string, mixed>
     */
    private function shippingOptions(): array
    {
        return [
            'options' => [
                [
                    'name' => 'Expresso',
                    'cost' => 49.9,
                    'shipping_method_type' => 'express',
                    'estimated_delivery_time' => ['offset' => ['shipping' => 48]],
                ],
                [
                    'name' => 'Econômico',
                    'cost' => 19.9,
                    'shipping_method_type' => 'standard',
                    'estimated_delivery_time' => ['offset' => ['shipping' => 216]],
                ],
            ],
        ];
    }

    public function test_reads_the_item_id_of_a_url_with_and_without_a_dash(): void
    {
        $provider = $this->provider();

        $this->assertTrue($provider->supportsUrl(self::URL));
        $this->assertTrue($provider->supportsUrl('https://www.mercadolivre.com.br/produto-MLB1234567890'));
        $this->assertFalse($provider->supportsUrl('https://www.mercadolivre.com.br/ryzen-5700'));
    }

    public function test_uses_the_price_of_the_item_when_there_is_no_shipping(): void
    {
        Http::fake([
            'api.mercadolibre.com/items/*' => Http::response($this->item()),
            'api.mercadolibre.com/products/*' => Http::response(['results' => []]),
        ]);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(3000.0, $product['price']);
        $this->assertSame('Notebook Gamer', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame('https://http2.mlstatic.com/D_NQ_NP_2X_1234V-O.jpg', $product['image']);
    }

    public function test_adds_the_shipping_of_the_cep_to_the_price(): void
    {
        Http::fake([
            'api.mercadolibre.com/items/*/shipping_options*' => Http::response($this->shippingOptions()),
            'api.mercadolibre.com/items/*' => Http::response($this->item()),
            'api.mercadolibre.com/products/*' => Http::response(['results' => []]),
        ]);

        $product = $this->provider('01310-100')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(3000.0, $product['product_price']);
        $this->assertSame(3019.9, $product['total_price']);
        $this->assertSame(19.9, $product['shipping']['cost']);
        $this->assertSame(9, $product['shipping']['delivery_days']);
        $this->assertSame('Econômico', $product['shipping']['description']);
        $this->assertSame('01310100', $product['zip_code']);
    }

    public function test_an_item_without_stock_for_the_cep_cannot_be_delivered(): void
    {
        Http::fake([
            'api.mercadolibre.com/items/*/shipping_options*' => Http::response([
                'message' => 'NSOPublicAPI error',
                'detail' => 'stock out for all requested products',
            ], 404),
            'api.mercadolibre.com/items/*' => Http::response($this->item()),
            'api.mercadolibre.com/products/*' => Http::response(['results' => []]),
        ]);

        $product = $this->provider('01310-100')->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertFalse($product['shipping']['deliverable']);
        $this->assertSame('out_of_stock', $product['availability']);
    }

    public function test_the_cheapest_offer_of_the_sellers_wins(): void
    {
        Http::fake([
            'api.mercadolibre.com/items/*' => Http::response($this->item()),
            'api.mercadolibre.com/products/*' => Http::response([
                'results' => [
                    $this->item(['id' => 'MLB1111111111', 'price' => 2500.0, 'seller_id' => 20]),
                    $this->item(['id' => 'MLB2222222222', 'price' => 2800.0, 'seller_id' => 30]),
                ],
            ]),
        ]);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(2500.0, $product['price']);
        $this->assertSame(20, $product['seller']['id']);
        $this->assertSame(3, $product['offer_count']);
    }

    public function test_an_offer_that_is_not_active_is_not_chosen(): void
    {
        Http::fake([
            'api.mercadolibre.com/items/*' => Http::response($this->item(['price' => 2000.0, 'status' => 'closed'])),
            'api.mercadolibre.com/products/*' => Http::response([
                'results' => [
                    $this->item(['id' => 'MLB1111111111', 'price' => 2600.0, 'seller_id' => 20]),
                ],
            ]),
        ]);

        $product = $this->provider()->fetchProduct(self::URL);

        $this->assertNotNull($product);
        $this->assertSame(2600.0, $product['price']);
        $this->assertSame('in_stock', $product['availability']);
    }

    public function test_the_request_carries_the_user_agent(): void
    {
        Http::fake([
            'api.mercadolibre.com/items/*' => Http::response($this->item()),
            'api.mercadolibre.com/products/*' => Http::response(['results' => []]),
        ]);

        $this->provider()->fetchProduct(self::URL);

        Http::assertSent(fn (Request $request): bool => str_contains($request->header('User-Agent')[0] ?? '', 'PriceBuddy'));
    }

    public function test_no_product_when_the_api_does_not_answer(): void
    {
        Http::fake([
            'api.mercadolibre.com/items/*' => Http::response(['error' => 'not found'], 404),
        ]);

        $this->assertNull($this->provider()->fetchProduct(self::URL));
    }
}
