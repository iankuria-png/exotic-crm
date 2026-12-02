# Receiving alerts: dismissible UI and in-CRM recovery

Updated: 2 December 2026. Status: IMPLEMENTED AND VERIFIED LOCALLY. Ian approved the visual plan and implementation. Not committed, pushed or deployed; production accounts and automation unchanged.

## Delivered behavior

Compact cause-specific notices distinguish phone contact from capture/account readiness. Personal Hide notice persists on the server for tracked incidents and locally for transient/legacy health warnings; compact unresolved status and Show details remain. New incident revisions, escalation, continuation expiry and a later outage resurface notices. User/market switches clear optimistic state. Provider reconciliation has its own explanation.

Managers can preview current evidence, enter a review note and confirm eligible recovery in CRM. Three distinct increasing signed observations after failure, latest within 120 seconds, native freshness 300 seconds/future tolerance 30 seconds, exact enrollment/filter/SIM bindings and paused automation are enforced. A clean restored SIM can resolve its suspension without replay or activation. Finance, parser, transport and unknown blockers require specialist review.

Legacy format-only continuation lasts 24 hours, retains the account suspension/capture warning/automation OFF, and binds only new explicit staff allocation/sales operations to immutable operation ID, generation, approved terms and incident revision set. Lifecycle version progress is allowed; expiry, new blockers, changed terms, corrected/unassigned owners and stale financial state refuse new work. Automatic/old queued/standing agreement/correction authority is not granted. Read-only reconciliation of already-sent operations remains available. Empty SIM readings degrade readiness without creating a permanent suspension or revoking an otherwise valid grant; three good observations restore eligibility.

Legacy phone limitation remains explicit: a sticky bool cannot identify another unknown message while true; this CRM release cannot recover SMS the handset discarded or promise complete capture.

## Implementation and safety

Three additive tables: incidents, personal dismissals and staff-operation authorizations. `COLLECTION_RECEIVING_RECOVERY_ENABLED` defaults OFF; missing-table guards preserve safe fallback. GETs never backfill or grant authority. The exact-account import command previews by default, accepts 1–10 explicit UUIDs, imports retained legacy finance/parser/transport evidence and does not alter account suspension or financial state.

Incident writers retain first cause/time, strongest projection and all unresolved ledger reasons. False→true/material occurrence changes advance revision and revoke grants. Recovery serializes sorted devices→account→incidents, verifies revision sets and body-bound idempotency, and changes neither money nor automation policy.

Final implementation audit found and corrected: overwritten legacy finance evidence, stale receipt state, automatic benefits when policy is off after normal recovery, advisory SIM readings revoking grants, later outage notice keys, user-switch optimistic state, and RR/current-read lock races. Authoritative claim validation now uses current `FOR UPDATE NOWAIT` reads for account/receipt, incidents, authorization, subject terms, actor, devices, active bindings, latest signed observations and retained legacy blockers. The refined rule is no BLOCKING device lock after account; a contended current read fails immediately with retryable `409 receiving_evidence_busy`, without skipped evidence/snapshot fallback/automatic approval retry. New-benefit workers hold a single-attempt caller transaction through their effect; existing reserve/prepare/dispatch transactions revalidate primary operation authority. Outside-transaction checks are advisory.

Final independent implementation review: **READY**, no remaining concrete scoped blocker. Verdict retained in `output/receiving-recovery-2026-12-02/final-audit.json`.

## Verification

All checks run with `/usr/local/opt/php@8.2/bin/php` on a disposable pinned release export. Source inputs and matching assets are retained in the package manifest.

- Scoped backend: 38 tests, 320 assertions, 1 native-only case skipped on SQLite. PASS. Includes recovery, existing health/SIM/reversal and Ghana/Uganda capture regression files.
- MariaDB 11.4.13: all 16 recovery tests, 115 assertions. PASS. Includes old RR snapshot after a committed re-arm, immediate NOWAIT refusal with allocation-first/device contention, and independent-process finance-vs-confirm serialization; no payment effects from these refusals.
- Browser: 9 journeys PASS in installed Google Chrome using the real CRM shell/components and labelled API fixtures. Hide/reload/reopen/revision, role denial, Uganda/TZ separation, manager confirm, manual limitation, 409/note/Escape/focus, mobile and provider copy covered. Final mobile capture rerun: 1 PASS.
- PHP syntax: 25 owned PHP files PASS. Scoped Pint: 25 files PASS.
- Production frontend build PASS. Existing forecast CSS optimizer and bundle-size warnings retained; no new build failure.
- Additive migration down/up and fixture backup/restore PASS on disposable MariaDB. Account/receipt/payment/deal/audit/allocation rows unchanged by the migration cycle; all nine tracked table snapshots exactly match after restore.
- Scoped release patch `git apply --check` PASS against base c268c879ab2e0ca1802b9fcb2769a804c927bc9b. Shared build manifest preserved byte-for-byte.

Evidence: `output/receiving-recovery-2026-12-02/` contains test/build/lint/Pint/native logs, migration rehearsal, preimages, assembly script, owned-path list, SHA-256 package manifest and screenshots. Native fixture setup initially required a fresh schema/drop-views and discovery of Docker's reassigned port; final successful run used the recorded isolated schema/port. No production database was used.

## Delivery and remaining work

[Release guide](../../releases/2026-12-02-receiving-recovery.md). Package: `output/receiving-recovery-2026-12-02/release/`, 32 application/test paths plus matching build, pinned source patch and manifest. Actual screenshots: `verification/output/playwright/receiving-alert-desktop.png` and `receiving-review-mobile.png` under the task output.

The shared main remains 19c67e2e with extensive unrelated changes/staging preserved. Root full test discovery was already inconsistent (missing Kopo test base / older continuous and duplicate helpers), so owned deltas were applied to cached origin/main c268c879 and tested there. That export preserves shipped KopoKopo/Rwanda changes; do not deploy whole shared-tree files blindly. Local build and test vendor live only in the export; shared `public/build` preserved.

Next: separately authorized scoped commit/ship and production migration/import/flag enablement, followed by authenticated Uganda/TZ acceptance. Recheck actual remote/live base before using complete packaged files. Overnight handset stability and retained unknown-message evidence require separate phone work. No live incident reset/lift, migration, customer activation, commit, push, mail or WordPress change was performed.

Temporary runtime cleanup: task-owned Vite server stopped; labelled disposable MariaDB container removed after migration restore verification. Docker Desktop itself was left running. Evidence/backup/package remain local.

## Authorized source shipping — 3 December 2026

Ian requested “commit and ship”. Fresh fetch confirms origin/main remains c268c879, exactly the tested base. Package source pins all match; the receiving suite rerun has 16 tests/102 assertions with its native-only case skipped on SQLite (the prior MariaDB16/115 run covers that case). PHP lint/Pint25 PASS; fresh production build PASS. The release uses an isolated Git index/commit parented directly to origin/main, avoiding the shared checkout’s unrelated local EWMS commit and 687 working changes. Matching JS/CSS/manifest are included; historical assets remain untouched. Production pull/migration/import/flag enablement/acceptance remain pending under the documented cPanel handoff. Commit/ref and remote verification are recorded in task output after the push.
