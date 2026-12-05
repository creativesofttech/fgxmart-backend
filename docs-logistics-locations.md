# FGX Logistics location directory

FGX Logistics is the only editor for countries and postal records. FGXmart maintains a read-only relational copy, with separate local IDs and Logistics source IDs. Countries retain their existing local IDs so product assignments and saved addresses remain valid.

## Backend environment

```dotenv
FGXLOGISTICS_API_URL=http://localhost:8000
FGXMART_API_USERNAME=
FGXMART_API_PASSWORD=
```

Use the integration credentials configured in Logistics. Set them only on the Laravel backend, never in Nuxt public config. Production requires an HTTPS Logistics URL. The client uses HTTP Basic authentication and does not follow redirects. After environment changes, clear/rebuild Laravel's configuration cache.

## Deploy and initialize

```sh
php artisan migrate --force
php artisan logistics:sync-locations
```

The migration archives the old comma-separated table as `legacy_zipcode_lists` and creates individual postcode/area rows. It preserves the archive and does not automatically reverse the schema/data changes on rollback. Back up the database before deploying; an application rollback requires restoring the compatible database backup.

The sync reads every page of `/api/v1/countries`, then every page of `/api/v1/zipcodes?country_id=...`, with 100 records per page. It paces requests for the shared 60/minute Logistics limit and respects 429 responses. A full import can take several minutes even though most countries have empty postcode lists. All fetched records are validated before a transaction updates the directory. Any fetch/validation/import failure retains the previous directory. Overlapping imports are blocked.

Both upstream endpoints return active records only. A successful complete import deactivates local countries/postal rows absent from the response; it does not delete historical records. A failed or partial response must never be treated as an empty directory. The API has no snapshot revision: changes during pagination that alter totals or repeat IDs abort the import; other concurrent edits converge on a subsequent import.

## Automatic refresh

Laravel schedules `logistics:sync-locations` every five minutes, skipping overlapping runs. For development keep this process running alongside the two application servers:

```sh
php artisan schedule:work
```

In production configure the hosting scheduler to execute `php artisan schedule:run` every minute. Defining a Laravel schedule alone does not start a background worker. If a full sync lasts longer than five minutes, the next scheduled attempt waits for a later slot. Reboots stop the development processes.

## Application behavior

- `/admin/countries` and `/admin/zipcodes` are read-only directory views. Refresh view reloads local records; run the Artisan command for an immediate upstream sync. Old mutation routes are removed.
- Public country lists exclude inactive countries. Public postcode lookup searches active records, groups duplicate postcode areas, and returns paginated strings plus `meta`. Admin postcode lookup retains individual area records and supports country, text and activity filters.
- Header postcode search queries the local API and loads more pages on request. Stored selections are checked with an exact postcode lookup, including codes beyond the first page.
- New/updated addresses require a locally active country. At order submission, including saved addresses, the backend queries Logistics again. Inactive countries/unknown postcodes are rejected and upstream failures return a retryable 503.
- A country with no known postcode catalog can retain a free-text postcode. An empty directory is not a carrier serviceability guarantee. The upstream API cannot distinguish a never-maintained catalog from an entirely deactivated catalog on a first import; retain postcode history and do not use directory presence as a shipping quote.
- Logistics currently validates country/postcode availability, not carrier rates, serviceability or booking. No shipment is created by this integration.

## Verification

```sh
php vendor/bin/pest
```

Integration tests fake the upstream service and exercise Basic authentication, source/local ID mapping, multi-page imports, duplicate areas, repeat imports, inactive records, failed snapshots, live destination validation, view permissions, read-only routes and public postcode pagination.
