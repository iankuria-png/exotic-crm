# Official exchange rates and cash received

- Status: parts A and B shipped to origin/main on 5 Dec 2026 with Ian's approval; deployment recorded in the changelog
  and state. Part C (cash estimates and confirmed payouts) waits for a Finance owner.
- Verified: 113 related PHP tests, 17 view/AI tests, 8 view tests on MySQL 8.4 with rollback, 22 CEO dashboard browser tests.
  On 20,000 payments the new SQL views answer 30 days in 0.7s and all history in 2.7s (live query 11.8s). Production runs MariaDB 11.4; not tested there.
- Deploy needs: migration 2026_12_05_100000, config cache refresh, then `crm:refresh-official-rates` once.
- Source: two emails from Julian, 4 Dec 2026 (starter cash rates; central bank rates first, with labels).
- Plan: [plan.html](../../../plans/official-rates-and-cash-2026-12-05/plan.html), source `plan.mdx` beside it.
- Code: migration `2026_12_05_100000` (views), `OfficialFxRateService` + `crm:refresh-official-rates` (every 6h),
  `FxRateUsage`, `exchange_rates` in MCP/CEO revenue responses, `ExchangeRates.jsx` panel on the CEO dashboard.
- Live defect found: `vw_mcp_revenue_rollup` counts CFA and BIR as USD (Senegal 3,773,875 for 4 Nov to 3 Dec;
  CEO dashboard about 6,234). Until part A ships, do not use USD totals from `exotic_run_reporting_sql`.
- Evidence: read-only `crm-fx-variance-read` on d4792/d9410 (7 and 30 days), CRM MCP revenue tools, and
  Frankfurter named-bank rates. Official rates would move 30-day revenue by about -106 USD on 65,313.
- Inline self-audit only; no independent audit has been run.
- Next action: after deployment, rerun the Senegal (reporting SQL) and Tanzania (MCP replay) checks on production.
