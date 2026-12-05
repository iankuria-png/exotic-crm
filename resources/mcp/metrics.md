# CRM metric definitions

## 30-day payers

Distinct payment client IDs in the mutually exclusive `new_active` and
`existing_active` collected-revenue buckets for the requested window. This is a
windowed payer count, not the number subscribed at the end of the window.

## Active subscribers

For each platform snapshot date, distinct non-null deal client IDs with an
active deal, activated on or before that day and not expired before that day.
Snapshots are read as point-in-time evidence and can be stale or mixed-date.

## Total client profiles

The lifecycle-state totals in the local `clients` cache. WordPress is the
source of truth; this is neither a live WordPress count nor active subscribers.

## Subscription terms and markets

Terms use an explicit deal duration, recognized catalogue duration, or actual
activation-to-expiry interval. A missing expiry is open-ended. Every configured
market is a legitimate property; secondary SEO properties are not deduplicated.

## Exchange rates behind USD figures

`exchange_rates` (in each stream, and in `coverage` for exact collections, trends and market
breakdowns) lists each currency's source, average rate and rate dates. `basis`:
`official` is the central bank; `fallback` is a market rate used because no official
rate was available; `market` is the rate used before December 2026; `manual` was entered
in CRM settings; `missing` means those payments are not in the USD total. A
`carried_forward_days` above 0 means the last published rate was used for later payments.
These are reference values, not the cash that reached the company.

## Revenue streams

`exotic_revenue_summary` with `stream` reports one product, or `all` side by side:
subscriptions, contact_unlocks, content_sales, gifts and passes. For content sales
and gifts, `exotic_commission` is `gross_sales` minus the wallet credit given to the
seller. A zero commission therefore means sellers were credited the full price.
