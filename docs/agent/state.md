- Official FX rates (5 Dec): [task](tasks/official-rates-and-cash-2026-12-05.md) — parts A+B shipped: reporting SQL no longer counts CFA/birr as USD; central bank rates first with source/date/fallback labels on CEO dashboard and MCP. Part C (cash) waits for a Finance owner.
- Market sites refused by CRM rate limit (5 Dec): [task](tasks/site-api-rate-limit-2026-12-05.md) — PUSHED, cPanel pull pending. Market servers shared 120 calls/min per IP; now limited per market.

- MCP revenue by stream (4 Dec): [task](tasks/mcp-revenue-streams-2026-12-04.md) — content sales, unlocks and subscriptions reported separately through exotic_revenue_summary; tested and reconciled with production read-only. Ian approved push and deploy on 4 Dec; the task has the release steps.

- MCP balance wording (3 Dec): [task](tasks/mcp-balance-review-wording-2026-12-03.md) — read-only correction: processing review no longer emits receiving_capture_suspended or makes an otherwise fresh verified SMS balance stale. Real age/conflict/source warnings and all account/payment gates retained.16tests/87assertions + lint/Pint4 PASS; backend only, no build/migration/config change. Exact-base scoped release; live payload verification required.

- Receiving recovery UX (3 Dec08:47EAT): [task](tasks/receiving-recovery-ux-2026-12-02.md) — LIVE/VERIFIED5c816a1c: source+migration already deployed but flag OFF/no reviews caused Hide-only UI. Completed guarded flag/cache+exact UG/TZ metadata setup8d67/privatebackup, all other config/account suspension/policy preserved; worker restart signaled. Native health+preview controllers200 for Ian10, manager recover actions visible: UG full resume eligible, TZ24h staff continuation eligible (phone format fault still active). No account lift/customer activation/auto enable. Read8ad2/routes3/main+billing200; config restore previewa706. Actual staff confirmation/handset fix remain.

- Rwanda SMS capture (2 Dec): [task](tasks/rwanda-sms-capture-2026-12-02.md) — LOCAL/PHONE BOUND: RwMtnMomoParser (M-Money wallet, FT Id, masked payer → name+suffix identity) + exotic-rw-v1 APK installed/bound sub6; 4,639/4,639 real credits parse, 0 drift; platform 27 primary, 9 subsidiary via collection.subsidiary_platforms 27=>9. Ian: bind …27 (merchant 052520) and ship; pushed, cPanel pull + enroll pending.

- Uganda SMS capture (25 Nov): [task](tasks/uganda-sms-capture-2026-11-25.md) — LOCAL/VERIFIED, NOT SHIPPED: `UgMtnMomoPayParser` (Till 632555, paired SMS merged by ID, personal-wallet rejected) + registry/receipt/enroll/config; clean HEAD 55 tests/500 assertions + Pint PASS; real-inbox replay 13,912/13,912 credits, 0 drift. UG phone filter 41/41; APK 1.78.1-exotic.3-ug (427374c2…) installed on phone, on-device 41/41. Phone BOUND (sub1/SIM2/Safaricom, cursor 16834, 0 hooks, charging). Next: Ian ship authorization → deploy → enroll (automation OFF) → hooks. No commit/push/prod change.

- Lead scraper intelligence (23 Nov): [task](tasks/lead-scraper-intelligence-2026-11-23.md) — A built LOCAL/uncommitted: probe (tech/blockers/robots/sitemap/template), multi-page queued runs, profile follow-up, browser capture, new /leads/scraper page. 14 tests/130 assertions PASS; live probes + browser checks done on isolated SQLite. Needs Ian review → build/commit/push/migrate.
- Lead scraper render worker (23 Nov): [handover](tasks/lead-scraper-render-worker-2026-11-23.md) — B built by Codex, LOCAL/uncommitted: `scraper-worker/` (Node/Playwright, signed, SSRF-pinned, blocks reported not bypassed) + RenderWorkerDriver. Claude verified 50/50 worker tests incl. 8 real-Chromium + E2E CRM→worker (KenyaRaha ready 78; MassageRepublic CF reported). Docker/hosting pending Ian.

