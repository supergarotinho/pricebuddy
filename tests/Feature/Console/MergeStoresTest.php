<?php

namespace Tests\Feature\Console;

use App\Models\Product;
use App\Models\Store;
use App\Models\Url;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The command that merges the stores that are the same retailer into one.
 */
class MergeStoresTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Two stores of the same retailer, with a URL and a price each.
     *
     * @return array{0: Store, 1: Store, 2: Product}
     */
    private function duplicates(): array
    {
        $keeper = Store::factory()->createOne([
            'name' => 'Magazine Luiza',
            'slug' => 'magazine-luiza',
            'domains' => [['domain' => 'magazineluiza.com.br']],
        ]);

        $copy = Store::factory()->createOne([
            'name' => 'Magazine Luiza',
            'slug' => 'magazineluiza-br',
            'domains' => [['domain' => 'magazineluiza.com.br']],
        ]);

        $product = Product::factory()->createOne();

        return [$keeper, $copy, $product];
    }

    public function test_it_says_when_no_store_is_duplicated(): void
    {
        Store::factory()->createOne(['name' => 'KaBuM', 'domains' => [['domain' => 'kabum.com.br']]]);

        $this->artisan('buddy:stores-merge')
            ->expectsOutputToContain('No store is duplicated')
            ->assertSuccessful();
    }

    public function test_it_shows_what_it_would_do_and_changes_nothing(): void
    {
        [$keeper, $copy, $product] = $this->duplicates();

        $url = Url::factory()->createOne([
            'product_id' => $product->id,
            'store_id' => $copy->id,
            'url' => 'https://www.magazineluiza.com.br/p/console',
        ]);

        $this->artisan('buddy:stores-merge')
            ->expectsOutputToContain('Nothing was changed')
            ->assertSuccessful();

        $this->assertDatabaseHas('stores', ['id' => $copy->id]);
        $this->assertSame($copy->id, $url->fresh()->store_id);
        $this->assertDatabaseHas('stores', ['id' => $keeper->id]);
    }

    public function test_it_moves_the_urls_and_the_prices_to_the_store_that_stays(): void
    {
        [$keeper, $copy, $product] = $this->duplicates();

        $url = Url::factory()->createOne([
            'product_id' => $product->id,
            'store_id' => $copy->id,
            'url' => 'https://www.magazineluiza.com.br/p/console',
        ]);

        $price = $url->prices()->create(['price' => 1999.90, 'store_id' => $copy->id]);

        $this->artisan('buddy:stores-merge', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseMissing('stores', ['id' => $copy->id]);
        $this->assertDatabaseHas('stores', ['id' => $keeper->id]);

        $this->assertSame($keeper->id, $url->fresh()->store_id);
        $this->assertSame($keeper->id, $price->fresh()->store_id);
    }

    public function test_it_merges_the_url_that_the_store_that_stays_already_has(): void
    {
        [$keeper, $copy, $product] = $this->duplicates();

        $kept = Url::factory()->createOne([
            'product_id' => $product->id,
            'store_id' => $keeper->id,
            'url' => 'https://www.magazineluiza.com.br/p/console',
        ]);

        // The path of a URL is read in lower case, so this one is the same URL
        // of the store that stays.
        $duplicate = Url::factory()->createOne([
            'product_id' => $product->id,
            'store_id' => $copy->id,
            'url' => 'https://www.magazineluiza.com.br/P/Console',
        ]);

        $duplicate->prices()->create(['price' => 1899.00, 'store_id' => $copy->id]);

        $this->artisan('buddy:stores-merge', ['--force' => true])->assertSuccessful();

        // The URL of the copy has the same product and the same normalized URL,
        // so its price goes to the URL that stays and the copy is removed.
        $this->assertDatabaseMissing('urls', ['id' => $duplicate->id]);
        $this->assertDatabaseHas('prices', ['url_id' => $kept->id, 'store_id' => $keeper->id, 'price' => 1899.00]);
    }

    public function test_it_merges_a_copy_that_has_only_one_of_the_domains(): void
    {
        $keeper = Store::factory()->createOne([
            'name' => 'Netshoes',
            'slug' => 'netshoes',
            'domains' => [['domain' => 'netshoes.com.br'], ['domain' => 'www.netshoes.com.br']],
        ]);

        $copy = Store::factory()->createOne([
            'name' => 'Netshoes',
            'slug' => 'netshoes-br',
            'domains' => [['domain' => 'www.netshoes.com.br']],
        ]);

        $this->artisan('buddy:stores-merge', ['--force' => true])->assertSuccessful();

        $this->assertDatabaseMissing('stores', ['id' => $copy->id]);
        $this->assertDatabaseHas('stores', ['id' => $keeper->id]);
    }

    public function test_the_store_of_the_keep_option_stays(): void
    {
        [$keeper, $copy] = $this->duplicates();

        $this->artisan('buddy:stores-merge', ['--force' => true, '--keep' => 'magazineluiza-br'])->assertSuccessful();

        $this->assertDatabaseHas('stores', ['id' => $copy->id]);
        $this->assertDatabaseMissing('stores', ['id' => $keeper->id]);
    }
}
