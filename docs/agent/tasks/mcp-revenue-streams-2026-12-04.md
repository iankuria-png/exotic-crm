# MCP revenue by stream, including content sales (4 December 2026)

Request: the CRM MCP could not show content-sales revenue on its own. Report each revenue stream separately by country and website, in local currency and USD, with successful/pending/failed counts and daily/weekly/monthly/custom ranges. For content sales, separate gross, seller earnings and Exotic's commission.

## What was wrong
Content sales were recorded, but `exotic_revenue_summary` with dates returned about 281,000 characters, had no pending/failed counts and no seller split.

## Change
`exotic_revenue_summary` takes an optional `stream` (all, subscriptions, contact_unlocks, content_sales, gifts, passes) and `bucket` (day, week, month). Calls without `stream` are unchanged. `RevenueStreamReport` reuses the live eligibility and FX rules through `RevenueReportingService`. No migration, config or frontend change.

Extending the existing tool was deliberate: all 7 live MCP connections have per-tool grants that already include it, so no grant needs editing. Hosts must refresh their tool list to see the new inputs.

## Facts behind the definitions (production, read-only)
- Sellers have been credited 100% of every settled content sale and gift, so direct commission is 0. Credit is Exotic wallet credit; no cash-out feature was found in the CRM.
- A refunded content sale leaves its payment `completed`. This report excludes it; the older revenue tools would still count it. No refunds exist yet.
- "RW" and "Rwanda" are reported as one country with two websites.

## Verification
- 7 new wire tests (53 assertions) pass; related MCP and CEO suites pass. Two failures (`McpEndpointTest` tools-call result, `McpOperationsFeedTest` recent subscriptions) reproduce on untouched 836e289b.
- Candidate code run in memory on production in a READ ONLY transaction (Ops run 20261204T095935Z-...-a199): November equals the live tool for content sales (USD 705.73, 97), contact unlocks (1,848.19, 466) and subscriptions (67,830.97). All streams for November: 3 s, 34 KB.

## State and next action
Single commit on top of 836e289b. Ian approved push and deploy on 4 December. Release: push to origin/main, `crm-preflight`, `crm-pull --expect=<sha>`, then verify a live MCP call. Compare live HEAD before assuming it is deployed.

The separate, unshipped `exotic_revenue_collections` work from 23 November is untouched. It overlaps with this and adds prior-period and peak-hour analysis.
