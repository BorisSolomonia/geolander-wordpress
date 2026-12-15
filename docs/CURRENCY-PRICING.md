# Currency pricing implementation and release runbook

Date: 2026-12-15. Code baseline: `77a021d27c243c7226d3c75e5d98ed692eeb1729`.

## Status and scope

Implemented in the existing WordPress application. **Not deployed, not migrated on a real database, and not release-verified.** This session could run Node tests but had no PHP executable, Docker API permission, WSL access, or running local WordPress server. Automatic approval review rejected Docker escalation because permission escalation is disabled. No production database, customer record, payment setting, Cloudflare account configuration, or external booking was changed.

The repository identifies the business domain as `geo-lander.com`. `GLC_Settings::business_identity_shortcode()` expressly distinguishes it from `geolander.com`. This change targets the existing application; it does not change domains.

The EUR switch is deliberately gated: deployments retain their USD interpretation until the explicit migration below has created a pricing backup. Existing car price numbers are never multiplied, divided, rounded, or rewritten by the migration. This release therefore **does not claim that live prices are already EUR**.

## Discovery

The active application is WordPress/PHP 8.3 with MariaDB, a custom `geolander` block theme, and the custom `geolander-core` plugin. `docker-compose.yml` is the development environment. `compose.host.yml` serves production through Cloudflare Tunnel; its origin port is loopback-only. Separate legacy Next.js projects and old JSON source exports exist in the parent workspace; they are not the active WordPress booking path.

There is no WooCommerce price or payment integration in this implementation. WordPress car posts and metadata are the source of truth:

| Storage or component | Existing purpose | Currency treatment |
|---|---|---|
| `car.glc_pricing` | Seasonal MM-DD tables with seven duration tiers | Same numbers, EUR after migration |
| `car.glc_price_from` | Headline/fallback rate | Same number, EUR after migration |
| `car.glc_pricing_previous` | Previous table used by price history/restore | Preserved unchanged |
| `car.glc_delivery_fees`, `car.glc_out_of_hours_fee` | Per-car overrides | Remain USD |
| `glc_settings` delivery settings, `out_of_hours_fee` | Standard delivery and early/late handover fees | Remain USD; converted explicitly when added to a EUR quote |
| `glc_settings.price_min`, `price_max` | Fallback advertised rental range | Same numbers, canonical rental denomination |
| `rate_min_plausible`, `rate_max_plausible` | Rate editing limits | Same numbers, EUR after migration |
| `fee_max_plausible` | Fee editing limit | Same number, USD |
| `prepayment_percent` | Prepayment proportion | Unchanged; applied to the calculated total |
| `payment_currency` | Legacy bank currency setting | Unchanged; no longer determines rental denomination or public schema |
| `booking_request.glc_*` | Historical request amounts and handover details | Original requests without a currency remain USD; new requests save their own settlement currency |

`GLC_Pricing` prices each rental day using that day's season and the tier for the entire rental duration. `GLC_Rental` adds pickup, return and early/late charges and calculates the prepayment/balance. Duration tiers are the existing discounts; no independent coupon or promotional checkout engine was found in these paths. Partner bulk percentage/fixed adjustments still write canonical rates through `GLC_Price_Store`. The independent admin quote preview now accounts for the explicit USD fee conversions too.

Public pricing is rendered by `GLC_Blocks`, the hero and car patterns, price/long-term tables, fee shortcodes, arrival tools and trip planner. `GLC_SEO`, `GLC_Schema` and `GLC_AI` publish price information in descriptions, JSON-LD, Markdown, `llms.txt` and `pricing.md`. Quotes and checkout run through `GLC_Booking`; MCP/A2A clients reuse those calculations. WhatsApp is the implemented reservation handoff. The optional BOG gateway is a separate dormant payment path in the code, whose live configuration could not be inspected here.

Insurance liability amounts explicitly denominated in GEL are not converted. The existing policy has no security deposit or card hold; no deposit amount was invented or changed. Stored editorial page content was not accessible for a live database audit; inspect any typed historical dollar rental claims before release. Existing dynamic fee shortcodes use explicit USD sources.

## Implementation

`GLC_Currency::base()` reads the new non-autoloaded `glc_base_currency` option. The migration changes only that denomination marker to EUR after persisting a backup. Future car edits/imports use canonical EUR numbers; operators must supply EUR rental rates to those tools. Historical JSON exports and external Localrent source prices have not been silently converted or relabeled on disk.

The following new services keep responsibilities separate:

