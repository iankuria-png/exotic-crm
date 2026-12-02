# Rwanda MTN MoMo SMS capture → CRM Incoming office payments

Status: SHIP AUTHORIZED (Ian, 2 Dec: "Yes, bind …27 and ship"). Pushed to origin/main; cPanel pull + enrollment pending.
Goal: connect the Rwanda office phone to CRM Incoming office payments the same way as TZ, Ghana and Uganda
(`uganda-sms-capture-2026-11-25.md`, `ghana-sms-capture-2026-11-18.md`).
Private evidence (customer names/phones): `/Users/ian/Projects/exotic-ops/var/rwanda-sms-2026-12-02/` (gitignored).

## Phone access
Ian supplied wireless debugging 192.168.5.123 (connect 44357, pairing 40217 + code, not retained). Device: Infinix
X6516, Android 12 (SDK 31). MTN Rwanda wallet SIM = Android subscription **6**, slot index 1 (app simNumber 2),
roaming on Safaricom (a local-network change needs binding review). Slot 0 = sub 5, MTN Rwanda, no service.
Battery 37%, unplugged at check time. No capture app installed before this task.
Read-only `content query content://sms`: 6,273 SMS (sha256 prefix dbf4fc5de9af857a).

## SMS findings (sender `M-Money`, RWF, provider clock Africa/Kigali UTC+2)
- MoMoPay merchant 052520 receipts on the wallet line: ONE SMS per payment, unique 11-digit ID. Payer number is
  masked to the last 3 digits (`(*********912)`), so payer identity = wallet name + suffix (never a phone).
- Layouts: current (since Oct 2025) `You have received N RWF from NAME (*…912) at <time>. [Message from sender: X.]
  Balance: N RWF. [Fee N RWF.] FT Id: …`; Jul 2024–Oct 2025 `*161*TxId:…*R*You have received … on your mobile money
  account at …`; before Jul 2024 `… Financial Transaction Id: …`.
- Reversals (`A reversal has been initiated … (2507…) with N RWF`, `*143*R*The transaction from … has been reversed`)
  carry the payer's full number but no transaction ID → staff flag, never attached.
- Reject: `*165*S* … transferred to`, account FRI notices, statements, profile changes, all `MoMo`/promo senders.

## CRM baseline (Ops `crm-rwanda-sms-match-read`, run 20261202T102159Z-d4792-d9410-…-71ac, SELECT-only)
- Platforms: **27 exoticrw.com** (777 staff gateway payments since 1 Aug, RWF 8.33M) and **9 exoticrwanda.com**
  (small). No Rwanda manual method / collection account. PawaPay web checkout separate.
- 703 paid staff payments: **639 (91%) carry an FT Id present on this phone**; 28 amount mismatches are mostly one
  payment split across two subscriptions (15,000 → 2×7,500). 65 phone receipts since 1 Aug are not linked to CRM.

## Build (local; clean origin/main d6e66f68 export at `…/var/rwanda-sms-2026-12-02/crm-src`)
CRM: new `RwMtnMomoParser` (`rw-mtn-momo-v1`, provider `mtn_momo_rw`); `CollectionParserRegistry` (provider,
sender, RW phone `2507[2389]…`, anyPhone 250), `CollectionReceiptService` drift check, `EnrollCollectionDevice`
(RW / `exotic-rw-v1`), `config/collection.php` parser version; test `RwandaMomoCaptureTest` (5).
Rwanda NOT added to entitlement/writer/correction/automatic gates.
Phone: `tools/collection-phone/src/rw/PaymentOnlyPolicy.java` (`exotic-rw-v1`), `tests/rw/*` (40 synthetic),
`prepare.py --country RW`, `verify_on_device.py` RW case count.

Verification:
- Real inbox replay (private): PHP parser 4,639/4,639 credit SMS (2,411 current + 1,650 TxId + 578 v0), 4,637 unique
  IDs (2 identical re-deliveries), every credit has provider time, identity and balance, 0 drift. Java filter agrees:
  4,639 credits + 9 reversal notices FINANCIAL, 11 other M-Money + 1,614 other senders REJECT, 0 DRIFT.
- Rwanda/Uganda/Ghana capture tests 18/189 PASS; JVM synthetic RW 40/40, UG 41/41, GH 37/37.

Ops (local, uncommitted): checks `crm-rwanda-sms-match-read`, `crm-rwanda-collection-enroll` (sh),
`crm-rwanda-capture-verify-read`; private `export-history.py`, `connect-webhooks.py`, reserved `account-id.txt`.

## Market linkage (Ian, 2 Dec 2026)
exoticrw.com (**27**) is the actual Rwanda market; exoticrwanda.com (**9**) is its subsidiary, like TZ 6 → 2.
Account binds platform 27 only (as TZ binds 6); `config/collection.php` `subsidiary_platforms` gains `27 => 9`,
matching `subsidiary_trials.pairs`. Rwanda stays out of every write gate; Match & activate on 27 will require a
linked 9 profile + account subsidiary grant, exactly as TZ. Default-gates/subsidiary/autonomy tests 95 PASS.

## Phone installed and bound (2 Dec ~13:50 EAT)
APK `1.78.1-exotic.3-rw` sha256 b3a70c20c9c50f256d6988bc012569bc269502fef4d3e68dbfcb6f8fb1fd6d9a, same office signer
(9dedbaf2…) as TZ/GH/UG, built in `~/Library/Application Support/Exotic/AndroidTools/filtered-build-20261202-rw/`.
On-device 40/40 installed-filter cases, no SEND_SMS, non-debuggable, no SMS read/injected (`on-device.json`).
Granted RECEIVE/READ_SMS, READ_PHONE_STATE/NUMBERS, notifications; deviceidle whitelist, RUN_ANY_IN_BACKGROUND allow,
bucket active. App: Local server ON, Cloud OFF, Start on boot ON, service started; credentials private.
`/device`: sub 6 = simNumber 2, slot 1, Safaricom, number ends …27 (MTN). Binding PATCHed (sub 6, recipient, carrier,
sim 2, cursor 6731): binding_configured, cursor_initialized, exotic-rw-v1, no drift, 0 hooks.
Infinix Phone Master → App Launch: Exotic Payment Capture Prohibited → Allowed (only change; reversal: switch off).
ADB forward removed. Private: enroll-config (ownership evidence PENDING Ian), 708-line 100-day history.
Full Collections suite: 267 pass / 12 MySQL-socket skips / 2 fail — both fail identically on pristine origin/main
(SQLite `35000` vs `'35000.00'` amount type, known baseline).

## Payment destination (Ian, 2 Dec 2026)
Customers pay **MTN MoMoPay merchant code 052520**. Ian named +250…924 as the phone's Rwanda number: that is the
slot-0 SIM (sub 5), currently No service, last SMS Aug 2024. The 052520 receipts (masked payer, FT Id) arrive on the
slot-1 SIM (sub 6, …27) — latest 2 Dec 10:13 Kigali — and 630 platform-27 staff payments carry their FT Ids, so
capture stays bound to sub 6. Private enroll config: account_kind merchant, destination merchant_code 052520.
Ian confirmed: bind sub 6 (…27).

## Next
After Ian confirms the number and authorizes ship: isolated-index commit on origin/main → push → Ian cPanel pull + config:cache → enroll preview/apply
(automation OFF) → 90-day history → three signed hooks → verify read + first live receipt.
