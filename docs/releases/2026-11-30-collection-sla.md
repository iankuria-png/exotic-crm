# Full-period payment activation SLA — CRM release

Prepared 30 November 2026 on origin/main `7cd87322`. Source and matching production assets are ready for the authorized commit/push. Production deployment and staff acceptance remain separate; Ian deploys through the existing cPanel pull workflow.

## What staff can use

Open Payments → Incoming office payments and select the receiving market. The new Payment activation SLA panel has Today, This week, This month and Custom dates controls. EAT weeks start Monday; custom dates include the whole end date up to now. Apply custom dates explicitly. The report covers all captured office receipts in the selected period, across every page, independently of the receipt-table filters.

The panel reports the percentage/count activated within two minutes, median and slowest completion, waiting and overdue payments, oldest waiting age, and automatic/Customer service/unknown-actor groups. Refresh and Export SLA retain the selected period. Waiting payments never count as passes; the percentage explicitly covers measured completed activations. Open Coverage and definitions for historical imports and incomplete evidence. Online checkout payments without a captured office receipt are outside this report.

No migration, seeder, environment variable, credential, provider configuration or WordPress upload is required. The report performs no financial or entitlement writes. The 50,000-receipt guard returns an explicit error rather than a partial SLA; choose a narrower market or date range if needed.

## Validation and assets

- New backend tests:12pass/99assertions. Browser:9pass at1440/390/320px, with period/market switching, receipt-filter independence, CSV, custom validation, loading/empty/error/retry and failed-refresh handling.
- Related collection suites:36pass,1existing SQLite strict decimal-type assertion failure (37tests/512assertions exercised). The exact subscription-link failure was reproduced with unchanged origin/main collection routes; it is separate from SLA reporting.
- PHP syntax and three-file Pint pass. Production Vite build passes; existing forecast CSS optimizer/large-bundle warnings remain.
- Entry JS `assets/app-D-s8AKoV.js`; CSS `assets/app-Bjh9283b.css`; matching `public/build/manifest.json`. Previous hashed assets remain in Git for cached clients.
- Exact3weekend security source paths and all other tracked source outside this feature equal origin/main. Existing KopoKopo fixes, Matching quality and attribution stay in the release. Shared checkout main/index/build are preserved.

## cPanel deployment and acceptance

1. Use the existing CRM deployment workflow to inspect current production HEAD, dirty overlays and backup/rollback state. Reconcile any newer production changes before pulling; preserve incident protections.
2. Pull the approved main release and use the normal cache/serving-PHP refresh and worker checks. cPanel uses the included assets; no npm build or database migration is needed.
3. Confirm authenticated access to the SLA API and Payments interface. Select Today, This week, This month and a familiar custom EAT date range. Check one permitted market and confirm an out-of-scope market remains denied.
4. Reconcile a real captured receipt's paid/phone-arrival and confirmed activation times, verify waiting/overdue counts and coverage, switch receipt pages/filters without changing the SLA, and export CSV. Obtain Victor/team acceptance. Verify the new manifest/served assets and retained payment/auth protections before calling this live.

## Rollback

Use a scoped revert of the additive endpoint/panel and manifest, retaining all security/provider changes and cached hashed assets. No schema or financial data reversal is involved. Do not reset the server to an older vulnerable release.

Engineering evidence: `docs/agent/tasks/collection-sla-2026-11-30.md`, reviewed typed plan under `plans/collection-sla-2026-11-30/`, and private test/hash logs in `output/collection-sla-2026-11-30/`. EWMS remains the sole departmental tracker.
