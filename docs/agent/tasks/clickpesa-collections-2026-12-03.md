# ClickPesa collections for Tanzania — 3 December 2026

## Scope and status

Ian confirmed approval and production credentials for Exotic Online Advertising Limited. His 3 December instruction supersedes the November Hosted Checkout proposal. Use the ClickPesa Collections API USSD Push for visitor contact unlocks and private-content purchases on existing Tanzania platforms 2 and 6. Disbursements, the existing Vodacom till/SMS intake, subscriptions and Send Love are outside this release.

This release contains the CRM source and compiled frontend assets. Production source, provider profiles, market bindings, ClickPesa portal configuration and WordPress settings have not been changed. The credentials were read from the Desktop Word document without recording their values. Both production token and non-charging TZS 1,000 preview returned HTTP 200. The preview advertised TIGO-PESA (Mixx by Yas), AIRTEL-MONEY and HALOPESA as available. M-PESA was absent. No USSD push or real collection was initiated.

The rotation reminder is on Ian’s primary Google Calendar for 19 November 2027, fourteen days before the 3 December expiry. The 7 December 2026 disbursement IP prerequisite is outside collections.

## Production baseline via fleet ops

- CRM preflight `20261203T155250Z-d4792-d9410-read-crm-preflight-feb9` pinned production and its origin/main to `d2affd97f1bfa3b96552e2a99fe5e4c44f8f0ef5`. The preflight found a clean tracked tree and valid build manifest.
- CRM `20261203T154304Z-d4792-d9410-read-clickpesa-readiness-read-20261123-c3ae` confirmed active TZS platform 2 `www.exotictanzania.com` and 6 `www.exotic-tz.net`. No ClickPesa family/profile or Tanzania binding/wallet rule was present.
- CRM `20261203T154255Z-d4792-d9410-read-flexible-amounts-catalogue-read-9614` confirmed separate production pawaPay profiles for Uganda 5 and UG 16. Uganda has direct contact unlock and proxy private content. UG has proxy private content and no contact-unlock binding in the returned set. Kenya 1 has active direct contact-unlock and private-content bindings for KopoKopo and pawaPay.
- WordPress private-content preflights `bb76` and `a6c1` confirmed both websites have plugin 1.3.21, the endpoint/guard/storage implementations and working storage/media prerequisites. Both reported wallet platform ID 0, wallet HMAC/bearer unset and premium revision 0. Registered source checks `c885` and `6517` found expired public profiles on the intended physical roots. Treat package availability and paid-flow acceptance as separate checks.

## Provider contract

- Mint the one-hour JWT with `client-id` and `api-key`, then reuse the returned Bearer authorization. The provider limits token minting per application and IP. Use [ClickPesa authorization](https://docs.clickpesa.com/api-reference/authorization/generate-token).
- Initiate an order once after pinning its site, application profile, surface and local provider order reference. Use TZS and a normalized `255` mobile number. The provider selects the payment rail from the phone number and account entitlements. Keep both CRM order reference and ClickPesa transaction ID for reconciliation. Use [USSD Push initiation](https://docs.clickpesa.com/api-reference/collection/ussd-push-requests/initiate-ussd-push-request).
- Register application-level **PAYMENT RECEIVED** and **PAYMENT FAILED** at the CRM callback. If the merchant enables checksum signing, configure the corresponding checksum key in both CRM profiles. The callback is a signal and fulfilment always follows an authenticated order lookup that matches application, order, amount and TZS. SUCCESS and SETTLED can fulfil once. A failed/held/unknown result or an ambiguous order cannot grant access. Pending payments can be visited by the existing scheduled reconciliation. See [webhooks](https://docs.clickpesa.com/home/webhooks), [checksum](https://docs.clickpesa.com/home/checksum), and [status query](https://docs.clickpesa.com/api-reference/collection/querying-for-payments/querying-for-payments).

## Release verification

The isolated production-base release passed 65 tests and 344 assertions, including the ClickPesa prompt/duplicate/signed-callback/mismatch cases and existing billing, contact-unlock and monetization coverage. The broader targeted suite in the shared checkout passed 90 tests and 569 assertions. The packaged callback route resolves, changed PHP files lint, the Vite build completed, and ZIP checksums and manifest assets verified. Vite reported the existing source CSS-selector and bundle-size warnings. No release is installed in production.

## Production configuration after the CRM release

| Setting | Exotic Tanzania | Exotic TZ |
| --- | --- | --- |
| Site | `https://www.exotictanzania.com/` | `https://www.exotic-tz.net/` |
| CRM platform ID | 2 | 6 |
| Profile name | ClickPesa · Exotic Tanzania | ClickPesa · Exotic TZ |
| Provider, environment, country | ClickPesa, Production, TZ | ClickPesa, Production, TZ |
| Credential fields | Client ID and API key from the approved desktop document. Optional checksum key from ClickPesa when signing is enabled. | Same approved application. Store in the separate market profile. |
| Market routing | `contact_unlock` and `premium_content`, Direct, self-service, TZS | `contact_unlock` and `premium_content`, Direct, self-service, TZS |

Callback for both application events: `https://crm.exotic-online.com/api/billing/clickpesa/callback`.

The CRM settings path is Settings → Billing → Profiles and Market Routing. Use the existing protected profile fields. Create the two profiles and leave public rollout gated until the callback is registered, contact-unlock market access and current TZS offer prices are verified, and each site’s native WordPress wallet authorization and Monetize Guided setup have succeeded. Preserve existing routes, SMS/till collection, fee rules and feature allowlists. Creator sale credits require a working TZS wallet and its CRM/WP connection. Add the two site IDs to the contact-unlock allowlist only if needed, without replacing existing IDs. If new contact or pass prices are needed, use Ian’s approved TZS prices. Enable only ready surfaces. Record the exact portaled channels. A controlled confirmed paid acceptance must cover real webhook delivery, matching CRM references, access/creator credit once, and cross-site isolation.

Artifacts and review evidence live in `/Users/ian/Projects/exotic-ops/var/clickpesa-2026-12-03/`.