- `class-glc-countries.php`: geography using the vendored Unicode CLDR 48 Americas (UN M.49 019) hierarchy. Its descendants cover 57 country/territory codes, including Caribbean and overseas territories. Other/unknown codes select EUR. It uses trusted `CF-IPCountry` only when `GLC_TRUST_CF_GEO=1`; no browser language, timezone, arbitrary forwarded IP or country query parameter is treated as geolocation.
- `class-glc-exchange-rates.php`: ECB HTTPS daily XML reference feed, bounded/validated parsing, one fixed refresh lock and cached last valid observation. Daily scheduled refresh; a missing or old cache also refreshes on demand. A failed fetch backs off for an hour. A valid observation remains usable for at most seven calendar days, covering weekends/holidays. Invalid/future/expired observations never become rates.
- `class-glc-currency.php`: signed visitor context, explicit-source conversion, server quote presentation, settlement snapshot and quote fingerprint. A 24-hour HttpOnly, SameSite=Lax cookie preserves currency and the applicable rate snapshot between pages. Contexts expire sooner in practice if their rate ages beyond seven days. A changed price, date or handover selection invalidates the reviewed quote at checkout. A browser must reload/review an expired context; it is not silently switched during checkout.
- `assets/currency.js`: hydrates only marked monetary elements from immutable source values; it never scans arbitrary text or multiplies already rendered USD prices. It shares formatting with the booking widget. No new runtime package is required.

EUR-to-USD presentation is `round(EUR × observed rate, 2)`. Existing USD fee sources are first converted explicitly to EUR for settlement. Quotes sum their individually rounded lines; prepayment plus balance equals the same rounded total. Consequently an estimated USD total can differ by a cent from converting the complete EUR sum in one multiplication. USD fees displayed alongside a canonical server-rendered EUR rental remain clearly dollar-denominated until an applicable rate is available.

No applicable rate means EUR presentation. A EUR rental with no USD fees can still be quoted. A booking requiring positive USD delivery/handover fees returns `glc_exchange_unavailable` rather than inventing a rate or adding unlike currencies. Existing free and unknown fee states remain distinct.

### Payment safety

USD is a visitor estimate; the quote visibly identifies the **EUR total, prepayment and balance due before the booking button**. The WhatsApp message and saved confirmation contain both the estimate and the EUR obligation. Nothing automatically charges a USD amount.

New booking metadata includes `glc_currency`, `glc_display_currency`, `glc_display_quote`, and `glc_exchange_rate`. Existing amount fields hold settlement amounts; the original handover/duration/customer metadata is retained. Older booking confirmations without `glc_currency` use USD regardless of the current rental denomination.

The existing BOG implementation sends the **full total**, although site copy promises a **10% prepayment**. Its endpoints and EUR merchant support are not verified. The migration refuses an active BOG setting and the gateway refuses EUR settlement before calling the bank. The smallest safe release is WhatsApp booking with explicit EUR amounts, retaining the bank code until a separate verified amount/currency review is completed. Do not remove this guard simply by changing `payment_currency`.

### CDN, SEO and geolocation

HTML, descriptions, schema and machine price lists always use the canonical denomination; no geo cookie varies shared HTML. Visitor selection happens through `GET /wp-json/geolander/v1/currency`, with private/no-store responses. Quotes and checkout receive the same cache policy, including REST errors. API requests use `cache: no-store`. Known crawler user agents retain canonical EUR body prices. No currency-specific URLs or geo redirects are introduced.

The existing origin is reachable through Cloudflare Tunnel with a loopback administrative port. `compose.host.yml` opts this protected origin into trusting Cloudflare country headers. Other hosting must restrict origin access before enabling that setting. Enable Cloudflare IP Geolocation or its visitor location header transform, and **bypass all `/wp-json` paths in every CDN/page-cache layer**. Respect origin cache headers; do not apply a forced edge TTL to the context/quote routes. Test cookie/geo isolation against the real edge, not just localhost. The context contains no visitor IP.

Production disables request-driven WP-Cron. Its existing trusted scheduled `wp cron event run --due-now` runner must remain operational for daily rate refresh. Verify that `glc_refresh_exchange_rate` is scheduled and succeeds. On-demand refresh is a fallback, not proof that a cron runner exists.

## Files and configuration changed

All paths below are relative to the WordPress project. No third-party WordPress plugin or database schema was added.

