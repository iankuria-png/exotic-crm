# MCP receiving-wallet balance reporting — 30 November 2026

Ian requested Uganda and Kenya KopoKopo incoming-SMS balance details, source/freshness and email responses. This task implements the read-only reporting change; the parent coordinates the actual commit and drafts. **No deployment, provider calls, account/device enrollment, data mutations, token/grant changes, payment parser or activation changes by this workstream.** EWMS remains the sole departmental tracker; this is implementation evidence.

## Production facts, independently read by parent

Ops bounded read evidence: `var/wallet-mcp-2026-11-30/live-read.json` in Exotic Ops. Production Git base b6c0523f plus three live weekend security overlays; parent owns preserving these during release preparation.

- Uganda's latest stated balance is **UGX 1,081,920.46**, original SMS 26 November 2026 at **11:43:35 EAT**. Paired wallet view rounds to UGX1,081,920; detailed MoMoPay view retains the46cents. No later Uganda incoming collection events were found.
- Uganda receiving device's last recorded contact is26November12:51EAT; it is stale. Subsequent CRM paid transactions do not establish subsequent credits to that receiving till and cannot be used to increment its balance.
- Kenya has provider direct-collection webhook evidence but **zero incoming collection SMS events and no enrolled receiving device**. Outgoing SMS payment alerts are not incoming receiving-balance evidence. No reviewed KopoKopo incoming-SMS layout/account/device binding is available. Consequently no KopoKopo parser or balance-capture path was invented; Kenya explicitly returns unavailable until that source is supplied/enrolled and tested.
- Existing `exotic_wallet_balance` is implemented/configured enabled. It is absent from the connected plugin's current exposed tool schema; ordinary connector discovery/grant review may be required after deployment. No grants were widened.

## Implemented locally

1. `CollectionWalletBalanceService::coverage()` returns all authorized receiving-account outcomes, including missing balances. Existing `latest()` retains known-balance-only compatibility for CRM consumers.
2. Account-specific parser, linked receipt account/reference/currency/principal, transport/receipt-conflict checks and valid clocks precede balance acceptance. Provider time, or validated paired receipt provider time, wins over delivery/import time; original receive time is named as fallback. Delayed old messages cannot become a newer balance just because they were imported later.
3. Uganda's detailed MoMoPay view wins over its rounded wallet copy for the same statement. Contradictory detailed/same-view values are excluded and reported as integrity warnings; the only allowed cross-view difference is a whole-unit Uganda wallet figure within one UGX of the detailed view.
4. Bounded501-row read/500-event scan. The response exposes `search_truncated`; `coverage_complete` means the latest observation is proven within the scan. When the chosen provider time exceeds the oldest scanned original receive time+2minutes, no valid older unseen provider clock can supersede it. Otherwise truncation warns and the result is stale/unavailable, rather than silently claiming completeness.
5. MCP preserves numeric/display/time fields and adds status (`fresh`, `stale`, `unavailable`), original observation/source/clock basis, successful ingestion time in EAT, policy thresholds and warnings. Balance becomes stale after24hours, or earlier when source/integrity/search uncertainty warrants. Missing balance is null, never zero.
6. Device last contact is separately reported with15minute threshold. It is explicitly **not SMS listener/permission/SIM health**; historical imports also refresh `last_seen_at`. No misleading heartbeat/healthy-capture claim.
7. Raw messages, payer identity/phone, references, device credentials and account IDs are absent from MCP output. Existing complete-account market scope and role/tool-grant restrictions remain.

The reported amount is an SMS-stated snapshot, never a provider-certified current available balance. Withdrawals/transfers/fees after the message remain unknown until new evidence. Gross collections, pending settlement, PawaPay payments and advertiser wallet redemptions do not become receiving-wallet balances.

## Plan/review and verification

Typed backend plan: `plans/mcp-wallet-balances-2026-11-30/plan.mdx` / `plan.html`,6blocks validated. First plan audit NOT READY; explicit freshness, bounded completeness, source integrity and Kenya gate added. Fresh second audit READY for Uganda hardening/additive coverage, Kenya conditional. Code review then identified and corrected misleading contact-as-heartbeat wording and contradictory balance selection; regression coverage added.

Shared-main focused suite initially11tests49assertions PASS plus retained wallet endpoint2tests11assertions PASS. Original broader shared-main baseline has two pre-existing failures: collection-list HTTP500 from incomplete local release dependencies, and recent-subscription fixture uppercase `VIP` violating SQLite plan_type constraint. These were observed before the reporting edit and not repaired in this scope.

Exact origin/main b6c0523f export verification is retained in `output/mcp-wallet-balances-2026-11-30/origin-export/`. It overrides Composer App/Tests/Factories mappings and APP_BASE_PATH to the export while reusing vendor dependencies; no shared main/index reset. Final exact-export12new tests plus4retained compatibility tests are running at this checkpoint; update results before claiming final readiness. Earlier exact export11tests49assertions passed before bounded completeness refinement.

## Release ownership and next

Task-owned app/test delta is `output/mcp-wallet-balances-2026-11-30/task-owned.patch`; preimages/baseline hash manifest and final owned hashes retained alongside it. ToolRegistry was already dirty; parent must apply only the wallet description hunk, not stage its unrelated MCP additions. Main HEAD19c67e2e and existing dirty work preserved. No frontend build or migration required for this backend workstream.

Parent integrates on current origin base with the exact three incident security overlays preserved, runs release checks and commits within Ian's scope. Production acceptance still requires manual deployment and authenticated tool read/discovery. For Kenya, obtain the actual incoming balance SMS source/format and approved account/device binding first; do not mark incoming-SMS integration complete from this explicit unavailable response. Rwanda is not implemented by this request.


## Parent release verification — 30 November2026

Final intended release assembled from origin/main b6c0523f plus the exact three live security overlays and only the two task-owned reporting deltas. **60PHPtests/593assertions**, **7browser checks**, scoped Pint and production build PASS; retained wallet compatibility **2tests/11assertions PASS** separately (combined62tests/604assertions). Build app-DxnqEFRH.js / app-D2O6j8wj.css. Browser checks used the actual component and new built styles at1440/390/320; production feature acceptance remains pending. No source/runtime/config/customer/provider change was made in production.

Final deltas/manifests/logs are in `output/rd-delivery-2026-11-30/`; earlier running/patch-hash checkpoints above are historical. The parent commit preserves exact incident protections for legacy payment transport, inactive/password-policy login and protected log reads. No push/deployment/token grants, receipt mutation or account/device enrollment. Kenya actual balance still unavailable pending a verified source.
