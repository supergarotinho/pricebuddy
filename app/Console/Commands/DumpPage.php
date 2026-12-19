<?php

namespace App\Console\Commands;

use App\Enums\ScraperService;
use App\Models\Store;
use Illuminate\Console\Command;
use Jez500\WebScraperForLaravel\Facades\WebScraper;
use Jez500\WebScraperForLaravel\WebScraperApi;

/**
 * Prints the page of a product URL, the way the scraper service of the store
 * reads it.
 *
 * A store that is behind a bot protection only tells its price to a browser, so
 * the page that the browser of the app reads is the one that says which selector
 * reads the price. This command prints that page, and the elements that have a
 * price or a stock in the class, so the selector of a store is set from the page
 * itself instead of from a guess.
 *
 *     php artisan buddy:dump-page "https://www.pichau.com.br/produto" --store=pichau --elements
 *
 * The page is written to a file with "--out", and the elements are printed with
 * "--elements", so the output that matters is small enough to read.
 */
class DumpPage extends Command
{
    const COMMAND = 'buddy:dump-page';

    /**
     * The words of the class of the elements that carry the price.
     */
    protected const array PRICE_WORDS = ['price', 'preco', 'preço', 'pix', 'boleto', 'valor', 'parcel'];

    /**
     * The words of the class of the elements that carry the stock.
     */
    protected const array STOCK_WORDS = ['stock', 'estoque', 'avail', 'dispon'];

    /**
     * The name and signature of the console command.
     */
    protected $signature = self::COMMAND
        .' {url : The URL of the product}'
        .' {--store= : The slug of the store, to use its scraper service and its options}'
        .' {--service= : The scraper service, "http" (a plain request) or "api" (the browser)}'
        .' {--options= : The options of the service, one key=value per line}'
        .' {--out= : The file to write the page to, instead of the output}'
        .' {--elements : Also print the elements that have a price or a stock in the class}';

    /**
     * The console command description.
     */
    protected $description = 'Print the page of a product URL, as the scraper service of the store reads it';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $url = trim((string) $this->argument('url'));

        if ($url === '' || ! in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)) {
            $this->error('The URL of the product is missing or is not an http or https URL.');

            return self::FAILURE;
        }

        $store = $this->store();
        $service = (string) ($this->option('service') ?: ($store?->scraper_service ?: ScraperService::Http->value));

        // The store and the service are printed before the page is read, so a
        // page that does not come back still says which service was used.
        $this->components->twoColumnDetail('Store', $store?->slug ?? '-');
        $this->components->twoColumnDetail('Store service', $service);

        if (! in_array($service, ScraperService::values(), true)) {
            // A store that reads its price from an API still has a page, and the
            // page is what tells which selector reads the price when the API of
            // the store is blocked. So the browser reads it.
            $this->components->twoColumnDetail('Service', $service.' (a página é lida pelo navegador)');
            $service = ScraperService::Api->value;
        }

        $scraper = WebScraper::make($service)
            ->setConnectTimeout(30)
            ->setRequestTimeout(120);

        if ($service === ScraperService::Api->value) {
            /** @var WebScraperApi $scraper */
            $scraper->setScraperApiBaseUrl(
                config('price_buddy.scraper_api_url', 'http://scraper:3000')
            );
        }

        $scraper = $scraper
            ->from($url)
            ->setUseCache(false)
            ->setOptions($this->scraperOptions($store));

        $scraper->get();

        $body = $scraper->getBody();

        if (! is_string($body) || $body === '') {
            $this->error('The page came back empty.');

            foreach ($scraper->getErrors() as $error) {
                $this->line('  '.json_encode($error, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Service', $service);
        $this->components->twoColumnDetail('Size', strlen($body).' bytes');
        $this->components->twoColumnDetail('Cookies', $store?->cookies ? 'yes' : 'no');

        $out = trim((string) $this->option('out'));

        if ($out !== '') {
            file_put_contents($out, $body);
            $this->components->twoColumnDetail('Page', $out);
        } else {
            $this->output->write($body);
        }

        if ($this->option('elements')) {
            $this->elements($body);
        }

        return self::SUCCESS;
    }

    /**
     * The store the command reads the service and the options of.
     */
    protected function store(): ?Store
    {
        $slug = trim((string) $this->option('store'));

        if ($slug === '') {
            return null;
        }

        return Store::query()->where('slug', $slug)->first();
    }

    /**
     * The options of the scraper service: the ones of the command, or the ones
     * of the store.
     *
     * @return array<string, string>
     */
    protected function scraperOptions(?Store $store): array
    {
        $raw = trim((string) $this->option('options'));

        if ($raw === '') {
            return $store?->scraper_options ?? [];
        }

        $options = [];

        foreach (preg_split('/\R/', $raw) ?: [] as $option) {
            if (! str_contains($option, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $option, 2);
            $options[trim($key)] = trim($value);
        }

        return $options;
    }

    /**
     * The elements of the page that carry the price or the stock, with the class
     * and the text of each one.
     */
    protected function elements(string $body): void
    {
        $crawler = new \Symfony\Component\DomCrawler\Crawler($body);
        $rows = [];

        foreach ($crawler->filter('*') as $node) {
            if (! $node instanceof \DOMElement) {
                continue;
            }

            $class = $node->getAttribute('class');

            if ($class === '') {
                continue;
            }

            $kind = $this->kind($class);

            if ($kind === null) {
                continue;
            }

            $text = trim(preg_replace('/\s+/u', ' ', $node->textContent) ?? '');

            if ($text === '' || mb_strlen($text) > 140) {
                continue;
            }

            $rows[] = [$kind, $node->nodeName, $class, $text];
        }

        if ($rows === []) {
            $this->line('No element with a price or a stock in the class was found.');

            return;
        }

        $this->newLine();
        $this->table(['Kind', 'Tag', 'Class', 'Text'], $rows);
    }

    /**
     * Whether the class of an element carries the price or the stock.
     */
    protected function kind(string $class): ?string
    {
        $class = mb_strtolower($class);

        foreach (self::STOCK_WORDS as $word) {
            if (str_contains($class, $word)) {
                return 'stock';
            }
        }

        foreach (self::PRICE_WORDS as $word) {
            if (str_contains($class, $word)) {
                return 'price';
            }
        }

        return null;
    }
}
