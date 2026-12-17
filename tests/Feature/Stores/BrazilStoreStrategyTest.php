<?php

namespace Tests\Feature\Stores;

use App\Enums\ScraperStrategyType;
use App\Enums\StockStatus;
use App\Models\Store;
use App\Services\Helpers\CurrencyHelper;
use App\Services\StrategyExtractor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Jez500\WebScraperForLaravel\WebScraperFake;
use Tests\TestCase;

/**
 * The strategy of the Brazilian stores that are read from the page.
 *
 * The HTML of each test is the block of the page of the real store, so the
 * selector of the store is checked against the page it has to read.
 */
class BrazilStoreStrategyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('buddy:setup-stores', ['country' => 'brazil'])->assertSuccessful();
    }

    public function test_it_reads_the_cash_price_of_aeroluz(): void
    {
        $store = $this->store('aeroluz');
        $slot = $store->scrape_strategy->price;

        $this->assertNotNull($slot);
        $this->assertSame(ScraperStrategyType::Selector, $slot->type);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->aeroluzPage()),
            $slot,
            'price'
        );

        $this->assertSame('R$ 2.399,90', $value);
        $this->assertSame(2399.9, CurrencyHelper::toFloat($value, 'pt_BR', 'BRL'));
    }

    public function test_it_reads_the_stock_of_aeroluz_from_the_cart_button(): void
    {
        $store = $this->store('aeroluz');
        $slot = $store->scrape_strategy->availability;

        $this->assertNotNull($slot);

        $unavailable = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->aeroluzPage()),
            $slot,
            'availability'
        );

        $this->assertSame('0', $unavailable);
        $this->assertSame(StockStatus::OutOfStock, StockStatus::resolveAvailability($unavailable, $slot));

        $available = StrategyExtractor::extract(
            (new WebScraperFake)->setBody(str_replace('data-available-quantity="0"', 'data-available-quantity="7"', $this->aeroluzPage())),
            $slot,
            'availability'
        );

        $this->assertSame(StockStatus::InStock, StockStatus::resolveAvailability($available, $slot));
    }

    public function test_it_reads_the_cash_price_of_cia_pc(): void
    {
        $store = $this->store('cia-pc');
        $slot = $store->scrape_strategy->price;

        $this->assertNotNull($slot);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->ciaPcPage()),
            $slot,
            'price'
        );

        $this->assertSame('R$ 1.296 , 75', $value);
        $this->assertSame(1296.75, CurrencyHelper::toFloat($value, 'pt_BR', 'BRL'));
    }

    public function test_it_reads_the_stock_of_cia_pc_from_the_schema_of_the_page(): void
    {
        $store = $this->store('cia-pc');
        $slot = $store->scrape_strategy->availability;

        $this->assertNotNull($slot);
        $this->assertSame(ScraperStrategyType::SchemaOrg, $slot->type);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->ciaPcPage()),
            $slot,
            'availability'
        );

        $this->assertSame(StockStatus::InStock, StockStatus::resolveAvailability($value, $slot));

        $out = StrategyExtractor::extract(
            (new WebScraperFake)->setBody(str_replace('schema.org/InStock', 'schema.org/OutOfStock', $this->ciaPcPage())),
            $slot,
            'availability'
        );

        $this->assertSame(StockStatus::OutOfStock, StockStatus::resolveAvailability($out, $slot));
    }

    public function test_cia_pc_is_read_from_the_page_and_not_from_an_api(): void
    {
        $store = $this->store('cia-pc');

        $this->assertSame('api', $store->scraper_service);
        $this->assertTrue($store->missing_price_out_of_stock);
    }

    protected function store(string $slug): Store
    {
        return Store::query()->where('slug', $slug)->firstOrFail();
    }

    /**
     * The block of the price of a product of the Aeroluz.
     */
    protected function aeroluzPage(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="pt-BR">
  <body>
    <section class="section product-section container" data-product-box data-section-product>
    <div class="product-wrap">
    <div class="right-container">
    <div class="product-infos">
    <div class="product-name-price" data-name-price>
      <div class="name-reference">
        <p class="reference">100-100001581WOF</p>
        <h1 class="name">Processador AMD Ryzen 9 5900XT 4.8GHz Max Turbo AM4</h1>
      </div>
      <div class='price-wrapper price'>
        <div class="pix-and-slip">
          <svg class='icon'><use xlink:href="#icon-pix"/></svg>
          <span>R$ 2.399,90</span> no pix ou boleto
        </div>
        <div class="block-installments">
          <svg class='icon'><use xlink:href="#icon-credit-cart"/></svg>
          <div class="column">
            <div class="price-main"><span>ou R$ 2.823,41</span></div>
            <p class='installments'>12x de <span>R$ 235,28</span> sem juros</p>
          </div>
        </div>
      </div>
    </div>
    </div>
    </div>
    </div>
    </section>
    <form action="" class="add-to-cart" data-product-purchase data-product-id="3614">
      <div class="quantity-selector">
        <input class="input" data-available-quantity="0" name="quantity" readonly type="number" value="1"/>
      </div>
    </form>
  </body>
</html>
HTML;
    }

    /**
     * The block of the price of a product of the Cia PC.
     */
    protected function ciaPcPage(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="pt-br">
  <head>
    <meta property="og:image" content="https://images.tcdn.com.br/img/img_prod/1159412/produto.jpg"/>
    <script type="application/ld+json">
    {"@type":"Product","name":"PROCESSADOR AMD RYZEN 7 5700X","offers":{"@type":"Offer","price":"1365.00","priceCurrency":"BRL","availability":" http://schema.org/InStock"}}
    </script>
  </head>
  <body>
    <div id="product-wrapper" class="product-wrapper">
      <h1>PROCESSADOR AMD RYZEN 7 5700X, 4.6GHZ MAX TURBO, CACHE 36MB, 8 CORE, 16 THREADS, AM4 - 100-100000926WOF</h1>
      <div class="product-info product-availability"><span class="bold">Disponibilidade:</span> Imediata </div>
      <div class="product-price product-price-tray">
        <div id="produto_preco">
          <span class="PrecoPrincipal color-tone-2"> R$ 1.365,00 </span>
          <span class="preco-avista precoAvista"> R$ 1.296 , 75 </span>
          <span class="preco-parc2"> ou 12 x </span>
          <strong class="preco-parc2"> R$ 136 , 14 </strong>
        </div>
      </div>
    </div>
  </body>
</html>
HTML;
    }
}