| Area | Files |
|---|---|
| New services | `wp-content/plugins/geolander-core/includes/class-glc-{exchange-rates,countries,currency,currency-migration}.php` |
| Country dependency | `wp-content/plugins/geolander-core/data/territory-containment.json`, `LICENSE-UNICODE.txt`; `scripts/update-currency-territories.mjs` |
| Migration | `_migration/currency-eur.php` |
| Bootstrap/cache bust | Plugin `geolander-core.php` version 1.25.0; theme `style.css` version 1.22.0 |
| Pricing/format | `class-glc-{pricing,rental,format,price-store,quote-check,cpt}.php` |
| Booking and messages | `class-glc-{booking,gateways,booking-email}.php`; `assets/{booking,currency}.js` |
| Admin and imports | `class-glc-{admin-strings,settings,partner-car,partner-batch,partner-excel}.php`; English/Georgian admin `bulk.php`, `car.php`, `settings.php` |
| Visible pages and SEO | `class-glc-{blocks,schema,seo,ai,trip-tools,trip-planner}.php`; theme `patterns/{hero,car-page}.php`; all seven `inc/strings-*.php` catalogues |
| Host/config | `compose.host.yml` trusted geo setting; `.gitignore` vendor-data exception and private migration-backup exclusion |
| Verification | `tests/currency.php`, `tests/currency-wp.php`, `tests/currency.test.mjs`, both test runners, booking-state tests, existing price-table/evidence-tools/trip-planner tests; `_migration/validate-schema.mjs` now recognizes EUR zero prices and visible EUR offers |

New options: `glc_base_currency`, immutable `glc_currency_backup_v1`, cached `glc_eur_usd_rate`, and short-lived fixed migration/FX lock options. `glc_fx_checked` is a transient. No car pricing meta values or existing `glc_settings` values are rewritten by the denomination migration. The backup contains exact pricing meta rows and effective pricing/fee settings, not bank credentials or customer details.

Excel exports now identify rental and fee currencies in the Meta sheet. Old files or a file naming another denomination must be replaced with a fresh export. Queued partner bulk/Excel plans from another base denomination are refused. Reopen any admin editor sessions after migration.

## Protection and activation

Git retains the code baseline. The untouched JSON pricing source files were additionally copied to ignored `tests/.local/currency/source-backup/` during development; **these are fixture backups, not a live database backup**.

Perform the following first on a staging copy. Keep customer traffic and price editing paused during the denomination change, including any external import jobs. Verify the actual active gateway and current price fields. For the local Compose project:

```powershell
New-Item -ItemType Directory -Force _migration/backups
docker compose run --rm cli db export /migration/backups/currency-before.sql
docker compose run --rm cli eval-file /migration/currency-eur.php dry-run
docker compose run --rm cli eval-file /migration/currency-eur.php apply
```

Use the established production WP-CLI/DB backup environment for equivalent commands; `compose.host.yml` does not define the development `cli` service. The migration defaults to dry-run. `apply` creates `glc_currency_backup_v1`, verifies the pricing SHA-256, and then saves the EUR marker. Its output must report `numerical_price_writes: 0` and equal `pricing_sha256`/`after_sha256`. Stop if any precondition is refused. Keep an external backup as well as the option backup; do not publish SQL or pricing backups.

After activation, refresh the rate with `wp eval 'GLC_Exchange_Rates::refresh();'` and inspect `wp option get glc_eur_usd_rate --format=json`. Verify its observed date and provider. The test rate 1.18 exists only in tests; no production rate is hardcoded.

Rebuild/restart the application image (production OPcache disables timestamp checks), deploy the versioned assets, and purge CDN and page caches as one release. Purge HTML as well as assets; stale USD HTML is invalid after the denomination change. Reopen editors, discard old spreadsheets, and verify current canonical rates before resuming traffic. Use the actual current exchange rate for the USD expectation, not the illustrative fixture.

## Verification evidence and remaining checks

Executed in this session:

| Check | Observed result |
|---|---|
| `node --test tests/currency.test.mjs tests/booking-state.test.mjs tests/analytics-privacy.test.mjs` | 25 passed, 0 failed |
| JS syntax | Booking JS, currency JS, schema guard and update script checked with `node --check` |
| CLDR data | Required GE/DE/US/CA/BR/MX and unknown membership expectations; overseas/Caribbean coverage; 57 Americas codes |
| Display calculation | Fixture EUR 20 → USD 23.60 at fixture 1.18; unchanged EUR; cents, discounts, explicit USD fees and GEL exclusion |
| Client failure/consistency | Canonical fallback on API failure; no repeated conversion; uncached context fetch; signed context/quote forwarded at checkout; EUR amount-due disclosure; stale amount cleared on date edit |
| Existing booking/analytics regressions | Previous tests remain passing |
| PowerShell contracts | Booking details/email and booking policy/SEO contracts passed |
| Source fixture preservation | `cars.json` and `localrent-prices.json` hashes match their pre-change copies |
| Patch whitespace | `git diff --check` passed with tracked LF normalization |

