<?php

namespace Tests\Feature\Console;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The command that prints the page of a product URL, the way the scraper
 * service of the store reads it.
 */
class DumpPageTest extends TestCase
{
    use RefreshDatabase;

    protected function page(): string
    {
        return <<<'HTML'
<!doctype html>
<html lang="pt-BR">
  <body>
    <h1 class="name">Um produto</h1>
    <div class="price-wrapper">
      <div class="pix-and-slip"><span>R$ 2.399,90</span> no pix ou boleto</div>
    </div>
    <div class="stock">Em estoque</div>
  </body>
</html>
HTML;
    }

    public function test_it_fails_without_a_url(): void
    {
        $this->artisan('buddy:dump-page', ['url' => ''])->assertFailed();
    }

    public function test_it_reads_the_page_with_the_browser_when_the_store_uses_an_api(): void
    {
        // A store that reads its price from an API still has a page, and the
        // page is what tells which selector reads the price.
        $this->artisan('buddy:dump-page', [
            'url' => 'https://example.com/p',
            '--service' => 'shopee',
        ])
            ->doesntExpectOutputToContain('does not read a page')
            ->assertFailed();
    }

    public function test_it_writes_the_page_of_the_url(): void
    {
        Http::fake(['*' => Http::response($this->page(), 200)]);

        $path = tempnam(sys_get_temp_dir(), 'dump-page');

        $this->artisan('buddy:dump-page', [
            'url' => 'https://example.com/p',
            '--service' => 'http',
            '--out' => $path,
        ])->assertSuccessful();

        $this->assertStringContainsString('R$ 2.399,90', (string) file_get_contents($path));

        @unlink($path);
    }

    public function test_it_prints_the_page_when_there_is_no_file(): void
    {
        Http::fake(['*' => Http::response($this->page(), 200)]);

        $this->artisan('buddy:dump-page', [
            'url' => 'https://example.com/p',
            '--service' => 'http',
        ])
            ->expectsOutputToContain('R$ 2.399,90')
            ->assertSuccessful();
    }

    public function test_it_prints_the_elements_with_a_price_or_a_stock(): void
    {
        Http::fake(['*' => Http::response($this->page(), 200)]);

        $this->artisan('buddy:dump-page', [
            'url' => 'https://example.com/p',
            '--service' => 'http',
            '--elements' => true,
        ])
            ->expectsOutputToContain('R$ 2.399,90')
            ->expectsOutputToContain('Em estoque')
            ->assertSuccessful();
    }
}
