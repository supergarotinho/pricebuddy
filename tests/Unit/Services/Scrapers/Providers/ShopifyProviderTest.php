<?php

namespace Tests\Unit\Services\Scrapers\Providers;

use App\Services\Scrapers\Providers\Presets\ShopifyProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ShopifyProviderTest extends TestCase
{
    /**
     * The public JSON of a Shopify product.
     *
     * @param  array<int, array<string, mixed>>  $variants
     * @return array<string, mixed>
     */
    private function product(?array $variants = null): array
    {
        $variants ??= [[
            'id' => 4211,
            'title' => 'P / M',
            'sku' => 'TS-ON-T-PM',
            'price' => 64999,
            'compare_at_price' => 79999,
            'available' => true,
        ]];

        return [
            'id' => 9384,
            'title' => 'The Surfer People ON T',
            'description' => '<p>Camiseta</p>',
            'vendor' => 'Undo',
            'image' => 'https://undostore.com/cdn/shop/files/surf.jpg',
            'price' => 64999,
            'variants' => $variants,
        ];
    }

    public function test_reads_the_price_of_the_variant_of_the_url(): void
    {
        Http::fake([
            '*' => Http::response($this->product()),
        ]);

        $product = (new ShopifyProvider)->fetchProduct('https://undostore.com/products/the-surfer-people-on-t');

        $this->assertNotNull($product);
        $this->assertSame(649.99, $product['price']);
        $this->assertSame('The Surfer People ON T', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame(4211, $product['variant']['id']);
        $this->assertSame('P / M', $product['variant']['title']);
    }

    public function test_reads_the_variant_of_the_query_string(): void
    {
        Http::fake([
            '*' => Http::response($this->product([
                ['id' => 1, 'title' => 'P', 'price' => 50000, 'available' => true],
                ['id' => 2, 'title' => 'M', 'price' => 64999, 'available' => true],
            ])),
        ]);

        $product = (new ShopifyProvider)->fetchProduct('https://undostore.com/products/the-surfer-people-on-t?variant=2');

        $this->assertNotNull($product);
        $this->assertSame(649.99, $product['price']);
        $this->assertSame(2, $product['variant']['id']);
    }

    public function test_a_variant_without_stock_is_out_of_stock(): void
    {
        Http::fake([
            '*' => Http::response($this->product([
                ['id' => 1, 'title' => 'P', 'price' => 50000, 'available' => false],
            ])),
        ]);

        $product = (new ShopifyProvider)->fetchProduct('https://undostore.com/products/the-surfer-people-on-t');

        $this->assertNotNull($product);
        $this->assertSame('out_of_stock', $product['availability']);
    }

    public function test_it_does_not_support_a_url_that_is_not_a_product(): void
    {
        $provider = new ShopifyProvider;

        $this->assertFalse($provider->supportsUrl('https://undostore.com/collections/tshirts'));
        $this->assertTrue($provider->supportsUrl('https://undostore.com/products/the-surfer-people-on-t'));
    }

    public function test_it_reads_the_json_of_the_product(): void
    {
        Http::fake(function (Request $request) {
            $this->assertSame('https://undostore.com/products/the-surfer-people-on-t.js', $request->url());

            return Http::response($this->product());
        });

        $product = (new ShopifyProvider)->fetchProduct('https://undostore.com/products/the-surfer-people-on-t');

        $this->assertNotNull($product);
        $this->assertSame(649.99, $product['price']);
    }

    public function test_it_asks_the_json_of_the_store_again_when_it_is_rate_limited(): void
    {
        Http::fake([
            '*' => Http::sequence()
                ->push('Too many requests', 429)
                ->push($this->product()),
        ]);

        $product = (new ShopifyProvider)->fetchProduct('https://undostore.com/products/the-surfer-people-on-t');

        $this->assertNotNull($product);
        $this->assertSame(649.99, $product['price']);
        Http::assertSentCount(2);
    }

    public function test_it_asks_the_store_as_a_browser(): void
    {
        Http::fake(function (Request $request) {
            $this->assertStringContainsString('Mozilla/5.0', $request->header('User-Agent')[0] ?? '');

            return Http::response($this->product());
        });

        $product = (new ShopifyProvider)->fetchProduct('https://undostore.com/products/the-surfer-people-on-t');

        $this->assertNotNull($product);
        $this->assertSame(649.99, $product['price']);
    }

    public function test_no_product_when_the_store_does_not_answer(): void
    {
        Http::fake([
            '*' => Http::response([]),
        ]);

        $this->assertNull((new ShopifyProvider)->fetchProduct('https://undostore.com/products/the-surfer-people-on-t'));
    }

    /**
     * The page of the product, with the data of the Schema.org block.
     */
    private function page(): string
    {
        $json = json_encode([
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => 'Nuven 2.1 Vanilla Rainbow',
            'description' => 'Placa de video',
            'sku' => 'NU-21',
            'image' => ['https://undostore.com/cdn/shop/files/nuven.jpg'],
            'offers' => [
                '@type' => 'Offer',
                'priceCurrency' => 'BRL',
                'price' => '649.99',
                'availability' => 'https://schema.org/InStock',
            ],
        ]);

        return '<html><head><script type="application/ld+json">'.$json.'</script></head><body></body></html>';
    }

    public function test_it_reads_the_page_when_the_json_of_the_store_is_rate_limited(): void
    {
        Http::fake(function (Request $request) {
            if (str_ends_with($request->url(), '.js')) {
                return Http::response(['errors' => ['message' => 'TOO_MANY_REQUESTS']], 429);
            }

            return Http::response($this->page());
        });

        $product = (new ShopifyProvider)->fetchProduct('https://undostore.com/products/nuven-2-1-vanilla-rainbow');

        $this->assertNotNull($product);
        $this->assertSame(649.99, $product['price']);
        $this->assertSame('Nuven 2.1 Vanilla Rainbow', $product['title']);
        $this->assertSame('in_stock', $product['availability']);
        $this->assertSame('https://undostore.com/cdn/shop/files/nuven.jpg', $product['image']);
    }

    public function test_it_has_no_product_when_the_page_has_no_data(): void
    {
        Http::fake([
            '*' => Http::response('<html><body></body></html>'),
        ]);

        $this->assertNull((new ShopifyProvider)->fetchProduct('https://undostore.com/products/nuven-2-1-vanilla-rainbow'));
    }
}
