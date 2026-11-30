# KopoKopo till-transfer reconciliation repair — 30 November 2026

LIVE / independently verified at15:09:43EAT. Scoped source is retained under `refs/codex/releases/2026-11-30-kopokopo-till-transfers`; no push requested.

The receiving feed for Kenya till268491 stopped reconciliation on26November because the provider returned
an External Till to Till Transaction. The parser accepted only Buygoods Transaction. During catch-up,
a second defect appeared: an asynchronous poll reports Received with a null transaction list before its
final Success result. That acknowledgement was being quarantined as an unknown final status.

The backend now accepts explicit received/reversed business-transfer poll rows with the existing exact
till, KES, reference/resource, amount/time/window checks. It strips every customer identity field from
business observations; null sending-till metadata stays in retained encrypted evidence and supplies no
customer-matching authority. Unknown transaction types and ambiguous business direction remain reviewable.
No new webhook topic, subscription, automatic activation or outgoing payment is enabled.

Received poll acknowledgements normalize to pending. They must have no transactions, cannot advance
coverage or ingest receipts, and cannot overwrite an already-completed successful digest. Unknown
statuses/nonfinal money rows still require review.

## Validation

-37focusedPHPtests/234assertionsPASS: transfer/connection15/109 and capture/workflow/boundary22/125.
-Additional actual null-transaction acknowledgement fixture1/11PASS (overlaps the15; do not add counts).
-PHP8.2lint and Pint3filesPASS. No frontend/schema/config change or build/migration.
-Plan audit two rounds→READY; concrete operational artifacts and nullable-sender/lifecycle follow-ups
reviewedREADY. [Reviewed plan](../../plans/kopokopo-till-transfer-recovery-2026-11-30/plan.mdx).

## Live delivery and recovery

Production GitHEAD1a44fb6b remains unchanged. Exactly two PHP sources were overlaid, with original hashes,
private verified backups, parser-first replacement/reverse restore order, lint and header-protected FPM
opcache refresh. Temporary endpoints were removed.3,209othertrackedfiles, including current incident
security protections and compiled assets, retain their exact baseline hashes.

Native retained result4258/pollc48f493e was replayed under account/feed locks. The original quarantine was
reviewed/audited only after the native successful digest matched. The transient empty acknowledgement4341
was separately reviewed after its final poll was complete and its digest remained unchanged. Every apply
had a matching dry-run and a private before-image/journal; no result/window was skipped.

Bounded native reconciliation/recovery then caught up the four-day gap. Final independent read
20261130T120940Z-…-df0f: state ready/capture_ready true,0quarantined provider events, completed/reconciled
through30Nov12:08:50UTC(15:08:50EAT), fresh poll completed12:09:20UTC. Two previously missing receipts were
retained: observed live receipts81→83, while all three reversed/held receipts remain unchanged.

All5,975Kenya payments and4,451deals retain exact full-row hashes across replay/catch-up; automatic activation
remainsOFF. Existing subscriptions, account policy and mode are unchanged. No payment, grant, refund or
SMS was initiated. Private evidence and operational journals stay outside Git in exotic-ops
`var/kopokopo-review-2026-11-30/`; clean operational runner ends at61b42b9. Failure/precondition attempts
are retained, including the initial sender-null guard and the transient provider-state discovery.

## Source landing and rollback

The commit is based on current origin/main1a44fb6b using an isolated archive/alternate index; the shared
main19c67e2e, real staging and unrelated work are preserved. Runtime changes are already applied; pushing
this source commit still needs Ian’s instruction. No cPanel pull or frontend build is required for the
already-applied live patch. A later deployment must retain or include this fix rather than reverting the
two modified production files.

Prefer native idempotent forward recovery. Guarded code restore requires the matching frozen operational
script/spec and exact current hashes; the first overlay’s original manifest is
`/home/d9410/mkt-backups/kopokopo-till-transfer-20261130/20261130115317-e60d2a04/manifest.json`.
Subsequent overlay manifests retain the intermediate originals. Restore caller before parser; do not
blindly apply an older manifest with a newer spec. Reverting the fix would restore the reconciliation
limitations and cannot undo already-received money. Receipt/event evidence is retained. Data rollback
must refuse later deliveries/changed rows and use owned before-images; never overwrite payment/deal
activity. Monitoring/Finance acceptance and the3reversed-receipt reviews remain operational follow-ups.

Provider shape reference: [KopoKopo polling documentation](https://developers.kopokopo.com/guides/polling/poll-transactions.html).