- TZ payer names (18 Nov): [task](tasks/tz-payer-name-2026-11-18.md) — PUSHED parser fix: bank/wallet detail SMS without a phone now yield the holder name; TIPS switch headers excluded. Prod read: 43/67 missing recovered, 0 conflicts/regressions; 31 isolated tests/304 assertions PASS. No backfill/migration/build; Ian cPanel pull + live receipt check pending.

- Incoming payments load time (18 Nov): [task](tasks/collection-queue-performance-2026-11-18.md) — COMMITTED fix in CollectionReceiptStatusService::filter (correlated per-receipt payments scans → batched IN lookups). Prod SELECT-only: needs action 24.9s→0.10s, already recorded 99.1s(504)→0.54s, identical id sets. 43 tests/506 assertions PASS. Not pushed/deployed.

- Ghana MoMo SMS capture (18 Nov): [task](tasks/ghana-sms-capture-2026-11-18.md) — 6fe56479 + TZ-parity release PUSHED, NOT DEPLOYED. Ghana APK installed/bound on SM_A165F (Unrestricted, no webhooks yet). Next: Ian pulls → `mkt apply crm-ghana-collection-enroll` (auto mode, automation off, receipt learning, 90-day history) → webhooks/live check. Ghana WP lacks receipt contract (rest_no_route): plugin+theme rollout needs Ian's go before site 3 joins writer config.

- Location inventory UX (16 Nov): [task](tasks/location-inventory-ux-2026-11-16.md) — PUSHED c5819d5e source/matching build: search, count ranges/presets, Available=Active+Unlockable, sortable metadata, pagination/CSV and filtered map. SQLite14/65 +53 Chromium checks PASS. No new migration/WP upload; pinned production deployment/live acceptance pending. Unrelated work preserved.

- Staff profile lock (15 Nov): [task](tasks/profile-lock-2026-11-15.md) — PUSHED e940ae8f (live Kenya flexible/pay-link overlay landed byte-for-byte) + 5bce002c (lock, combined build app-B8JbCHgH.js); origin/main verified. Server deploy needs verify-then-reset (plain pull refuses over the uncommitted overlay), then migrate + cache refresh; NOT DEPLOYED/LIVE-VERIFIED. Unfinished local wallet-payment edits (10 files) remain uncommitted.

- MCP long-range correction (15 Nov): [task](tasks/mcp-revenue-performance-2026-11-15.md) — PUSHED04cb36d8 to origin/main: numeric retained-receipt cohorts + one-report dashboard. SQLite33/494 + MariaDB11.4.13 34/506 +24app checks PASS;42k retained fixture dashboard1.97s. No migration/frontend/config change. Ian cPanel pull/serving-PHP refresh + exact August–November connector retest pending; NOT LIVE-VERIFIED. Unrelated overlays preserved.

- Visitor Demand UX (15 Nov handoff): [task](tasks/visitor-demand-ux-2026-11-14.md) — PUSHED source/assets4cef4051; remote main verified. Ranked markets/profile cities, search/pagination, mixed coverage and phone view switch; 50 release-source browser checks + 9 backend tests/46 assertions PASS. Scoped build excludes unrelated overlays. Ian cPanel pull/live verification pending; no migrations/flags/payment changes.

- Historical MCP revenue (14 Nov): [task](tasks/mcp-historical-revenue-2026-11-14.md) — PUSHED correction3b46191b on origin/main, earlier33a77116 included.29tests317assertions +24app checks; live read045a confirmed old interface/history retained. Ian deploys/view migration; wait for his notification before live tests. Unrelated billing/build overlays preserved.