**Not executed:** PHP lint, `tests/currency.php`, other PHP suites, a real migration/database comparison, administration/Excel integration, Cloudflare geo/cache probes, live ECB transport, real WordPress HTTP/schema tests, rendered browser flow, actual booking completion, or any bank payment. These remain release gates, not inferred passes. The Node geography test validates the vendored data; it does not prove the deployed origin receives a genuine country header.

Run with an accessible PHP/Docker environment:

```powershell
docker compose build wordpress
docker run --rm --mount "type=bind,source=$PWD,target=/src,readonly" --entrypoint sh geolander-wordpress:local /src/tests/run-standalone.sh
node --test tests/currency.test.mjs tests/booking-state.test.mjs tests/analytics-privacy.test.mjs
powershell -NoProfile -ExecutionPolicy Bypass -File tests/tools/run-integration.ps1
powershell -NoProfile -ExecutionPolicy Bypass -File tests/checkout-concurrency.test.ps1
node _migration/validate-schema.mjs http://localhost:8080
docker compose run --rm cli eval-file /migration/audit-fleet.php
```

Also run `php -l` on every changed/new PHP file using the application runtime. The isolated server suite covers migration hashes/rollback, real country-selection code, bounded provider fallback/cache, quote and duration calculations, mixed fees, persisted currencies, confirmation text, no bank call for EUR, stale-checkout refusal, and response cache headers using isolated stubs. The new `currency-wp.php` suite is included in the existing database-restoring integration runner. It checks actual SQL price/settings preservation, migration/rollback, real REST dispatch, a booking record and confirmation, geography/caching, cross-season and duration totals, canonical administration and Excel metadata. Both PHP suites still require execution.

On staging and then the actual edge, verify Georgia/Germany → EUR; USA/Canada/Brazil/Mexico and Caribbean territories → USD; unknown → EUR. Use fresh cookie jars for initial detection, then the same jar across navigation and booking. Confirm the observed API rate, every displayed line, total/prepayment/balance, saved booking metadata, WhatsApp message and confirmation. Verify a real admin rate edit and a fresh Excel round trip. Test a cross-season rental and all duration tiers, cache isolation, provider outage with a valid/expired cache, and no-fee versus positive-USD-fee quotes. No outbound test message or real charge is needed to inspect the generated handoff.

## Rollback

Keep this release's currency-aware confirmation code if any EUR booking has been created. Restoring old code alone would lose the ability to render mixed historical booking currencies safely.

Pause pricing edits/traffic, take a current backup, then run:

```powershell
docker compose run --rm cli eval-file /migration/currency-eur.php rollback
```

On production use the equivalent established WP-CLI runtime. The command restores the USD denomination marker **without converting or changing any price number**. It refuses if fleet, pricing, fees, revisions or relevant settings differ from the backup: new EUR edits require a deliberate owner review before re-denomination. Never force that refusal by deleting the backup. Inspect/export `glc_currency_backup_v1` and reconcile deliberate edits first. The command retains booking currency snapshots, so EUR bookings remain EUR even after a rental-denomination rollback. Rebuild/restart as needed, purge all caches, and reopen editors. Existing signed contexts invalidate automatically because their base no longer matches. The CLDR map and cached rates may stay; neither overwrites prices.

If the apply command is interrupted, inspect `glc_base_currency`, the immutable backup, pricing hash and `glc_currency_migration_lock` before retrying. Remove a lock only after confirming no migration process is still running. Do not restore a pre-migration whole database over new customer bookings.

## Provider and geography references

- [ECB euro reference rates and downloads](https://www.ecb.europa.eu/stats/policy_and_exchange_rates/euro_reference_exchange_rates/html/index.en.html): reference rates are quoted against EUR; this implementation uses them for visitor estimates and explicit fee conversion, without changing bank processing.
- [Cloudflare IP geolocation](https://developers.cloudflare.com/network/ip-geolocation/): `CF-IPCountry` and the required dashboard/transform configuration. IP geolocation is approximate, so unknown location has an explicit fallback.
- [Unicode CLDR 48 territory containment source](https://github.com/unicode-org/cldr-json/blob/48.0.0/cldr-json/cldr-core/supplemental/territoryContainment.json): geographic descendants of region 019, including territories. License ships beside the data.

Review CLDR updates with dependency maintenance (at least quarterly and before a geography policy change). Refresh with `node scripts/update-currency-territories.mjs <released-version>`, review the generated diff, and rerun server and client currency tests. The initial source was inspected through the available web tool; outbound shell downloads were blocked, so the refresh script itself has not completed a network fetch in this session.
