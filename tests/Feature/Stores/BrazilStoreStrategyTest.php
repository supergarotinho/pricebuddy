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

    public function test_the_cash_price_of_cia_pc_is_the_one_of_its_own_price_box(): void
    {
        $store = $this->store('cia-pc');
        $slot = $store->scrape_strategy->price;

        $this->assertNotNull($slot);

        // The page of the store shows the price of other products as well, and
        // the first one is not the product of the URL.
        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->ciaPcPage()),
            $slot,
            'price'
        );

        $this->assertStringNotContainsString('4.788', (string) $value);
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

    public function test_it_reads_the_cash_price_of_pichau(): void
    {
        $store = $this->store('pichau');
        $slot = $store->scrape_strategy->price;

        $this->assertNotNull($slot);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->pichauPage()),
            $slot,
            'price'
        );

        $this->assertStringContainsString('2.199,99', (string) $value);
        $this->assertSame(2199.99, CurrencyHelper::toFloat($value, 'pt_BR', 'BRL'));
    }

    public function test_it_reads_the_name_and_the_image_of_pichau(): void
    {
        $store = $this->store('pichau');

        $title = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->pichauPage()),
            $store->scrape_strategy->title,
            'title'
        );

        $image = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->pichauPage()),
            $store->scrape_strategy->image,
            'image'
        );

        $this->assertSame('Processador AMD Ryzen 9 5900XT, 16-Core, 32-Threads, 3.3GHz (4.8GHz Turbo), Cache 72MB, AM4, 100-100001581WOF', $title);
        $this->assertStringContainsString('media.pichau.com.br', (string) $image);
    }

    public function test_it_reads_the_stock_of_pichau(): void
    {
        $store = $this->store('pichau');
        $slot = $store->scrape_strategy->availability;

        $this->assertNotNull($slot);
        $this->assertSame(ScraperStrategyType::SchemaOrg, $slot->type);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->pichauPage()),
            $slot,
            'availability'
        );

        $this->assertSame(StockStatus::InStock, StockStatus::resolveAvailability($value, $slot));
    }

    public function test_it_reads_the_cash_price_of_netshoes(): void
    {
        $store = $this->store('netshoes-br');
        $slot = $store->scrape_strategy->price;

        $this->assertNotNull($slot);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->netshoesPage()),
            $slot,
            'price'
        );

        $this->assertSame('R$ 313,49', $value);
        $this->assertSame(313.49, CurrencyHelper::toFloat($value, 'pt_BR', 'BRL'));
    }

    public function test_it_reads_the_stock_of_netshoes(): void
    {
        $store = $this->store('netshoes-br');
        $slot = $store->scrape_strategy->availability;

        $this->assertNotNull($slot);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->netshoesPage()),
            $slot,
            'availability'
        );

        $this->assertSame('true', $value);
        $this->assertSame(StockStatus::InStock, StockStatus::resolveAvailability($value, $slot));

        $out = StrategyExtractor::extract(
            (new WebScraperFake)->setBody(str_replace('productavailable="true"', 'productavailable="false"', $this->netshoesPage())),
            $slot,
            'availability'
        );

        $this->assertSame(StockStatus::OutOfStock, StockStatus::resolveAvailability($out, $slot));
    }

    public function test_it_reads_the_name_and_the_image_of_netshoes(): void
    {
        $store = $this->store('netshoes-br');

        $title = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->netshoesPage()),
            $store->scrape_strategy->title,
            'title'
        );

        $image = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->netshoesPage()),
            $store->scrape_strategy->image,
            'image'
        );

        $this->assertSame('Camisa Bahia III 26/27 s/n Torcedor Puma Masculina - Azul Claro', $title);
        $this->assertStringContainsString('static.netshoes.com.br', (string) $image);
    }

    public function test_it_reads_the_price_of_aliexpress_from_the_rendered_page(): void
    {
        $store = $this->store('aliexpress-br');
        $slot = $store->scrape_strategy->price;

        $this->assertNotNull($slot);
        $this->assertSame(ScraperStrategyType::Selector, $slot->type);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->aliexpressPage()),
            $slot,
            'price'
        );

        $this->assertSame('R\$139,60', $value);
        $this->assertSame(139.6, CurrencyHelper::toFloat($value, 'pt_BR', 'BRL'));
    }

    public function test_it_reads_the_name_and_the_image_of_aliexpress(): void
    {
        $store = $this->store('aliexpress-br');

        $title = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->aliexpressPage()),
            $store->scrape_strategy->title,
            'title'
        );

        $image = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->aliexpressPage()),
            $store->scrape_strategy->image,
            'image'
        );

        $this->assertSame('Gabinete Gamer Aquário M-ATX Preto G-Fire USB tipo C - Vidro, Sem Fonte/Fans, CG300B', $title);
        $this->assertStringContainsString('ae-pic-a1.aliexpress-media.com', (string) $image);
    }

    public function test_it_reads_the_stock_of_aliexpress_from_the_schema_of_the_page(): void
    {
        $store = $this->store('aliexpress-br');
        $slot = $store->scrape_strategy->availability;

        $this->assertNotNull($slot);
        $this->assertSame(ScraperStrategyType::SchemaOrg, $slot->type);

        $value = StrategyExtractor::extract(
            (new WebScraperFake)->setBody($this->aliexpressPage()),
            $slot,
            'availability'
        );

        $this->assertSame(StockStatus::InStock, StockStatus::resolveAvailability($value, $slot));
    }

    public function test_aliexpress_is_read_from_the_page_and_says_where_the_buyer_is(): void
    {
        $store = $this->store('aliexpress-br');

        $this->assertSame('api', $store->scraper_service);
        $this->assertStringContainsString('aep_usuc_f', (string) $store->cookies);
        $this->assertStringContainsString('Salvador', (string) $store->cookies);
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
     * The block of the price of a product of the Cia PC, with the price of
     * another product before it, the way the page shows it.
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
    <div class="product-installments">
      <span class="preco-avista precoAvista"> R$ 4.788 , 00 </span>
    </div>
    <div id="product-wrapper" class="product-wrapper">
      <h1>PROCESSADOR AMD RYZEN 7 5700X, 4.6GHZ MAX TURBO, CACHE 36MB, 8 CORE, 16 THREADS, AM4 - 100-100000926WOF</h1>
      <div class="product-info product-availability"><span class="bold">Disponibilidade:</span> Imediata </div>
      <div class="product-price product-price-tray">
        <div id="produto_preco">
          <span class="PrecoPrincipal color-tone-2"> R$ 1.365,00 </span>
          <span id="info_preco">
            <span class="preco-avista precoAvista"> R$ 1.296 , 75 </span>
          </span>
          <span class="preco-parc2"> ou 12 x </span>
          <strong class="preco-parc2"> R$ 136 , 14 </strong>
        </div>
      </div>
    </div>
  </body>
</html>
HTML;
    }

    /**
     * The block of the price of a product of the Netshoes, with the price of
     * another product of the search box before it.
     */
    protected function netshoesPage(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="pt-BR" class="product-page">
  <head>
    <title>Camisa Bahia III 26/27 s/n Torcedor Puma Masculina - Azul Claro | Netshoes</title>
    <meta property="og:image" content="https://static.netshoes.com.br/produtos/camisa-bahia-iii-2627-sn-torcedor-puma-masculina/62/PI3-772K-162/PI3-772K-162_default.jpg"/>
    <meta name="description" content="Compre Camisa Bahia III 26/27 s/n Torcedor Puma Masculina - Azul Claro"/>
  </head>
  <body>
    <div class="suggest__product">
      <p class="suggest__product__price"> R$ 999,99 </p>
    </div>
    <h1>Camisa Bahia III 26/27 s/n Torcedor Puma Masculina - Azul Claro</h1>
    <div class="buybox-item selectable desktop" productavailable="true">
      <div class="buybox-item__content__price">
        <div class="price ">
          <div aria-label="A partir de R$ 313,49" class="price-box">
            <div class="price-box__saleInCents">
              <span class="saleInCents-value"> R$ 313,49 </span>
              <span class="discount-payment-benefit"> no Pix </span>
            </div>
          </div>
        </div>
        <div class="payment-method">
          <p><span>ou R$ 329,99 em até 4x sem juros</span></p>
        </div>
      </div>
    </div>
  </body>
</html>
HTML;
    }

    /**
     * The block of the price of a product of the Pichau.
     */
    protected function pichauPage(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="pt-BR" class="light">
  <head>
    <title>Processador AMD Ryzen 9 5900XT | Pichau</title>
    <script type="application/ld+json">
    {"@context":"https://schema.org","@type":"Product","name":"Processador AMD Ryzen 9 5900XT, 16-Core, 32-Threads, 3.3GHz (4.8GHz Turbo), Cache 72MB, AM4, 100-100001581WOF","image":"https://media.pichau.com.br/media/catalog/product/cache/74c1057f7991b4edb2bc7bdaa94de933/1/0/100-100001581wof.jpg","offers":{"@type":"Offer","priceCurrency":"BRL","price":"2588.22","availability":"https://schema.org/InStock"}}
    </script>
  </head>
  <body>
    <h1 class="MuiTypography-root MuiTypography-h6 mui-1ri6pu6-product_info_title" data-cy="product-page-title">Processador AMD Ryzen 9 5900XT, 16-Core, 32-Threads, 3.3GHz (4.8GHz Turbo), Cache 72MB, AM4, 100-100001581WOF</h1>
    <div class="MuiBox-root mui-ysen8z-availabilityBox">
      <div class="mui-1llxyz2-availability_sku">
        <span title="Produto será enviado a partir da data informada na descrição." class="mui-fqetw3-availability">Produto Disponível</span>
      </div>
    </div>
    <div class="MuiBox-root mui-qw3ga7-price_from">de <span class="mui-3ij2mi-strikeThrough">R$&nbsp;2.840,90</span> por:</div>
    <span class="mui-whrtxo-price_vista_text-smallFontsPricePix">à vista</span>
    <div class="mui-1jk88bq-price_vista-extraSpacePriceVista">R$&nbsp;2.199,99</div>
    <span class="mui-1vuxjsq-price_vista_additional-smallFontsPricePix">no PIX com 15% desconto</span>
    <div class="MuiBox-root mui-s1fvsl-section">
      <div class="mui-7ie9un-price_total">R$&nbsp;2.588,22</div>
    </div>
  </body>
</html>
HTML;
    }

    /**
     * The block of the price of a product of the AliExpress, the way the
     * rendered page shows it: the price before the discount, the price of the
     * product and the note of the product that is already in Brazil.
     */
    protected function aliexpressPage(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="pt">
  <head>
    <meta property="og:image" content="https://ae-pic-a1.aliexpress-media.com/kf/Ac7f228b852064999a14f82ad43a29946H.jpeg"/>
    <meta name="description" content="Compre Gabinete Gamer Aquario M-ATX Preto G-Fire USB tipo C no Aliexpress por 139,60"/>
    <script type="application/ld+json">
    {"@context":"https://schema.org","@type":"Product","name":"Gabinete Gamer Aquário M-ATX Preto G-Fire USB tipo C - Vidro, Sem Fonte/Fans, CG300B","brand":{"@type":"Brand","name":"G-FIRE"},"offers":{"@type":"Offer","availability":"https://schema.org/InStock","url":"https://pt.aliexpress.com/item/1005009898812795.html","priceCurrency":"BRL","price":"139.60"}}
    </script>
  </head>
  <body>
    <h1 data-pl="product-title" data-tticheck="true">Gabinete Gamer Aquário M-ATX Preto G-Fire USB tipo C - Vidro, Sem Fonte/Fans, CG300B</h1>
    <div class="price-default--wrap--uwQneeq">
      <div class="price-default--defaultPriceWrap--KDy9nWP">
        <span class="price-default--original--CWcHOit" style="color: rgb(90, 90, 90);">R\$179,60</span>
        <span class="price-default--current--F8OlYIo" style="color: rgb(235, 40, 31);">R\$139,60</span>
      </div>
    </div>
    <div class="vat-installment--wrap--MyYzjZo"><span class="vat-installment--item--Fgco36c">Produto ja no Brasil</span></div>
  </body>
</html>
HTML;
    }
}
