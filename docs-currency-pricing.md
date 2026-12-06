# INR product entry and USD storefront pricing

Product `base_price`, `discount_price`, variation overrides and adjustments are stored in **INR**. Existing numeric product values are unchanged and are now interpreted as INR. If an existing dataset was actually entered in USD, review and migrate those source numbers before deploying this change. Existing order totals are retained as USD.

## Rate source and refresh

The Laravel backend fetches `https://api.frankfurter.dev/v2/rate/INR/USD`. Frankfurter publishes reference rates from official sources and requires no API key: https://frankfurter.dev/javascript/. This is an online reference rate, not a tick-by-tick tradable or bank settlement quote. No currency markup is added.

The current quote is persisted in `exchange_rates`. The existing Laravel scheduler refreshes it hourly. A priced API request also refreshes an hour-old/missing quote. After a failed refresh, a five-minute cooldown avoids repeatedly calling the unavailable provider. A saved quote up to seven calendar days old can be reused during an outage; older/missing quotes produce a retryable 503 rather than displaying INR with a dollar symbol. Unpriced content and administration remain accessible.

## Deploy

```sh
php artisan migrate --force
php artisan currency:refresh
```

Deploy the matching frontend and backend together and keep the existing `schedule:run` cron running every minute. `php artisan schedule:list` should show an hourly currency refresh alongside the twice-daily Logistics directory import and pending manual-sync check. No new API credentials are needed.

The provider must be reachable with valid HTTPS verification. Production normally uses the hosting PHP certificate configuration. An optional backend-only `EXCHANGE_RATE_CA_BUNDLE` can point to a trusted CA bundle on installations with custom certificate settings; no certificate verification is disabled. Local development uses an ignored bundle from Windows' trusted root certificate stores. Do not deploy that local filesystem path or bundle as an application credential.

## API and rounding

- Admin product responses and writes remain INR. The product forms/list label amounts with ₹ / INR.
- Public catalog, related products, search suggestions, cart and wishlist product responses return the existing price fields in USD, plus `currency: "USD"` and `pricing` metadata containing the source currency, chosen rate and publication date.
- USD price filters compare the converted, cent-rounded effective product price. Admin price filters remain INR.
- Variation amounts resolve their INR override or base-plus-adjustment first, then convert to USD. An explicit converted pivot price prevents rounding separate components from changing the final unit price.
- Each USD unit price is rounded to cents before multiplication by quantity. Cart totals, proforma PDFs and saved orders use that same rule. Selected variation IDs are checked against the actual product before order creation, and client-supplied prices are ignored.
- Guest carts refresh their product data from the public API when restored. Unavailable/unconverted cached prices block checkout and PDF generation until refreshed.

## Saved orders

New orders store their USD totals, currency, INR→USD rate and rate date. Items snapshot the INR source unit price, USD unit/subtotal, SKU and selected options. Later rate or product changes do not reprice stored orders, PDFs or email totals. Existing orders receive the `USD` currency label without changing numeric amounts.

The frontend sends the displayed cart's exchange rate at order placement. If it differs from the server's current rate, the backend returns 409 so the cart can be refreshed and the customer can review the updated total. Destination validation through Logistics remains in place.

## Verification

`php vendor/bin/pest` covers public/admin currency separation, variations, discount zeroes, USD price filtering, authenticated cart/wishlist prices, online refresh, invalid quotes, outages, cent rounding and immutable order receipts. Browser tests cover INR admin entry, guest-cart repricing and USD PDF amounts.
