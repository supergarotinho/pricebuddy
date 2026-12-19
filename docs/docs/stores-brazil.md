# Brazilian stores

The Brazil preset adds eighteen Brazilian retailers to PriceBuddy, in Brazilian
reais (`BRL`) and the `pt_BR` locale:

| Store | Domains | Scraper service | Needs a CEP |
|---|---|---|---|
| Mercado Livre BR | mercadolivre.com.br | `mercadolivre` provider | Yes |
| KaBuM | kabum.com.br | `kabum` provider | No |
| Netshoes | netshoes.com.br | `vtex` provider | Yes |
| Magazine Luiza | magazineluiza.com.br | `vtex` provider | Yes |
| Pague Menos | paguemenos.com.br | `vtex` provider | Yes |
| Drogasil | drogasil.com.br | `vtex` provider | Yes |
| Cia PC | ciapc.com.br | Browser (API) | No |
| Livestore Online | livestoreonline.com.br | HTTP | No |
| Undo Store | undostore.com | `shopify` provider | No |
| Alligator Shop | alligatorshop.com.br | Browser (API) | No |
| Smart Info Store | smartinfostore.com.br | Browser (API) | No |
| Gigantec | gigantech.com.br | Browser (API) | No |
| Pichau | pichau.com.br | Browser (API) | No |
| Glacon | glacon.com.br | HTTP | No |
| Aeroluz | aeroluz.com.br | Browser (API) | No |
| Lojas Renner | lojasrenner.com.br | HTTP | No |
| Shopee BR | shopee.com.br | `shopee` provider | Yes |
| AliExpress BR | aliexpress.com | `aliexpress` provider | No |

Five of the stores publish a product API, so their price comes from the API
instead of the page, and the AliExpress is read from the page its browser
renders. Six scraper providers read them:

| Provider | Kind | What it reads |
|---|---|---|
| `mercadolivre` | Product data | The item, the offers of every seller of its catalog product and the shipping options of the CEP. |
| `vtex` | Product data | The catalog of the store, the offers of every seller and the delivery options of the CEP. |
| `kabum` | Product data | The price with the discount of the coupon of the product. |
| `shopify` | Product data | The public JSON of the product. |
| `shopee` | Product data | The product of the API, the cheapest variation of it, the tax of the import and the shipping of the CEP. |
| `aliexpress` | Product data | The page the browser renders, with the price of the product, the shipping of the destination and the tax of the import. |

The providers are free, need no key and are served by the store itself, so
there is nothing to pay for and no third party in the way.

## Requirements

The six providers are in the `feat/brazilian-stores` branch of the
`supergarotinho/pricebuddy` fork, so run the command on an image built from
that branch, not on the upstream image.

## Add the stores

Run the setup command on the app container:

```bash
docker compose exec app php artisan buddy:setup-stores brazil
```

The command creates the provider instances the stores need and then the
eighteen stores. It prints one line per provider and per store.

| Option | What it does |
|---|---|
| `--update` | Replace the configuration of the stores that already exist. It overwrites custom settings. |
| `--cep=01310-100` | Set the CEP of every store that uses one. Without it the CEP of the preset is used. |
| `--city=Salvador` | Set the city the shipping is calculated for. Only AliExpress uses it. |
| `--coupon=CUPOM10` | Set the coupon of the stores that use one. |
| `--proxy=http://host:port` | Set the HTTP proxy the requests of every provider go through, for example a residential proxy. |

For example, to set up the stores with a different CEP:

```bash
docker compose exec app php artisan buddy:setup-stores brazil --cep=90010-000
```

And to read the stores that block a data centre connection through a
residential proxy:

```bash
docker compose exec app php artisan buddy:setup-stores brazil --proxy=http://177.30.57.244:5050
```

::: tip
`buddy:create-stores` does not create the provider instances, so a store of a
provider would have no provider to read it with. Use `buddy:setup-stores` for
the Brazil preset.
:::

## Store options

A store of a provider has its own options, under **Provider options** in the
store form, one `key=value` per line:

```text
zip_code=01310-100
```

