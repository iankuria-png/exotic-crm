# MCP balance reporting: processing review is not SMS capture suspension

3 December 2026. Ian requested that MCP stop calling the wallet balance/capture suspended while fresh SMS balances arrive. This is a narrow read-only reporting correction within the ongoing receiving-wallet work.

Root cause: CollectionWalletBalanceService added receiving_capture_suspended whenever collection_accounts.suspended_at was set, and McpOperationsFeedService treated any warning as stale. A receipt-processing review alone neither dates a verified SMS observation nor establishes that SMS reception stopped. Production native read7c4f reproduced the false warning for TZ while a recent SMS balance was present; it also showed a separate newer/unverified-SMS warning. Uganda had a real contradictory-balance warning and Ghana was fresh.

Correction: remove only the false account-review/capture warning. Add response and tool-description guidance separating processing review from balance observation freshness. Preserve the amount, original observation time,24h policy, parser/account validation, contact/source/completeness/conflicting-SMS warnings, market/tool scope and private-data exclusions. No capture, account, activation, money or provider behavior changes.

Exact origin/main5c816a1c export with four owned patches:16tests/87assertions PASS (wallet coverage plus retained wallet RPC cases);4PHP lint/Pint PASS. New regressions cover three processing-review reasons with fresh verified SMS and retention of a genuine old-balance warning. Existing conflict/source/role/privacy tests remain. No frontend build, migration, config/cache rebuild or queue change is needed.

Task evidence: output/mcp-balance-review-2026-12-03/ contains preimages, owned patch, exact-base test export and logs. Shared main19c67e2e/index/other edits are preserved; source release is assembled directly on current origin/main. Production completion requires exact source pins and a fresh native MCP balance read; old chat text will not be rewritten.
