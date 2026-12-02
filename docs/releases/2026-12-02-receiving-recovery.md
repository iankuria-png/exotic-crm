# Receiving alerts and CRM recovery — 2 December 2026

Status: source release prepared for the authorized commit/push on 3 December 2026; production unchanged. Ian approved the visual plan, implementation and shipping. cPanel pull, production migration, incident import, flag enablement and authenticated acceptance remain pending. No account recovery or customer activation was performed.

## Staff experience

- Compact, cause-specific receiving notices replace the large generic warning. Phone connection and processing readiness are shown separately; the receipt workspace stays accessible.
- Hide notice is personal and survives reloads. Show details remains available. New incidents, escalations, expiry and a later outage bring the warning back. Dismissal never changes account or financial checks.
- Managers can review current checks, enter a note, and confirm eligible recovery in CRM. A changed incident or busy evidence returns a retryable explanation and preserves the note.
- Restored SIM identity requires three fresh, distinct, fully valid signed check-ins. Recovery leaves automatic activation paused and never activates or replays receipts.
- An older format-only phone flag can receive a 24-hour manual continuation after three otherwise-valid observations. It authorizes only newly confirmed staff operations, bound to immutable operation IDs, generations and terms. The account suspension and capture warning remain. Old queued actions, automation, corrections, finance, transport and parser blockers remain restricted.

The legacy phone app may discard unfamiliar messages before CRM receives them. This release cannot recover those messages or guarantee complete SMS capture; the limitation is explicit in the review dialog.

## Source and package

The shared main checkout remains at `19c67e2ec6d58b61df2113301be76d45cc4ac333` with extensive unrelated changes preserved. Its pre-existing collection dependency/test-discovery mismatches prevent treating that whole tree as a release. Task-owned deltas were assembled onto the pinned cached origin/main release `c268c879ab2e0ca1802b9fcb2769a804c927bc9b`, preserving its KopoKopo/Rwanda and other shipped behavior.

Local package: `output/receiving-recovery-2026-12-02/release/`.

- `receiving-recovery.patch`: 32 application/test paths, checked against that exact base.
- `source/`: the corresponding complete files from the assembled release, not a copy of unrelated shared-tree edits.
- `public/build/`: matching production assets and Vite manifest. The shared checkout's existing build folder was preserved.
- `manifest.json`: base commit and SHA-256 pins for source/build files.

Do not overwrite newer source with these complete files. A later authorized ship must inspect the actual remote/live base, reconcile intervening changes, and rebuild if the source differs. Shipping uses a scoped child of the pinned origin/main release; the shared checkout and its unrelated index/build remain unchanged. A source push does not establish deployment.

## cPanel handoff

Before pulling, retain private backups of the deployed source, build, configuration and database, and reconcile any live overlays. Pull the shipped `origin main` release through the existing cPanel process; do not upload the shared dirty checkout. Include the matching tracked Vite manifest/JS/CSS from this release. Recovery remains OFF by default.

After source/backup checks, the targeted additive migration command is:

```sh
php artisan migrate --path=database/migrations/2026_12_02_180000_create_collection_receiving_incidents.php --force
```

Review table/constraint creation, configure the flag as described below, refresh the existing configuration cache and restart long-running queue workers using the established deployment procedure. Preview exact-account incident imports before any explicit metadata apply, then verify actual Uganda/TZ notices, manager eligibility and personal dismissal. These are deployment steps for Ian; none ran during source shipping.

## Database and flag

There is one additive migration, `database/migrations/2026_12_02_180000_create_collection_receiving_incidents.php`, creating three tables: incident history, personal dismissals and staff-operation authorizations. It does not alter receipts, payments, customer benefits or automation policy. Audit notes are retained; incident notes use encrypted casts.

The new setting defaults OFF. A complete disabled configuration is:

```dotenv
COLLECTION_RECEIVING_RECOVERY_ENABLED=false
```

A separately authorized rollout must first back up the affected database/source/build, install the additive migration, confirm tables and constraints, and import only the exact reviewed receiving accounts. The metadata import command is `collections:backfill-receiving-incidents`; it requires one to ten explicit `--account` UUIDs and previews by default. Only an explicit `--apply` writes metadata. It retains current account suspension fields and imports retained legacy blockers so an old overwritten finance reason cannot be bypassed. No broad account scan or automatic account lift is performed.

After prerequisites and a reviewed pilot are established, the enabled configuration is:

```dotenv
COLLECTION_RECEIVING_RECOVERY_ENABLED=true
```

Refresh Laravel's existing configuration cache using the deployment's established procedure. Missing tables keep recovery disabled safely. A GET never backfills incidents or grants permission.

## Concurrency and rollback

Recovery confirmation holds sorted devices, account and incident locks, rechecks evidence and revision sets, and uses body-bound idempotency. Manual claim validation uses current `FOR UPDATE NOWAIT` reads on MariaDB, including device, bindings, observations, legacy blockers and operation terms. It cannot reuse an older REPEATABLE READ snapshot. These checks never wait behind a reverse lock order: contention returns `409 receiving_evidence_busy` with no fallback or automatic approval retry. The three new-benefit worker paths keep a single-attempt claim transaction through their effect. Primary allocation/sales dispatch retain their existing durable claim boundaries and outcome reconciliation.

Disable the flag before reverting application source/build. Keep the additive tables and audit history. Manual continuation retains the original suspension, so old code remains restrictive. Do not casually roll back the migration on production or delete incident history; a tested database restore is the recovery path if storage rollback is necessary. Normal recovery changes no automatic-activation policy.

Final independent implementation review: **READY**, no remaining concrete scoped blocker.

## Verification and remaining acceptance

Evidence is under `output/receiving-recovery-2026-12-02/`: backend/browser/native logs, PHP lint, Pint, build output, patch check, source pins and screenshots. The browser suite uses labelled fake receipt data and the real CRM shell/components; API responses are mocked. The pinned release export supplies the compatible application dependencies, while preserving unrelated source/index/build.

Completed checks and final counts are recorded in `docs/agent/tasks/receiving-recovery-ux-2026-12-02.md`. Native fixture setup initially needed a fresh schema, view cleanup and discovery of Docker's reassigned local port; those infrastructure failures do not establish product failures or passes.

After a separately authorized deployment, verify authenticated Uganda/TZ notices, personal dismissal/reload/new incidents, manager eligibility/recovery and manual receipt previews against actual accounts. No fabricated payments or customer activations are needed for acceptance. Overnight phone stability and a handset fix for retained unknown-message evidence remain separate work.
