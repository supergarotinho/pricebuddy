# The browser of the PriceBuddy with the proxy, the cookie, the header, the
# window and the blocked URLs.
#
# The image of the project (jez500/seleniumbase-scrapper) reads none of them:
# the endpoint parses the parameters and never gives them to the browser. So a
# store that blocks a data centre connection, such as Shopee, and a store that
# shows the price of the destination of the buyer, such as AliExpress, cannot
# be read without this image.
#
# The endpoint of this image also gives back the cookies of the session of the
# browser, so a request that follows the page of the browser can carry them.
#
# api/endpoints/article.py is a copy of the endpoint of the image of the
# project, with the proxy, the cookie, the extra headers, the event that ends
# the load of the page, the locale, the time zone, the user agent, the window
# and the blocked URLs given to the browser. When the endpoint of the image of
# the project changes, this copy has to be refreshed with the same changes.
#
# Build it with:
#     docker compose build scraper && docker compose up -d
FROM jez500/seleniumbase-scrapper:latest

COPY api/endpoints/article.py /SeleniumBase/api/endpoints/article.py
COPY entrypoint.sh /docker-entrypoint-scraper.sh

RUN chmod +x /docker-entrypoint-scraper.sh

# The display of the browser with a window.
ENV DISPLAY=:99

ENTRYPOINT ["/usr/bin/tini", "--", "/docker-entrypoint-scraper.sh"]
