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

Laravel schedules `logistics:sync-locations` twice daily at **6:00 AM and 6:00 PM India time (`Asia/Kolkata`)**, skipping overlapping runs. Manual updates remain available at any time. For development keep this process running alongside the two application servers:

```sh
php artisan schedule:work
```

In production configure the hosting scheduler to execute `php artisan schedule:run` every minute. This checks whether an automatic import is due or a manual request is pending; it does not call Logistics every minute when there is no work. Defining a Laravel schedule alone does not start a background worker. Reboots stop the development processes.

## Application behavior

- `/admin/countries` and `/admin/zipcodes` are read-only directory views. Refresh view reloads local records. **Update Countries** queues a complete upstream import of countries and zipcodes and displays saved progress, approximate time remaining, and a success/failure alert. It requires the `countries.sync` permission (Super Admin has access automatically). Other admins require both the relevant directory view permission and explicit sync permission. Old record-editing routes remain removed.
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

## Admin-requested imports

Deploy the new migration with `php artisan migrate --force` to create `location_sync_runs` and seed `countries.sync`. The existing scheduler handles manual updates through `logistics:sync-locations --pending` every minute, in the background. No separate Laravel queue worker is required. Keep the production `schedule:run` cron configured every minute; restart a long-running `schedule:work` process after deploying schedule changes. The twice-daily automatic import also runs in the background and uses the same worker lock and progress tracking.

`POST /api/v1/admin/countries/sync` returns 202 immediately with the queued/running update. Duplicate requests share the active run. Authenticated directory viewers poll `GET /api/v1/admin/countries/sync` or `/api/v1/admin/zipcodes/sync` to retrieve progress. The browser does not run the import or hold an HTTP connection open for it. Navigation/reloads do not interrupt the update. Closing the page stops browser polling but the scheduler continues the import.

Manual imports normally begin within a minute; a running automatic import can delay them. Estimates use local record counts and observed page-fetch speed, then adjust as upstream pagination becomes known. Progress stays below 100% until the complete directory is committed. If no progress arrives for three minutes, the UI reports a delay and hides the estimate rather than inventing a completion time. If the scheduler is disabled, requests remain queued and show a scheduler warning. Failed updates retain the previous directory and permit retry. A later worker detects an interrupted run after its worker lock is released or expires (one hour).

For manual server-side processing of an already queued request:

```sh
php artisan logistics:sync-locations --pending
```

## Repairing duplicated postcode imports

Migration `2026_12_05_000003_repair_zipcode_source_identity` repairs databases where an interrupted MySQL table creation omitted the unique Logistics zipcode ID index. It waits for the active import lock, archives the full pre-repair table in `zipcode_sync_duplicate_archive`, retains one row per source ID (latest active copy, otherwise latest inactive copy), and adds the database uniqueness constraint required by MySQL upsert. The archive remains available for recovery. Normal fresh installations already have the index and need no deduplication. Sync now refuses to run if the constraint is missing. Apply with `php artisan migrate --force`; it may wait several minutes for an in-flight import.