| Option | Used by | What it does |
|---|---|---|
| `zip_code` | `mercadolivre`, `vtex`, `shopee`, `aliexpress` | The CEP of the shipping cost and the delivery check. The price of Mercado Livre and of Shopee is the total price of the item for this CEP. |
| `proxy_url` | every provider of a store API | The HTTP proxy the requests of the provider go through, for example a residential proxy service. It is needed for the stores that block a data centre connection. |
| `vtex_account` | `vtex` | The name of the VTEX account of the store, for example `drogariasp`. The catalog API of the account is used instead of the domain of the store, which is useful when the site answers a plain request with a bot protection page. |
| `city` | `aliexpress` | The city the shipping is calculated for, for example `Salvador`. The CEP alone does not say which city it is. |
| `coupon` | `kabum` | The coupon code to check against the coupon of the product. |

A key that the provider does not support is ignored, and PriceBuddy writes a
warning to the log.

The provider instance holds the defaults, so a CEP can be set once for every
store of a retailer under **Settings > Scraping > Scraper providers**, and a
store can override it with its own option.

## The cash price (Pix and boleto)

Brazilian retailers show two prices for the same product: the price of the
card, with interest or without it, and the price that is paid in one payment,
by Pix or by boleto. The cash price is the lower one and it is what most
buyers pay, so it is the price that PriceBuddy follows.

Each store reaches its cash price in its own way:

| Store | Where the cash price comes from |
|---|---|
| Netshoes, Magazine Luiza, Pague Menos, Drogasil, Cia PC | The installment of one payment of the catalog API of the VTEX store, the one the store labels as *à vista*, *boleto* or *Pix*. |
| KaBuM | The price with the discount of the coupon of the product, which is the price of the page. |
| Pichau, Gigantec | The price the store labels as **À Vista**, the `AvistaPrice` of the page. |
| Alligator Shop, Smart Info Store | The Schema.org data of the page, which holds the price of Pix or boleto. |
| Livestore Online | The block of the price with the discount of Pix that the store shows on the product page. |
| Glacon | The price of the page, the one the store shows as *à vista no PIX*. |
| Aeroluz | The block of the price with Pix or boleto of the product page. |
| Lojas Renner | The Schema.org data of the page. Renner sells with its own card, with other cards and with Pix, and the price of the product is the same in all of them. |
| Shopee, AliExpress | The price of the product itself, without the price of a first order. |

## Products that are not available

Some retailers remove the price of a product when it runs out of stock, so the
page has a title and no price. PriceBuddy reads that as a failed scrape, and
the URL of the product cannot be added.

The stores that do this have the **Treat a missing price as out of stock**
option on, so a page with a title and no price is a product that is out of
stock. The option is on for Alligator Shop, Smart Info Store, Gigantec,
Pichau, Glacon and Aeroluz.

## Mercado Livre

The same product is sold by many sellers, and the price and the delivery
change with the CEP, so the provider:

1. Reads the item of the URL from the API.
2. Reads the other items of its catalog product, which are the offers of the
   other sellers.
3. Reads the shipping options of every offer for the CEP of the store. This is
   the data behind the **formas de envio e prazos** button of the item page.
4. Picks the offer with the lowest total price, price plus shipping.

An item that has no stock for the CEP answers with an error in the shipping
options endpoint, so it is not an offer for that CEP.

The monitored price is the **total price**, price plus shipping, because that is
what the buyer pays for the CEP of the store. The price of the item alone is
kept in the `product_price` field.

The item and the shipping options are public. The list of the offers of a
catalog product needs a token, so a free Mercado Livre application can be set
on the provider, under **Client ID** and **Client secret**:

