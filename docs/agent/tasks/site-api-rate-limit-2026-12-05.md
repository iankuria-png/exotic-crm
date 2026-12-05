# Market sites refused by the CRM rate limit — 5 December 2026

Status: PUSHED to origin/main with Ian's approval. Not deployed: cPanel pull and cache rebuild pending.

## Cause (confirmed from the CRM access log)
- Market servers call the CRM server to server. Callers without a staff login shared 120 requests a minute per IP.
- 249,029 refusals (HTTP 429) in three days; 243,855 came from 69.72.149.25, which hosts 11 markets.
- exotic-tz.net alone sends about 295 a minute (peak 546). In six hours 65% of its calls were refused, and so were
  64% of Zambia's, 63% of Senegal's and Ivoire's and 67% of Rwanda's (exoticrwanda.com).
- Most used: `premium-content/catalog` and `premium-content/entitlements`, called by the browser on every profile view.
  `contact-unlock/config` was collateral. Private content was refused far more often than unlock prices.
- 198.38.92.95 (12 markets, including Kenya, Tanzania and Uganda) was at 116 of 120 at the 95th percentile.
- A second throttle (`throttle:120,1` / `60,1`) on signed route groups also counts by IP, shares one counter across
  routes and runs before site authentication. Raising only the `api` limit would not have fixed private content.

Evidence: mkt runs `20261204T230638Z…-a798` (demand by market) and the `http-status-requests` read at 23:05 UTC.
New read-only check in exotic-ops: `crm-api-demand-read-20261205` (uncommitted there).

## Change
- `app/Services/SignedSiteIdentity.php` (new): checks the signature to name the market. Only on routes that expect a signed site.
- `RouteServiceProvider` `api` limiter: per market 750/min for page-view calls, 120/min for everything else (including
  starting payments), 1,200/min per source server. Everyone else keeps 120 per IP; staff keep 300 per user.
- `routes/api.php`: removed the per-IP throttles from six signed groups. Payment recovery and Tours go from 60/min per
  server to 120/min per market.
- `config/crm.php` `site_api`: limits, adjustable by env (`CRM_SITE_API_*`).

## Deploy notes
- Rebuild config and route caches. Until then fallbacks apply (120 per market) and the old route throttles stay.
- The CRM pool had 5 PHP workers. Accepted calls will roughly double, about 200 more a minute in the evening.
  Refused calls already cost a Laravel boot. Watch response times; lower `CRM_SITE_API_PAGE_PER_MINUTE` if needed.

## Tests
New `SiteApiRateLimitTest` plus Tours, Send Love, private content, payment recovery, contact unlock and site auth: 126 pass
on the shipped tree. One Flexible Amounts test fails on `880` vs `'880.00'` (SQLite); it fails the same without this change.

## Follow-ups, not done
- Profile pages ask for catalog and entitlements on every view with no caching. A short WordPress cache for catalog
  would cut most of this traffic.
- Unsigned site calls (wallet balance GETs, KYC status) still share the per-IP limit; that traffic is small.