- Reporting release (14 Nov): [handoff](tasks/reporting-release-2026-11-14.md) — PUSHED source/build `33a77116`: hourly revenue and country-demand/requested-profile-city reports. SQLite and MariaDB 10.6.28: 23 tests / 150 assertions each; embedded app 13 assertions; scoped build PASS. NOT DEPLOYED; cPanel pull/view migration, production-volume/historical reconciliation and Ghana/TZ sender acceptance remain open. Unrelated local/deployed overlays preserved.

- Link existing temporary-code subscriptions (12 Nov): [task](tasks/link-existing-subscription-2026-11-12.md) — clean CS link/review/confirm flow, canonical existing manual payment and original activator preserved, duplicate archived and reconciliation matches once. Verified 59/988 backend + final 12/305 link suite and 46 browser checks/build. PUSHED 90c52338 source/assets, remote verified; Ian deploys and CS confirms. Original receipt326 undo now independently live-verified; no Codex live mutation.

- Payment correction recovery (12 Nov): [task](tasks/payment-correction-recovery-2026-11-12.md) — Fleet Ops traced receipt326 wrong didah/paired activation and Joanne's Sabrina `/1` manual record. Exact empty-expiry restore mismatch diagnosed; scoped CRM correction/progress/related-record guards verified33tests616assertions+35browserchecks/build. Ship authorized; Ian deploys. PUSHED97662a1c/source+assets, remote verified. Ian deploys; production/customer data unchanged.

