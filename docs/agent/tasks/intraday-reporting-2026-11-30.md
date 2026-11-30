# Intraday reporting in CRM — 30 November 2026

Ian explicitly requested implementation in a separate workstream, then a commit. Local implementation complete; parent owns integrated build, scoped commit and release preparation. No push/deployment or production operation by this executor. EWMS remains the only departmental tracker; this file retains engineering scope and verification evidence.

## User outcome

Reports & Analytics now has an additive **Intraday revenue** panel. Choose EAT start/end date-times, country, website, assigned subscription employee, payment provider/source and service category. Compare up to four other start dates with the same EAT start time and duration; Previous three weeks supports the four-Mondays workflow. Run applies filters explicitly. Existing daily analytics and their controls remain intact.

The table separately shows new cash, earned-service value, external-cash transaction count and all included successful service-payment count. Subscription/renewal cash and visitor-unlock cash remain visibly separate. Select any comparison for country/website/employee/category breakdowns, or export all windows and breakdowns with filters/definitions/coverage as CSV.

## Contract and actual ownership

- Reuses `RevenueReportingService::report()` and its transient eligible rows/cached per-payment FX cents. Same requested window/scope equals exact MCP cash and service totals. Receipt ambiguity is resolved across retained history before detail filters. No copied SQL/eligibility rules, provider calls, migrations or payment writes.
- Inclusive start/exclusive end; explicit `+03:00` timestamps. Comparison windows preserve duration, including overnight/multiday; future endpoints and intervals over366days rejected. Existing canonical50000payment limit applies to each of at most five windows.
- New controller stays inside existing authenticated reports role group (`admin,sub_admin,sales,field_sales`), with market intersection and no-store response. Marketing denied; explicit inaccessible website403, canonical unknown/out-of-scope country422. Loading `McpServer` explicitly makes its existing co-declared `McpProtocolException` available and translates expected failures to CRM422 validation responses.
- Employee attribution matches existing Reports: `payments.deal_id → deals.assigned_to → users`; subscription/renewal only. This is **current deal ownership**, not historic collector/activation staff. Unassigned stays visible. Method uses provider_key with source fallback, accurately labelled provider/source rather than unretained operator detail.
- New cash excludes wallet redemption/unknown funding/top-ups. Earned-service value follows exact-MCP successful-service definition, not accrual-accounting recognition. Missing USD stays unavailable and native currencies remain separate. Applicable coverage is recomputed after filters; ambiguous receipt coverage explicitly labelled before detail filters.
- CSV cells escape quotes and formula-leading text. No raw payment IDs, references, customer identities or payloads returned.

## Files and plan audit

New service/controller/component: `app/Services/IntradayRevenueReportService.php`, `app/Http/Controllers/CRM/IntradayRevenueReportController.php`, `resources/js/components/reports/IntradayRevenueReport.jsx`.

Shared-file delta: **one route line** next to `/reports/summary` in `routes/api.php`; **one import + one render line** in `resources/js/pages/Reports.jsx`. Original dirty route changes retained. No api.js, MCP, security, wallet parser, settings, shared state or build-manifest edits by this executor.

Plan: `plans/intraday-reporting-2026-11-30/plan.mdx` and rendered `plan.html`,6typed blocks validated. First audit `/root/intraday_crm/plan_audit` NOT READY: exception boundary, future-window policy and filtered coverage required. Fixed. Fresh independent `/root/intraday_plan_review` **READY**, no remaining BLOCKER/SHOULD-FIX; clarified unavailable-country422 versus explicit access403.

## Verification

- `/usr/local/opt/php@8.2/bin/php artisan test tests/Feature/IntradayRevenueReportTest.php tests/Feature/Mcp/McpHourlyRevenueReportingTest.php --log-junit output/intraday-reporting-2026-11-30/backend-junit.xml`: **35tests/498assertions PASS** (11new intraday +24existing exact-MCP). Disposable isolated SQLite only. Covers endpoint authentication/roles/markets/no-store, exact cash/service parity, native/missing-FX filtering, all detail filters, visitor separation, midnight boundaries, same-duration overnight comparisons, retained-history duplicates, invalid/future/oversized dates and comparison limits. No Local/business DB reset/migration.
- `npm run test:browser -- tests/browser/intraday-revenue.spec.js --workers=1`: **7PASS**, actual component bundled with esbuild into an intercepted local HTML document. No development server or external requests. Tests1440/390/320containment, full filter query, three prior Mondays, comparison breakdown selection, CSV, missingFX/native amount, loading/empty/error/invalid-range/cap. Screenshots in output reviewed at390. Existing generated CRM CSS reused; external font import omitted from isolated fixture. Parent's scoped frontend build verifies production classes/assets.
- Scoped PHP syntax/Pint pass. Parent integrates source/assets against current remote/live source, preserving the weekend's three security overlays. No whole-checkout build performed by this executor.
- First browser attempts exposed harness-only blocked-font/style-import and whitespace/currency expectation issues, corrected before final pass; no false production claims. One initial PHP expectation corrected to retain the intentionally unassigned employee group.

Evidence/preimages/owned patch/hashes: `output/intraday-reporting-2026-11-30/`. New test files: `tests/Feature/IntradayRevenueReportTest.php`, `tests/browser/intraday-revenue.spec.js`, `tests/browser/fixtures/intraday-revenue.jsx`.

## Remaining acceptance and delivery

Parent independently reviews, produces matching build from the isolated intended source and commits only owned delta plus preserved live security changes as separately reviewed. No pushing/deployment inferred. Following an authorized deployment, Victor/Julian should verify real EAT windows and familiar employee/site/method breakdowns against MCP, with native FX/receipt caveats visible. Production-volume latency and authenticated live UI acceptance remain unmeasured.

Rollback removes additive service/controller/panel/route and two Reports lines; no schema/business-data rollback. Preserve all existing security/payment overlays. No emails, EWMS writes, commit, push or production tests by this executor.


## Parent release verification — 30 November2026

Final intended release assembled from origin/main b6c0523f plus the exact three live security overlays and only the two task-owned reporting deltas. **60PHPtests/593assertions**, **7browser checks**, scoped Pint and production build PASS; retained wallet compatibility **2tests/11assertions PASS** separately (combined62tests/604assertions). Build app-DxnqEFRH.js / app-D2O6j8wj.css. Browser checks used the actual component and new built styles at1440/390/320; production feature acceptance remains pending. No source/runtime/config/customer/provider change was made in production.

Final deltas/manifests/logs are in `output/rd-delivery-2026-11-30/`; earlier running/patch-hash checkpoints above are historical. The parent commit preserves exact incident protections for legacy payment transport, inactive/password-policy login and protected log reads. No push/deployment/token grants, receipt mutation or account/device enrollment. Kenya actual balance still unavailable pending a verified source.
