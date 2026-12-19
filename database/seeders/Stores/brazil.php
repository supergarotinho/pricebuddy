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
                'value' => 'h1',
                'type' => 'selector',
            ],
            'price' => [
                'value' => '.price-box__saleInCents .saleInCents-value',
                'type' => 'selector',
            ],
            'image' => [
                'value' => 'meta[property=og:image]|content',
                'type' => 'selector',
            ],
            'description' => [
                'value' => 'meta[name=description]|content',
                'type' => 'selector',
            ],
            'availability' => [
                'value' => '.buybox-item|productavailable',
                'type' => 'selector',
                'match' => [
                    'in_stock' => ['type' => 'regex', 'value' => '(?i)^true$'],
                    'out_of_stock' => ['type' => 'regex', 'value' => '(?i)^false$'],
                    'default' => 'out_of_stock',
                ],
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            // The edge of the store answers a browser of Linux with "Access
            // Denied", and answers a browser of Windows with the page, so the
            // browser says it is a Windows one. The browser of the image of the
            // project ignores this option: use the image of the fork of that image.
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=8000\nuser-agent=Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36",
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://www.netshoes.com.br/p/chuteira-campo-mizuno-morelia-classic-unissex-2FU-8377-114',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A VTEX store whose catalog API is unavailable, so the page is read with the browser. The price is the cash price, the one the store labels as "no Pix", and not the price of the card. The stock is the availability of the buy box of the product. A product that is not available has no price, and a missing price means out of stock, so the URL of a product that is unavailable can still be added. The browser of the store says it is a Windows one, because the edge of the store answers a Linux browser with a block page.',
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
                'value' => '.js-payment-discount-price-product',
                'type' => 'selector',
            ],
            'image' => [
                'value' => 'meta[property=og:image]|content',
                'type' => 'selector',
            ],
            'description' => [
                'value' => 'meta[name=description]|content',
                'type' => 'selector',
            ],
            'availability' => [
                'value' => null,
                'type' => 'schema_org',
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
        'notes' => 'A store of Nuvemshop: the page is read with the HTTP scraper. The price is the price with the discount of Pix, which the store shows on the product page, and not the price of the card. The stock comes from the Schema.org data of the page.',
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
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://www.alligatorshop.com.br/produtos',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Dooca: the price comes from the Schema.org data of the page, which is the price with Pix or boleto, and not the price of the card. A product that is not available has no price, and a missing price means out of stock, so the URL of a product that is unavailable can still be added.',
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
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://www.smartinfostore.com.br/placa-de-video-leadertech-rx580-8gb-gddr5-256-bits-pv-lt-rx580-8g-d5',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Dooca: the price comes from the Schema.org data of the page, which is the price with Pix or boleto, and not the price of the card. A product that is not available has no price, and a missing price means out of stock, so the URL of a product that is unavailable can still be added.',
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
                'value' => '[data-price-type="AvistaPrice"] .price',
                'type' => 'selector',
            ],
            'image' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'availability' => [
                'value' => '.stock',
                'type' => 'selector',
                'match' => [
                    'in_stock' => ['type' => 'regex', 'value' => '(?i)em estoque|in stock'],
                    'default' => 'out_of_stock',
                ],
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=5000",
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://www.gigantec.com.br/',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'The store is behind a Cloudflare check, so the browser scraper reads it. The price is the cash price, the one the store labels as "A Vista", and not the price of the card. A product that is not available has no price, and a missing price means out of stock, so the URL of a product that is unavailable can still be added.',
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
                'value' => '[class*="price_vista-extraSpacePriceVista"]',
                'type' => 'selector',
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
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://www.pichau.com.br/computador-pichau-gamer-orpheus-amd-ryzen-5-5600x-geforce-rtx-3050-6gb-16gb-ddr4-ssd-m-2-480gb-45808',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Magento: the page is behind a bot protection, so the browser scraper reads it. The price is the cash price, the one the store labels as "à vista ... no PIX", and not the price of the card. The stock is the label of the availability of the page ("Produto Disponível"). A product that is not available has no price, and a missing price means out of stock, so the URL of a product that is unavailable can still be added.',
    ],
    [
        'name' => 'Cia PC',
        'slug' => 'cia-pc',
        'domains' => [
            ['domain' => 'ciapc.com.br'],
            ['domain' => 'www.ciapc.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'h1',
                'type' => 'selector',
            ],
            'price' => [
                'value' => '#produto_preco .preco-avista',
                'type' => 'selector',
            ],
            'image' => [
                'value' => 'meta[property=og:image]|content',
                'type' => 'selector',
            ],
            'description' => [
                'value' => 'meta[name=description]|content',
                'type' => 'selector',
            ],
            'availability' => [
                'value' => null,
                'type' => 'schema_org',
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=3000",
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://www.ciapc.com.br/placas-de-video/geforce/gpu-pcyes-rtx-2060-super-8gb-gddr6-256-bits-3x-dp-2x-hdmi-black-pvr20608tigr6df4',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Tray: the page is read with the browser scraper, because the site is behind a bot protection that blocks a datacenter connection. The price that is monitored is the cash price, the one of the boleto or Pix payment (the "preco-avista" block of the price box of the product), and not the price of the card. The stock comes from the Schema.org data of the page. A product that is not available has no price, and a missing price means out of stock, so the URL of a product that is unavailable can still be added.',
    ],
    [
        'name' => 'Glacon',
        'slug' => 'glacon',
        'domains' => [
            ['domain' => 'glacon.com.br'],
            ['domain' => 'www.glacon.com.br'],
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
                'value' => 'meta[property=og:image]|content',
                'type' => 'selector',
            ],
            'description' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'availability' => [
                'value' => '.stock',
                'type' => 'selector',
                'match' => [
                    'in_stock' => ['type' => 'regex', 'value' => '(?i)em estoque|in stock|[úu]ltimas unidades'],
                    'out_of_stock' => ['type' => 'regex', 'value' => '(?i)indispon[ií]vel|out of stock|esgotado'],
                    'default' => 'out_of_stock',
                ],
            ],
        ],
        'settings' => [
            'scraper_service' => 'http',
            'scraper_service_settings' => '',
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://glacon.com.br/produto/monitor-samsung-essential-s3-27-full-hd-ips-120hz-5ms-hdmi-ls27f320galmzd/',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of WordPress and WooCommerce: the price is the price of the Pix payment, the one the store shows as "a vista no PIX", and not the price of the card. The site is behind a bot protection that blocks a datacenter connection, so it needs a residential connection. A product that is not available has no price, and a missing price means out of stock, so the URL of a product that is unavailable can still be added.',
    ],
    [
        'name' => 'Aeroluz',
        'slug' => 'aeroluz',
        'domains' => [
            ['domain' => 'aeroluz.com.br'],
            ['domain' => 'www.aeroluz.com.br'],
        ],
        'scrape_strategy' => [
            'title' => [
                'value' => 'h1',
                'type' => 'selector',
            ],
            'price' => [
                'value' => '.product-section .price-wrapper .pix-and-slip span',
                'type' => 'selector',
            ],
            'image' => [
                'value' => 'meta[property=og:image]|content',
                'type' => 'selector',
            ],
            'description' => [
                'value' => 'meta[name=description]|content',
                'type' => 'selector',
            ],
            'availability' => [
                'value' => 'input[data-available-quantity]|data-available-quantity',
                'type' => 'selector',
                'match' => [
                    'in_stock' => ['type' => 'regex', 'value' => '^[1-9]'],
                    'out_of_stock' => ['type' => 'regex', 'value' => '^0$'],
                    'default' => 'out_of_stock',
                ],
            ],
        ],
        'settings' => [
            'scraper_service' => 'api',
            'scraper_service_settings' => "wait-until=domcontentloaded\nsleep=5000",
            'missing_price_out_of_stock' => true,
            'test_url' => 'https://www.aeroluz.com.br/produto/water-cooler-redragon-ccw-3015r-360mm-preto-argb-com-display-lcd-ccw-3015r-3249',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'The price is the price of the Pix or boleto payment, the one the store shows in the block of the price (the "pix-and-slip" block), and not the price of the card. The stock is the quantity the page shows in the cart button, so a product that is not available is out of stock while the page still shows its price, and the price is kept as a reference. The page is read with the browser scraper, because the block of the price only appears when the page is loaded.',
    ],
    [
        'name' => 'Lojas Renner',
        'slug' => 'lojas-renner',
        'domains' => [
            ['domain' => 'lojasrenner.com.br'],
            ['domain' => 'www.lojasrenner.com.br'],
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
                'value' => 'meta[property=og:image]|content',
                'type' => 'selector',
            ],
            'description' => [
                'value' => null,
                'type' => 'schema_org',
            ],
            'availability' => [
                'value' => null,
                'type' => 'schema_org',
            ],
        ],
        'settings' => [
            'scraper_service' => 'http',
            'scraper_service_settings' => '',
            'test_url' => 'https://www.lojasrenner.com.br/p/batom-liquido-longa-duracao-maybelline-superstay-matte-ink-5ml-amazonian/-/A-547288853-COR547288853-MAYUYAMA.br.lr',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'A store of Next.js and Endeca: the price comes from the Schema.org data of the page, which is the price of the product. Renner sells with its own card, with other cards and with Pix, and the price of the product is the same in all of them, so the price that is monitored is the price that is paid. The shipping of the CEP is not added to the price.',
    ],
    [
        'name' => 'Shopee BR',
        'slug' => 'shopee-br',
        'domains' => [
            ['domain' => 'shopee.com.br'],
            ['domain' => 'www.shopee.com.br'],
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
            'scraper_service' => 'shopee',
            'scraper_service_settings' => "zip_code=40040-090",
            'test_url' => 'https://shopee.com.br/Mochila-com-Corda%C3%A3o-Leve-e-Grande-Capacidade-Imperme%C3%A1vel-para-Nata%C3%A7%C3%A3o-Praia-Piscina-Compartimento-Seco-e-%C3%9Amido-i.1512212414.20998319133',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'notes' => 'The price comes from the API of Shopee: the cheapest variation of the product is compared, and the tax of the import and the shipping of the CEP are added to it, so the price that is monitored is the total price of the item for the CEP of the store. A product that comes from abroad pays the tax of the import, and a product that is sold in Brazil does not. Change the CEP in the scraper service settings of the store. Shopee answers a request without the session of a buyer with the error 90309999, so the cookies of a session of the browser (the cookies of the store) are sent with the request: paste them in the field "Cookies" of the store.',
    ],
    [
        'name' => 'AliExpress BR',
        'slug' => 'aliexpress-br',
        'domains' => [
            ['domain' => 'aliexpress.com'],
            ['domain' => 'www.aliexpress.com'],
            ['domain' => 'pt.aliexpress.com'],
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
            'scraper_service' => 'aliexpress',
            'scraper_service_settings' => "zip_code=40040-090\ncity=Salvador",
            'test_url' => 'https://pt.aliexpress.com/item/1005008187017898.html',
            'locale_settings' => [
                'locale' => 'pt_BR',
                'currency' => 'BRL',
            ],
        ],
        'cookies' => 'aep_usuc_f={"site":"glo","c_tp":"BRL","region":"BA","b_locale":"pt_BR","continent":"SA","country":"br","city":"Salvador"}',
        'notes' => 'A marketplace: the page of the product is built by JavaScript, so the provider reads the page the browser of the scraper service renders, with the cookie of the store, which says that the buyer is in Brazil, in Salvador. The price that is monitored is the total of the item for that destination: the price of the product itself (and not the price of a first order) plus the tax of the import (a product that is already in Brazil pays none) plus the shipping of the destination. The price of the product alone is in the product_price field, the shipping in the shipping field and the tax in the tax field. The browser of the image of the project ignores the cookie: use the image of the fork (supergarotinho/seleniumbase-scrapper).',
    ],
];