1. Create an application in the [Mercado Livre developer site](https://developers.mercadolivre.com.br/).
2. Copy the client id and the client secret.
3. Paste them into the `mercadolivre` provider under **Settings > Scraping >
   Scraper providers** and save.

Without them the provider still works, but it only uses the offer of the URL
instead of comparing every seller.

## VTEX stores (Netshoes, Magazine Luiza, Pague Menos, Drogasil)

A VTEX store serves its catalog API on its own domain. The provider looks the
product up by the id in the URL, by the sku at the end of the slug or by the
slug itself, then compares the offers of every seller, so the cheapest seller
wins. This is what a marketplace store needs.

The price that is followed is the **cash price**: the installment of one
payment of the offer, the one that the store labels as *à vista*, *boleto* or
*Pix*. When the offer has no such installment, the price of the offer is used.

The delivery options of the CEP come from the checkout simulation endpoint of
the store, so the store shows the delivery cost and the delivery time for the
CEP of the store.

Drogasil answers a plain request with a bot protection page, so its store has
the `vtex_account=drogariasp` option and the price comes from the catalog API
of the account.

## KaBuM and the coupon

KaBuM attaches a coupon to many products and shows it on the product page, next
to the button that adds the coupon to the price. The page shows the price
**without** the coupon, so the provider reads the coupon from the page, applies
its discount and monitors the price the buyer pays.

The coupon is found on the page itself, so nothing has to be configured:

- The coupon code comes from the stamp of the page, like `CUPOM AMDNATALINO`.
- The discount comes from the text of the stamp, like "ganhe 12% OFF neste item".
  A coupon that gives an amount, like "R$ 50 OFF", is read as well.
- The coupon is checked in the coupon service of KaBuM, which tells whether it
  is still valid, until when, and how many uses are left.

The price of the product without the coupon stays in the `product_price` field.
The coupon, its discount and its conditions are in the `coupon`,
`coupon_discount_percentage`, `coupon_description`, `coupon_valid`,
`coupon_valid_until` and `coupon_remaining` fields.

For example, product 938497 (AMD Ryzen 7 5700) has the coupon `AMDNATALINO`
attached to it, which gives 12% off, so the price that is monitored is 967.99
BRL and the price without the coupon is 1099.99 BRL.

To check that the coupon of a product is the one you want, set it on the store
with `coupon=CUPOM10` or on the provider instance. The provider then checks
that code in the coupon service on its own, and tells you whether it is valid.
A code that does not exist is reported as not valid.

## Shopee and AliExpress

Both are marketplaces, so the price of a product is not a single number: it
depends on the variation that is bought and on where it is delivered to.

**Shopee** reads the product of the API that the site itself uses. The
provider compares every variation of the product and takes the cheapest one,
then adds the tax of the import and the shipping of the CEP of the store, so
the monitored price is the total price of the item for that CEP. A product that
comes from abroad pays the tax of the import and a product that is sold in
Brazil does not. The price of the product alone is kept in the
`product_price` field, and the shipping is in the `shipping` field.

**AliExpress** is read from the page that the browser of the scraper service
renders, because the page of a product is built by JavaScript: the HTML that
arrives without the browser has no price in it at all. The price that is
followed is the total of the item for the destination of the store: the price
of the product itself (and **not** the price of a first order) plus the tax of
the import plus the shipping of the destination. A product that is already in
Brazil pays no tax, and a shipping that the site shows as free is zero. The
store keeps the cookie of the destination (`aep_usuc_f`) with the country, the
currency and the city, so the page answers in reais and for the city of the
store. The price of the product alone is in the `product_price` field, the
shipping in the `shipping` field and the tax in the `tax` field.

## The cookies of a session

Some stores only answer a session of a buyer: Shopee answers a request without
a session with the error `90309999`, and the edge of the Netshoes answers a
browser it does not know with a block page. The **Cookies** field of the store
holds the cookies of a session of the browser, and the provider and the browser
of the scraper service send them with the request.

To read them in Firefox, open the page of the product, press **F12**, open the
**Network** tab, reload the page, right-click the first request and choose
**Copy > Copy as cURL**. The value of `-H 'Cookie: ...'` of the copied text is
what goes in the **Cookies** field of the store.

::: warning
The browser of the image of the project ignores the cookies, the user agent
and the proxy, so use the image of the fork (`supergarotinho/seleniumbase-scrapper`) before you rely on them.
:::

## Check the selector of a store read from the page

A store that is read from the page has a selector for the price, the title, the
image and the stock. A store that shows its price only to a browser, or that is
behind a bot protection, needs a browser, and the page that the browser reads is
the one that tells which selector reads the price. The `buddy:dump-page` command
prints that page:

```bash
# The page of the product, as the service of the store reads it
php artisan buddy:dump-page "https://www.aeroluz.com.br/produto/..." --store=aeroluz --out=page.html

# The elements that have a price or a stock in the class, to find the selector
php artisan buddy:dump-page "https://www.aeroluz.com.br/produto/..." --store=aeroluz --elements
```

The command uses the scraper service of the store, with its own options, so the
page is the one the app really reads. With `--service=http` the page is read
with a plain request, and with `--service=api` it is read with the browser of
the `scraper` container. A store that reads its price from an API, like Shopee
or AliExpress, has a page as well, so the browser reads it when no service is
given.

The stores that read the price of the page do it this way:

| Store | Price | Stock |
|---|---|---|
| Cia PC | `#produto_preco .preco-avista` (the cash price, the one of Pix or boleto) | The Schema.org data of the page |
| Aeroluz | `.product-section .price-wrapper .pix-and-slip span` (the cash price) | The quantity of the cart button (`data-available-quantity`) |
| Pichau | `[class*="price_vista-extraSpacePriceVista"]` (the cash price) | The Schema.org data of the page |
| Glacon | The Schema.org data of the page (the cash price) | `.stock` |
| Netshoes | `.price-box__saleInCents .saleInCents-value` (the price with Pix) | `.buybox-item` (`productavailable`) |
| Livestore Online | `.js-payment-discount-price-product` (the price with Pix) | The Schema.org data of the page |

> A page of a store shows the price of other products as well, so a selector
> that is not bound to the price box of the product reads the price of another
> product. The selector of Cia PC is bound to `#produto_preco` for that reason.

## Stores read from the page

Livestore Online, Glacon and Lojas Renner are read with the HTTP service, from
the price and the stock label of the page. Renner is a store of Next.js and
Endeca, and its price comes from the Schema.org data of the page.

Alligator Shop, Smart Info Store, Gigantec, Pichau and Aeroluz are behind a bot
protection, so they use the browser based API service. Keep the `scraper`
service running and use **Stores > [store] > Test** with a product URL before
you add products.

::: warning
Pichau was in maintenance when the preset was made, so its scrapes fail until
the site is back. Gigantec sits behind a Cloudflare check, so it needs the
browser service and a clean browser profile. Cia PC, Glacon and Aeroluz answer
a request that comes from a data centre IP with a block page, so they need a
residential connection as well.
:::

## A proxy for the stores that block a data centre connection

Several retailers answer a request that comes from a data centre IP with a
block page, so their price cannot be read. The providers that talk to the API
of a store read the page through a proxy when the store has one:

```text
proxy_url=http://host:port
```

Set it on the store, under **Provider options**, or once for every store of a
retailer under **Settings > Scraping > Scraper providers > [provider] > Default
HTTP proxy**. A proxy with a user and a password is written in the URL, like
`http://user:pass@host:port`.

The stores that are read from the page instead of an API use the
`custom_proxy` provider as their scraper service, which reads the page
through a proxy that an admin configures in the settings.

::: warning
The stores that need a browser read their page in the scraper container, and
the image of the project ignores a proxy, a cookie and an extra header: the
endpoint parses those parameters and never gives them to the browser. The
project uses an image of its own (`supergarotinho/seleniumbase-scrapper`) that does, so use it
before you rely on a proxy for a store that is read with a browser:

```yaml
image: supergarotinho/seleniumbase-scrapper:latest
```

The proxy of a browser is an HTTP proxy that speaks the `CONNECT` method, the
same one every browser uses for `https`. It is set on the store, under
**Provider options**, as `proxy=http://host:port`, or on every store at once
with the setup command:

```bash
php artisan buddy:setup-stores brazil --update --proxy=http://host:port
```

::: tip
The browser of the container also takes the cookie of the store and the extra
headers, so a store that shows its price for the destination of the buyer, such
as AliExpress, answers with the price of that destination.
:::

## Test the stores

After the setup, test every store with its test URL, under **Stores > [store] >
Test**. The test shows the title, the price, the image, the availability and
the shipping that the provider read, so you can see the shipping cost and the
delivery time of the CEP before you add a product.

A store that fails with a 403 usually means the request came from a data
centre IP. Several Brazilian retailers only answer residential connections, so
run PriceBuddy on a residential connection or through a residential proxy.
