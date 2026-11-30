# Wallet freshness and intraday CRM reporting — local release

Prepared30November2026. Local commit only; no push or production deployment by this task. Base: origin/main b6c0523f. The intended source includes all three exact security fixes independently captured from production that morning: payment callback transport, legacy-login policy/inactive guard, and protected SMS/activity-log reads. It also includes their regression tests. No migration, seeder, environment or payment configuration change is required.

## Included behavior

- Existing MCP `exotic_wallet_balance` now reports source, original statement/update times in EAT, stale/unavailable status and device-contact/search-integrity limits. Uganda's paired detailed balance keeps cents. Kenya with no verified receiving balance source is explicit unavailable, never zero or gross collections. This release does not enroll a Kenya SMS device or invent a balance API.
- CRM Reports adds a separate Intraday revenue panel: custom EAT timestamps, same-duration date comparisons, country/site/assigned-employee/provider-source/category filters, distinct new cash/service value and visitor unlocks, scoped breakdowns and CSV. Existing daily reports remain.
- Employee means current owner of the linked subscription deal, not historic payment confirmer; payment method uses recorded provider/source. Both limits are labelled.
- Matching frontend manifest references app-DxnqEFRH.js and app-D2O6j8wj.css. Previous assets stay in Git for cached clients.

## Validation

Exact intended source:60PHPtests/593assertions,7actual-component browser checks at1440/390/320,6-file Pint and production build PASS. Retained wallet compatibility separately2tests/11assertions PASS. Native currency/null FX, retained receipt ambiguity, EAT boundaries, all filters/comparisons, role/market scope, CSV and source conflicts covered. Existing large-bundle and forecast CSS-selector warnings remain.

## Later delivery — requires separately authorized push/deployment

1. Confirm the local release commit/ref and current origin have not diverged; review any newer changes before authorized fast-forward push. The shared main checkout and index deliberately remain on their prior state because they contain unrelated work.
2. Use the established production deployment workflow to inspect exact current HEAD and the three known dirty security overlays. Back up and reconcile those exact files against the incoming commit; do not blanket-reset the server or discard incident fixes. This preparation does not authorize any production Git operation.
3. Deploy the approved commit with its matching built assets using the normal cache/serving-PHP refresh workflow. No npm build, database migration or credential change on cPanel is required.
4. Check callback transport/log-route/legacy-login protection remains in place. Open authenticated Reports, run familiar EAT single-day and overnight windows, compare prior Mondays and reconcile with exact MCP/new-cash definitions. Test authorized market boundaries and CSV; obtain Victor/Julian acceptance.
5. Query the existing wallet tool in an authorized MCP session. If its schema is absent, use normal connector discovery/refresh and existing grant management; no automatic broadening of grants. Check Uganda observation age/device-contact warnings and Kenya's source-unavailable state. Restoring Uganda phone reporting and acquiring a verified Kenya balance source are separate operational follow-ups.

## Recovery

Prepare a scoped revert of the new reporting files/endpoint/panel/assets against the then-current release. Preserve the security fixes even if reporting is reverted. Do not reset to the vulnerable b6c0523f source wholesale. No financial-record or schema rollback is involved.

Task evidence: `docs/agent/tasks/mcp-wallet-balances-2026-11-30.md`, `docs/agent/tasks/intraday-reporting-2026-11-30.md`; private assembly/test logs: `output/rd-delivery-2026-11-30/`. EWMS remains the departmental progress register.