- TZ auto-activation go-live (9Nov20:20EAT): [task](tasks/manual-payment-automation.md) — LOCAL ONLY: sign-off recorder/status model/TZ-only rollout config + go-live panel, table and drawer redesign; 137+24 backend, 48/52 browser (4 = other session's trial rename). No sign-off recorded/switch-on/commit/deploy. Next: Ian ship approval → clean-tree build/deploy → Ian records sign-offs and switches on.

- Manual payment automation (6 Nov): [task](tasks/manual-payment-automation.md) — Shadow capture/workspace ON; code25384127 and phone42APKcases/49MySQL/521 +3browser/build verified. Actual4receipts from9parsedSMS,1complementarymerge/4duplicatescoalesced/2catch-up messages;503retry and real300soutage/recovery pass,0effects. Final reboot sent initial check-in then stalled; pending Ian open/start app, unattended startup NOT accepted. All entitlement gates OFF; exact2WPsites1.3.21 lack operation contracts, observation/payer/statement acceptance pending.

- Weekly scorecard native currencies (6 Nov): [task](tasks/native-scorecard-currencies.md) — LIVE/VERIFIED61d27225; native21currencygroups/34markets/14staff, independent2,759paymentrows + authorizedcontroller/archive/full16hash/FPM/assets/logpass. StrictMariaDB fix candidate-proven; originalfailure retained. Backend28baseline+7fix/2integration,5browser journeys; no migration/regeneration/tasksend.

- Daily reconciliation / trial controls (5 Nov): [task](tasks/daily-reconciliation-and-trial-controls.md) — PUSHED `7e63eea9`, exact remote/source/assets verified. MySQL27/253+5browser+31PHP+build pass; broader76pass/1known base failure reproduced. cPanel pull/migration/live acceptance pending; admin configures actual review/export grants and PIN exceptions. No WP upload or live business change.

- Reporting FX refresh (22 Oct): [task](tasks/reporting-fx-refresh.md) — 30-day CRM USD +0.16% (+USD101) vs transaction-date rates, no market material; intraday captures drive the bias. Daily close pull/freshness card/Error Logs alert built and tested LOCALLY (22 pass); uncommitted, not deployed. Report `output/fx-reporting-review-2026-10-22/`.

- Renew 30-day default (18 Oct): [task](tasks/renew-days-default.md) — root cause found; fleet audit 48 default-30 renewals. LIVE CRM-only correction of 19 deals (Ops 28735cc, audits 597475–597493, private backup); 28018/28047 left per Ian, trials excluded, WordPress untouched. Renew dialog default + Renew WP-expiry recording pushed to origin/main with matching build; cPanel pull pending.

- Profile pause (16 Oct): [task](tasks/profile-pause.md) — CRM pause/resume + plugin `/visibility` built and tested locally (CRM 14 tests, plugin 10 Local checks); not committed/uploaded. Plugin zip would include another session's unreleased VVIP 1.3.19/1.3.20 work.

- DRC staff sessions (12 Oct23:56EAT): old-session exception ENDED, legacy_before=0;6unverified records revoked (4unexpired/2expired) across Ronald/Magonya/Lydia/Antony/Dancun/Patrick. Ops0787e34/apply57bc; poste783 proves0unverified/1Ian verifiedGoogle session preserved;102 live auth checks/8 fixture cases pass. Joolyan/public sessions, passwords/resets/roles/keys and Google MU unchanged.Master/R&D/Drive SHA54e25c75 rawverified/146statuses unchanged;24MD5 retirements/25eligible staffadoptions still open; AAM59/DRCHigh/ISS015Open/noPASS. [Task](/Users/ian/Projects/exotic-ops/docs/agent/tasks/drc-staff-access.md).

- DRC Google staff controls (12 Oct23:42EAT): LIVE modeall after Ian real Google login; his MD5→WPbcrypt/reset cleared/server-session adoption verifiedfe0a. Ops e297652/apply1195/MU67001f08;102 live auth checks across29 staff +88 department checks/5 HTTP pass;89 fixture assertions/12 installer cases, private policy backup/rollback1a00. Joolyan exact password/recovery exception/admin/modern hash preserved; keys intact.24 MD5 retirements/25 eligible staff Google sign-ins and grandfathered old-session provenance remain open; Isaac domain review separate. Master/R&D/Drive SHA2cf4e7fb rawverified/146statuses unchanged. AAM59/DRCHigh/ISS015Open/noPASS; no WPpush/other markets. [Task](/Users/ian/Projects/exotic-ops/docs/agent/tasks/drc-staff-access.md).


- DRC filtered Editor (12 Oct22:52EAT): CEO #2/Barry #848 → Editor33caps without unfiltered_html; Barry=R&Dintern (latest Ian decision), Julian/namedIT/R&D admins retained. LIVE Ops29b149f/apply0389/audit515f: AAM49→59 independentDBconfirmed;41 targeted+88staff/public checks/9fixture cases pass, backup/rollbackc146 verified. Master/R&D/Drive SHAd7f068fa rawverified/146statuses unchanged. Auth/Googleadoption open for other staff; Joolyan #1617 explicitly exempt, modern hash/admin preserved (policy recorded, no auth deployment); noPASS/source deployment/push. [Ops task](/Users/ian/Projects/exotic-ops/docs/agent/tasks/drc-staff-access.md).

- DRC AAM follow-up (12 Oct22:18EAT): [task](/Users/ian/Projects/exotic-ops/docs/agent/tasks/drc-staff-access.md) — authorized1–3LIVE: SubAdmin0members retired, standard core roles restored/unassigned, XML-RPCGET/query/POST403. FreshAAM42→49 (Editorunfiltered_html retains10pointcode);78staff/publicSEO/REST/login checks pass. Ops1f16731/apply4e96/audita269/MU5a1fd39d, privatebackup/rollback verified. Step4long-termIT/5deferred; protectedcredentials/departmentrights preserved. Master/R&D/DriveSHA529c1163 rawverified/146statuses unchanged; noPASS/WPpush/othermarkets.

- DRC department access (12 Oct): [task](/Users/ian/Projects/exotic-ops/docs/agent/tasks/drc-staff-access.md) — LIVE mkt06cd/cache6ad0, Ops76b172b/module6b620f22. Sam HeadMarketing; Victor HeadCS;5Support+DanKimani; IT/R&D admins/Dancun retained/Jerry deferred.63local/78live checks and local browser subscription/profile saves pass; postdump reviewed/gaps/noPASS. ManualCRMreconciliation and realGooglelogin/adoption pending. Master/R&D SHA42f6d066; Drive sync proof in task. No WPpush/other-market rollout.

- CRM error repairs (11 Oct): [task](tasks/crm-log-audit.md) — CRM84658185 core/phone/owner-race/UTC FX LIVE, exact health/login/assets verified; sole lifecycle migration and private restore proof. Paid32953 corrected without extra benefits; support mail received;338 staff rows; KYC10/11 completed human/flagged, queue0. GH/NG SSH patch and10 latest messages verified. Gambia Exotic Push Engine selected, credentials missing; Africa push explicitly deferred. Legacy key rotation/historic profiles/other market route-auth gaps and Ian UI QA remain.

# CRM current state

- Monetize guided rollout (9 Oct): CRM `8ff5b117` is pushed to `origin/main` (remote verified) with an isolated build, persisted preflight gates, canonical repair, available providers, retained drafts and audited activation. Exact release passes 69 tests / 367 assertions, seven browser tests, lint/Pint, release completeness and build. WordPress support remains local/uncommitted; cPanel pull/migration and plugin upload/verification pending. No production mutation; Uganda remains Off. See [task](tasks/monetized-content.md) and [handoff](../monetize-market-rollout-2026-10-09.md). Preserve unrelated Observatory work.

- Wallet rebates (4 Oct): [task](tasks/wallet-rebates.md) — r2 implemented: market revisions/simulator/projection/ledger/performance, exactly-once post-settlement grants/retry/reversal and compiled build. Financial, InnoDB and browser checks pass. New programs Off, Local Kenya Sandbox only. CRM release `51ac400e` pushed and remote SHA verified; WP `038758431` locally committed with verified overlay. CPanel pull/migration, WP upload and live KES 500 canary remain.

- Database Observatory (2 Oct): base scanner and timed overrides pushed; latest follow-up simplifies setup with Save & test, specific MySQL access errors, and a persistent per-market Load gate toggle (including Critical/missing telemetry). Gate defaults On; additive migration required. Base scanner deployed per Ian; latest follow-up and first successful canary remain unverified in production. See [task](tasks/market-db-scanner.md).
- Guided KYC (27 Sep): implemented locally with guided WP capture, AI policy and reviewer UI. 41 KYC tests / 236 assertions pass; build ready. Ian owns browser QA. AI Off; no push or deployment. See [task](tasks/kyc-guided-flow.md).
- Monetized content (29 Sep): live on Kenya after CRM `bc9ef6ec` / `aea5da64` / `ea2230e5`, WordPress deployment and production configuration. Revision `10/10`, all six protected-delivery checks and owner availability verified; no real-money purchase, restoration or settlement test. The current CRM shipment adds checkout/seller metrics, separate content/pass revenue, searchable/filterable sales, payment/provider detail and visible failure reasons, plus first-visit recovery when a new creator's CRM cache row is missing. The complete suite passes 30 tests / 121 assertions. Deployment still requires the cPanel pull, and Ian owns browser QA. See the [task](tasks/monetized-content.md).

Updated 2026-09-20. Check live Git status/HEAD before editing.
Baseline inspected: `824c76712b46d0834ae712fb6442b992b1e3b0ef`, main.
Existing checkout has unrelated changes: CLAUDE.md modified, a deleted performance
runbook, and many untracked plans/artifacts; the index was empty. Preserve those changes.

- Current request: [profile media metadata backfill](tasks/profile-media-metadata-backfill.md).
- Profile-media metadata (22 Sep): CRM Media-tab UI/build is pushed as `85e3c696`; it awaits a cPanel pull. Local `exotic-crm-sync` commit `f57f18b76` sets image/video attachment titles and Media Library descriptions from profile fields, and refreshes them after relevant profile saves. It is intentionally unpushed/unpackaged. See [task](tasks/seo-media-metadata.md) for verification and the missing WP PHPUnit bootstrap.
- Profile-media metadata backfill (22 Sep): CRM `d3099d4c` is pushed to `origin/main`, adding an admin-only Clients-page repair run with preview, market lock, durable counts/failure notes, and five-profile heavy-queue slices. It introduces one CRM migration (`profile_media_metadata_backfill_runs`) and one authenticated WP metadata endpoint; neither side is deployed or production-tested. See [task](tasks/profile-media-metadata-backfill.md).
- Lifecycle resumption: [code/evidence checkpoint](tasks/lifecycle-recovery-checkpoint.md).
  The archived July handover has been overtaken by implementation: `66371e69`
  (12 Sep) archive recovery, `d0dac577` (17 Sep) operability, `7aaaf703` (19 Sep)
  database-backed locks, and `824c7671` (20 Sep) private-profile lifecycle drift.
  Nearby `03dc03ab` / `8c082123` add offline deletion controls/filters. Neither that archive nor recent Git subjects prove current production state.
- MCP knowledge work is substantially implemented in local Git: `50aa8921` (12 Sep)
  governed knowledge/diagnostics, `912953e3` protocol support, `9b166f5d` staging pipeline,
  `8ebafdd5` staged review; later `9787339f` / `5908591e` add dashboard/preview.
  Use [MCP checkpoint](tasks/mcp-knowledge-checkpoint.md), not the old plan status as a backlog.
- Shared team delivery/open items: WordPress repository `changelog/`, with CRM entries
  separate from WP entries. Retrieve the relevant dates; do not copy the full backlog here.
- MCP implementation handoff (22 Sep): [checkpoint](tasks/mcp-knowledge-checkpoint.md)
  records the re-baselined client-compatibility plan, confirmed OAuth/client-detail
  decisions, live defects to repair first, and the one remaining FX-detail decision.
  No application code, deployment or production mutation occurred in that planning pass.
- MCP implementation checkpoint (22 Sep): the authoritative compatibility plan is
  implemented locally, including 2026 stateless compatibility, legacy adapters,
  CRM-hosted PKCE OAuth, governed intelligence tools, managed aliases and token
  grant edits. Verification is recorded in the MCP checkpoint; it is local only,
  with no commit, push or deployment performed.
- MCP production-defect repair (22 Sep): read-only production evidence attributed
  weekly-scorecard, visitor-demand and city-performance MCP failures plus an
  enhanced token-grant validation mismatch. The authorised local repair and
  verification are recorded in the MCP checkpoint; push status must be checked
  against Git rather than inferred from this note.
- MCP App compatibility repair (22 Sep): ChatGPT template fetching exposed that
  the advertised `2025-11-25` adapter was not routed to enhanced UI resources.
  The local repair and regression are recorded in the MCP checkpoint; verify the
  deployed connector separately after any authorised cPanel pull.
- Client story controls (24 Sep): Stories tab + WP story routes pushed as `ede8b6be`; staff posting `641c8771` pushed; market-wide Stories page `aceb3a43` local only (needs exotic-crm-sync 1.3.12 + theme). See [task](tasks/crm-client-story-controls.md).
- Profile URL ownership (24 Sep): provisioning claim + Clients → Profile URLs repair pushed as `a3676c65` (awaiting cPanel pull + migrate); needs migrate and exotic-crm-sync 1.3.13. See [task](tasks/profile-url-ownership.md).
- Bio text integrity (24 Sep): shared PHP/JS detection, editor warnings, save-time accent repair and Clients → Bio text market scan/repair/restore were pushed in `e1ff2d44` (with `65a76176`). Final read-only Local Kenya run checked 2,505 profiles and reduced the earlier 64 hits to 27 genuine invisible/encoding findings after false-positive tuning. Migration passed on MySQL 8. Awaiting cPanel pull/migrate; not deployed. See [task](tasks/bio-text-integrity.md).
- Related WP root: `/Users/ian/Local Sites/exotic/app/public`.

Use [map](map.md) for contracts, decisions, incidents and tools. Historical context is
local under `output/agent-history/2026-09-20/`. No production tests or deployment were
performed for this documentation cleanup. Keep state short; details belong in task records.
