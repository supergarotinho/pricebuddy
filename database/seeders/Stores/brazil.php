<?php

/**
 * The stores of Brazil.
 *
 * The stores that have a public product API use a scraper provider, so the
 * price comes from the API instead of the HTML of the page:
 *
 *   mercadolivre  Mercado Livre, the offers of every seller and the shipping
 *                 of the CEP
 *   vtex          A VTEX store, the offers of every seller and the delivery
 *                 options of the CEP
 *   kabum         KaBuM, the price with the discount of the coupon of the
 *                 product
 *
 * The other stores are read from the page itself.
 *
 * The CEP of a store is set in the scraper service settings of the store, one
 * key=value per line, for example "zip_code=01310-100".
 */

return [
    [
        'name' => 'Mercado Livre BR',
        'slug' => 'mercadolivre-br',
        'domains' => [
            ['domain' => 'mercadolivre.com.br'],
            ['domain' => 'www.mercadolivre.com.br'],
            ['domain' => 'produto.mercadolivre.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'title',
                'type' => 'json',
            ],
            'price' => [
                'value' => 'total_price',
                'type' => 'json',
            ],
            'image' => [
                'value' => 'image',
                'type' => 'json',
            ],
            'description' => [
                'value' => 'description',
                'type' => 'json',
            ],
            'availability' => [
                'value' => 'availability',
                'type' => 'json',
                'match' => [
                    'in_stock' => ['type' => 'match', 'value' => 'in_stock'],
                    'out_of_stock' => ['type' => 'match', 'value' => 'out_of_stock'],
                    'default' => 'out_of_stock',
                ],
            ],
            'shipping' => [
                'value' => 'shipping.description',
                'type' => 'json',
            ],
        ],
        'settings' => [
            'scraper_service' => 'mercadolivre',
            'scraper_service_settings' => "zip_code=01310-100",
            'test_url' => 'https://produto.mercadolivre.com.br/MLB-4755564328-notebook-gamer-asus-rog-strix-g16-g614jir-n3054w-i9-rtx4070-_JM',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'The price is the cheapest offer of every seller plus the shipping of the CEP, so it is the total price of the item for the CEP of the store. The shipping endpoint of the API is the data of the "formas de envio" button of the item page. Change the CEP in the scraper service settings of the store.',
    ],
    [
        'name' => 'KaBuM',
        'slug' => 'kabum',
        'domains' => [
            ['domain' => 'kabum.com.br'],
            ['domain' => 'www.kabum.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'title',
                'type' => 'json',
            ],
            'price' => [
                'value' => 'price',
                'type' => 'json',
            ],
            'image' => [
                'value' => 'image',
                'type' => 'json',
            ],
            'description' => [
                'value' => 'description',
                'type' => 'json',
            ],
            'availability' => [
                'value' => 'availability',
                'type' => 'json',
                'match' => [
                    'in_stock' => ['type' => 'match', 'value' => 'in_stock'],
                    'out_of_stock' => ['type' => 'match', 'value' => 'out_of_stock'],
                    'default' => 'out_of_stock',
                ],
            ],
        ],
        'settings' => [
            'scraper_service' => 'kabum',
            'scraper_service_settings' => '',
            'test_url' => 'https://www.kabum.com.br/produto/938497/processador-amd-ryzen-7-5700-3-7-ghz-4-6ghz-max-turbo-cache-20mb-8-nucleos-16-threads-am4-sem-video-integrado-100-100000743sbx',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'KaBuM attaches a coupon to the product and the page shows the price without it. The coupon is found on the page itself, so the price that is monitored is the price of the product with the discount of the coupon applied, which is the price the buyer pays. The price without the coupon is in the product_price field, and the coupon, its discount and its conditions are in the coupon, coupon_discount_percentage, coupon_description, coupon_valid, coupon_valid_until and coupon_remaining fields. A coupon code can be set in the scraper service settings of the store, as "coupon=CODIGO", to check that the coupon of the product is the one you want.',
    ],
    [
        'name' => 'Netshoes',
        'slug' => 'netshoes-br',
        'domains' => [
            ['domain' => 'netshoes.com.br'],
            ['domain' => 'www.netshoes.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'title',
                'type' => 'json',
            ],
            'price' => [
                'value' => 'price',
                'type' => 'json',
            ],
            'image' => [
                'value' => 'image',
                'type' => 'json',
            ],
            'description' => [
                'value' => 'description',
                'type' => 'json',
            ],
            'availability' => [
                'value' => 'availability',
                'type' => 'json',
                'match' => [
                    'in_stock' => ['type' => 'match', 'value' => 'in_stock'],
                    'out_of_stock' => ['type' => 'match', 'value' => 'out_of_stock'],
                    'default' => 'out_of_stock',
                ],
            ],
            'shipping' => [
                'value' => 'shipping.description',
                'type' => 'json',
            ],
        ],
        'settings' => [
            'scraper_service' => 'vtex',
            'scraper_service_settings' => "zip_code=01310-100",
            'test_url' => 'https://www.netshoes.com.br/p/chuteira-campo-mizuno-morelia-classic-unissex-2FU-8377-114',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A VTEX store: the price comes from the catalog API of the store and the cheapest seller wins. The price is the product price and the delivery cost of the CEP is in the shipping field.',
    ],
    [
        'name' => 'Magazine Luiza',
        'slug' => 'magazineluiza-br',
        'domains' => [
            ['domain' => 'magazineluiza.com.br'],
            ['domain' => 'www.magazineluiza.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'title',
                'type' => 'json',
            ],
            'price' => [
                'value' => 'price',
                'type' => 'json',
            ],
            'image' => [
                'value' => 'image',
                'type' => 'json',
            ],
            'description' => [
                'value' => 'description',
                'type' => 'json',
            ],
            'availability' => [
                'value' => 'availability',
                'type' => 'json',
                'match' => [
                    'in_stock' => ['type' => 'match', 'value' => 'in_stock'],
                    'out_of_stock' => ['type' => 'match', 'value' => 'out_of_stock'],
                    'default' => 'out_of_stock',
                ],
            ],
            'shipping' => [
                'value' => 'shipping.description',
                'type' => 'json',
            ],
        ],
        'settings' => [
            'scraper_service' => 'vtex',
            'scraper_service_settings' => "zip_code=01310-100",
            'test_url' => 'https://www.magazineluiza.com.br/console-sony-playstation-5-slim-digital-825-gb-branco/p/cb167fbh9g/ga/gap5/',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A VTEX store: the price comes from the catalog API of the store and the cheapest seller wins, which is what the marketplace of the store needs.',
    ],
    [
        'name' => 'Pague Menos',
        'slug' => 'pague-menos',
        'domains' => [
            ['domain' => 'paguemenos.com.br'],
            ['domain' => 'www.paguemenos.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'title',
                'type' => 'json',
            ],
            'price' => [
                'value' => 'price',
                'type' => 'json',
            ],
            'image' => [
                'value' => 'image',
                'type' => 'json',
            ],
            'description' => [
                'value' => 'description',
                'type' => 'json',
            ],
            'availability' => [
                'value' => 'availability',
                'type' => 'json',
                'match' => [
                    'in_stock' => ['type' => 'match', 'value' => 'in_stock'],
                    'out_of_stock' => ['type' => 'match', 'value' => 'out_of_stock'],
                    'default' => 'out_of_stock',
                ],
            ],
            'shipping' => [
                'value' => 'shipping.description',
                'type' => 'json',
            ],
        ],
        'settings' => [
            'scraper_service' => 'vtex',
            'scraper_service_settings' => "zip_code=01310-100",
            'test_url' => 'https://www.paguemenos.com.br/power-calcio-600mg-com-60-comprimidos/p/40979',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A VTEX store: the price comes from the catalog API of the store.',
    ],
[
        'name' => 'Livestore Online',
        'slug' => 'livestore-online',
        'domains' => [
            ['domain' => 'livestoreonline.com.br'],
            ['domain' => 'www.livestoreonline.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => '.js-product-name',
                'type' => 'selector',
            ],
            'price' => [
                'value' => '#price_display',
                'type' => 'selector',
            ],
            'image' => [
                'value' => '.js-product-item-image|src',
                'type' => 'selector',
            ],
            'description' => [
                'value' => 'meta[name=description]|content',
                'type' => 'selector',
            ],
            'availability' => [
                'value' => '.js-stock-label',
                'type' => 'selector',
                'match' => [
                    'in_stock' => ['type' => 'regex', 'value' => 'estoque|dispon'],
                    'default' => 'out_of_stock',
                ],
            ],
        ],
        'settings' => [
            'scraper_service' => 'http',
            'scraper_service_settings' => '',
            'test_url' => 'https://www.livestoreonline.com.br/produtos/memoria-ram-corsair-vengeance-32gb-2x16gb-ddr5-6000mhz-cl36-amd-expo-intel-xmp-cinza-cmk32gx5m2e6000z36/',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Nuvemshop: the page is read with the HTTP scraper. The price is the price of the page and the stock is the "Estoque" tag of the page.',
    ],
    [
        'name' => 'Undo Store',
        'slug' => 'undo-store',
        'domains' => [
            ['domain' => 'undostore.com'],
            ['domain' => 'www.undostore.com'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'title',
                'type' => 'json',
            ],
            'price' => [
                'value' => 'price',
                'type' => 'json',
            ],
            'description' => [
                'value' => 'description',
                'type' => 'json',
            ],
            'availability' => [
                'value' => 'availability',
                'type' => 'json',
                'match' => [
                    'in_stock' => ['type' => 'match', 'value' => 'in_stock'],
                    'out_of_stock' => ['type' => 'match', 'value' => 'out_of_stock'],
                    'default' => 'out_of_stock',
                ],
            ],
        ],
        'settings' => [
            'scraper_service' => 'shopify',
            'scraper_service_settings' => '',
            'test_url' => 'https://undostore.com/products/the-surfer-people-on-t',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A Shopify store: the price comes from the public JSON of the product. The store has no marketplace, so there is only one seller.',
    ],
    [
        'name' => 'Drogasil',
        'slug' => 'drogasil',
        'domains' => [
            ['domain' => 'drogasil.com.br'],
            ['domain' => 'www.drogasil.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'title',
                'type' => 'json',
            ],
            'price' => [
                'value' => 'price',
                'type' => 'json',
            ],
            'image' => [
                'value' => 'image',
                'type' => 'json',
            ],
            'description' => [
                'value' => 'description',
                'type' => 'json',
            ],
            'availability' => [
                'value' => 'availability',
                'type' => 'json',
                'match' => [
                    'in_stock' => ['type' => 'match', 'value' => 'in_stock'],
                    'out_of_stock' => ['type' => 'match', 'value' => 'out_of_stock'],
                    'default' => 'out_of_stock',
                ],
            ],
            'shipping' => [
                'value' => 'shipping.description',
                'type' => 'json',
            ],
        ],
        'settings' => [
            'scraper_service' => 'vtex',
            'scraper_service_settings' => "zip_code=01310-100\nvtex_account=drogariasp",
            'test_url' => 'https://www.drogasil.com.br/dr-good-melatonina-0-21mg-60-unidades.html',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A VTEX store: the price comes from the catalog API of the account drogariasp, because the site itself answers a plain request with a bot protection page. The cheapest seller wins.',
    ],
    [
        'name' => 'Alligator Shop',
        'slug' => 'alligator-shop',
        'domains' => [
            ['domain' => 'alligatorshop.com.br'],
            ['domain' => 'www.alligatorshop.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'price' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'image' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'availability' => [
                'value' => null,
                'type' => 'schema_org',
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=3000",
            'test_url' => 'https://www.alligatorshop.com.br/produtos',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Dooca: the page is behind a bot protection, so the browser scraper reads it. The price is the product data of the page.',
    ],
    [
        'name' => 'Smart Info Store',
        'slug' => 'smart-info-store',
        'domains' => [
            ['domain' => 'smartinfostore.com.br'],
            ['domain' => 'www.smartinfostore.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'price' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'image' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'availability' => [
                'value' => null,
                'type' => 'schema_org',
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=3000",
            'test_url' => 'https://www.smartinfostore.com.br/placa-de-video-leadertech-rx580-8gb-gddr5-256-bits-pv-lt-rx580-8g-d5',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Dooca: the page is behind a bot protection, so the browser scraper reads it. The price is the product data of the page.',
    ],
    [
        'name' => 'Gigantec',
        'slug' => 'gigantec',
        'domains' => [
            ['domain' => 'gigantec.com.br'],
            ['domain' => 'www.gigantec.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'price' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'image' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'availability' => [
                'value' => null,
                'type' => 'schema_org',
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=5000",
            'test_url' => 'https://www.gigantec.com.br/',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'The store is behind a Cloudflare check, so the browser scraper reads it. The price is the product data of the page.',
    ],
    [
        'name' => 'Pichau',
        'slug' => 'pichau',
        'domains' => [
            ['domain' => 'pichau.com.br'],
            ['domain' => 'www.pichau.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'price' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'image' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'availability' => [
                'value' => null,
                'type' => 'schema_org',
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=3000",
            'test_url' => 'https://www.pichau.com.br/computador-pichau-gamer-orpheus-amd-ryzen-5-5600x-geforce-rtx-3050-6gb-16gb-ddr4-ssd-m-2-480gb-45808',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Magento: the page is behind a bot protection and was in maintenance during the setup, so the browser scraper reads it. The price is the product data of the page.',
    ],
];
