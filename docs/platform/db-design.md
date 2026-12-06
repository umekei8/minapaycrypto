# MinaPay Crypto platform: database design (draft)

Derived from the screen mockup (`mockup/`). Target: MariaDB 10.11, utf8mb4.

**Conventions**
- Every table has `id` (BIGINT) and `created_at`/`updated_at` unless noted.
- `*_public_id` columns hold the prefixed IDs exposed in the API (`pay_…`, `rf_…`).
- Money: JPY is BIGINT yen; crypto is `DECIMAL(36,18)`; rates are `DECIMAL(30,10)`.
- "Effective-dated" means rows carry `effective_from`; the row in force is the latest one with `effective_from <= date`.
- `livemode` separates test data from live data in every API-visible table.

## 1. Accounts and security

| Table | Key columns | Notes |
|---|---|---|
| admin_users | name, email, password, role(super, admin, reviewer, accounting, viewer), status | Staff |
| merchant_users | merchant_id, name, email, password, role(owner, staff), status | Login to the merchant portal |
| agent_users | agent_id, name, email, password, role(owner, staff), status | Login to the agent portal |
| two_factor_settings | user_type, user_id, method(email, totp), totp_secret (encrypted), totp_confirmed_at, backup_codes (hashed JSON) | Email is the default |
| login_challenges | user_type, user_id, code_hash, expires_at, attempts, consumed_at | Email OTP: 6 digits, 10 min, 5 attempts |
| trusted_browsers | user_type, user_id, token_hash, user_agent, expires_at | 30 days; not allowed for admins |
| login_histories | user_type, user_id, method, ip, user_agent, result | |
| audit_logs | actor_type, actor_id, action, subject_type, subject_id, before JSON, after JSON, reason, ip | Every state change; never deleted |

## 2. Masters (effective-dated)

| Table | Key columns | Notes |
|---|---|---|
| currencies | code(BTC, ETH, SOL, XRP, JPYC), network, decimals, contract_address, enabled, confirmations JSON {speed, normal, security}, delay_alert_minutes | NEED = BTC[0,1,6], ETH[0,1,12], SOL[0,1,32], XRP[1,1,1], JPYC[0,1,12] |
| fee_rates | rate DECIMAL(8,6) (tax-exclusive), effective_from | Sample 1% |
| tax_rates | rate, effective_from | 10% |
| agent_ranks | code(L1–L5), name, sort | |
| agent_rank_terms | agent_rank_id, join_fee, monthly_fee, terminal_reward, continuing_rate, referral_rate, effective_from | Amounts exclude tax |
| cashback_tiers | nth (1–5, where 5 means 5th and later), rate, effective_from | |
| product_prices | item(merchant_price, agent_wholesale, unit_cost, shipping), amount_excl_tax, tax_rate, effective_from | Terminal prices and cost; edited by admins |
| settings | key, value JSON | e.g. cashback minimum payout, operator bank account |
| terms_versions | kind(merchant, agent, user), version, body, effective_at | |
| term_consents | subject_type, subject_id, terms_version_id, agreed_at, ip, method(web, proxy), evidence_path | Recorded on every application |
| manual_pages | portal(admin, merchant, agent), section, title, body_md, route_name, sort | Editable web manual |

## 3. Merchants and agents

| Table | Key columns | Notes |
|---|---|---|
| merchant_applications | channel(web, proxy), referrer_code, business_type(corp, sole), company, store_name, industry, usage(terminal, online, both), representative, contact fields, step(documents, review, contract), status(in_progress, needs_docs, approved, rejected), assignee_id, merchant_id | Review in 3 steps |
| agent_applications | same pattern; requested rank | |
| application_documents | application_type, application_id, kind, path, status(pending, approved, returned) | |
| merchants | code(M-0001), company, store_name, industry, usage, agent_id, payment_mode(speed, normal, security), fee_payer(merchant, customer), enabled_currencies JSON, status(active, suspended) | Created at review step 3 |
| merchant_wallets | merchant_id, currency, address, tag_required, verified_at, status(active, replaced) | Portal only; the terminal shows them read-only |
| agents | code(A-001), agent_rank_id, company, bank account fields, referrer_agent_id, status | |
| change_requests | subject_type(merchant, agent), subject_id, changes JSON {field: [old, new]}, attachments JSON, status(pending, approved, rejected), reviewed_by, comment | Data is applied on approval |

## 4. Payments

| Table | Key columns | Notes |
|---|---|---|
| payments | public_id, merchant_id, channel(terminal, link, tag, api, invoice), terminal_id, payment_link_id, customer_invoice_id, amount_jpy, fee_payer, fee_jpy (customer-paid, tax-inclusive), total_jpy, currency, network, rate_jpy, rate_locked_until, crypto_amount (with unique tail), pay_to_address, destination_tag, sol_reference, mode, required_confirmations, current_confirmations, received_amount, status, refund_status, detected_at, confirmed_at, expires_at, description, order_id, customer_email, success_url, cancel_url, metadata JSON, livemode | `status`: requires_currency, awaiting_payment, detected, confirmed, underpaid, overpaid, expired, canceled, failed |
| payment_transactions | payment_id, tx_hash, amount, from_address, block_height, confirmations, detected_at, status | One payment may have several |
| payment_status_logs | payment_id, from, to, at, source(chain, cron, api, admin) | Feeds the timeline |
| rate_snapshots | currency, source(coingecko, coinmarketcap, bitflyer), rate_jpy, fetched_at | Every minute |
| monthly_rate_fixings | month, currency, rate_jpy, sources JSON, fixed_by, fixed_at | Month-end fixing by the operator |
| fee_accruals | payment_id, merchant_id, month, currency, fee_crypto, fee_rate, tax_rate | One per confirmed payment; refunds do not reverse it |
| alerts | type(confirmation_delayed, underpaid, overpaid, late_payment, node_error), payment_id, merchant_id, status(open, done), handled_by, note | |
| refunds | public_id, payment_id, merchant_id, status(pending, succeeded, canceled), amount_jpy, method(crypto, cash, bank_transfer, other), currency, crypto_amount, to_address, from_address, tx_hash, sent_at, reason, memo, notify_customer, verification(pending, matched, mismatch, not_found), verified_at, created_by, cancel_reason | Records only; history lives in audit_logs |

## 5. Billing, cashback and rewards

| Table | Key columns | Notes |
|---|---|---|
| fee_invoices | number(INV-YYMM-NNNN), merchant_id, month, subtotal, tax, total, due_date, status(issued, paid, overdue), issued_at, paid_at | Issued on the 1st; due at month end |
| fee_invoice_lines | fee_invoice_id, currency, received_crypto, fee_crypto, fixed_rate, amount_jpy | |
| bank_imports | file_path, format(zengin), imported_by | |
| bank_transactions | bank_import_id, date, payer_name, amount, match_status(matched, unmatched, short), matched_type, matched_id | Matches fee invoices, terminal orders and agent fees |
| cashback_statements | merchant_id, month, payment_count, base_amount_jpy, cashback_jpy, carried_in, payout_jpy, status(pending, carried, paid) | Refunded payments included |
| agent_reward_statements | agent_id, month, terminal_reward, continuing_reward, referral_reward, monthly_fee, net_payout, status | Plus line items |
| agent_reward_lines | statement_id, kind, ref_type, ref_id, amount | |
| payout_batches | kind(cashback, agent_reward), month, file_path(zengin), created_by | |

## 6. Terminals and orders

| Table | Key columns | Notes |
|---|---|---|
| terminals | serial, device_no(T-00001), owner_agent_id, merchant_id, status(stock, shipped, active, retired), activated_at, last_heartbeat_at, app_version | Terminal management |
| terminal_activation_keys | merchant_id, key_hash, expires_at, used_terminal_id | `ACT-XXXX-XXXX` |
| terminal_tokens | terminal_id, token_hash, last_used_at, revoked_at | |
| terminal_orders | number, agent_id, quantity, unit_price_excl, tax, total, status(new, awaiting_payment, paid, preparing, shipped, delivered, canceled), invoice_number, tracking_no | EC-style flow |
| terminal_order_items | terminal_order_id, terminal_id | Assigned at preparation |
| shipping_instructions | merchant_id, agent_id, terminal_id, due_date, status(open, shipped, received), tracking_no | Shown in the agent portal and emailed |

## 7. Merchant payment tools and API

| Table | Key columns | Notes |
|---|---|---|
| payment_links | public_id, merchant_id, amount_jpy, description, reusable, expires_at, customer_email, status | |
| customer_invoices | public_id, merchant_id, number, customer JSON, due_date, notes, status(draft, open, paid, void), totals | Plus `customer_invoice_lines` |
| pay_buttons | merchant_id, button_id, amount_jpy, label | HTML tag (fixed amount only) |
| api_keys | merchant_id, kind(pk, sk, rk), prefix, key_hash, last4, permissions JSON, ip_allowlist JSON, livemode, revoked_at, expires_at | |
| idempotency_keys | api_key_id, key, request_hash, response JSON, expires_at | 24 h |
| events | public_id, merchant_id, type, data JSON, livemode | Kept 30 days for the API |
| webhook_endpoints | merchant_id, url, secret (encrypted), enabled_events JSON, status, failing_since | |
| webhook_deliveries | event_id, endpoint_id, attempt, status_code, response_excerpt, next_retry_at, delivered_at | 16 attempts over 3 days |

## 8. System

| Table | Notes |
|---|---|
| mail_logs | Recipient, template, subject, status, related record |
| system_updates | Version, file, backup path, status, applied_by, rolled_back_at |
| jobs, failed_jobs, cache, sessions | Laravel defaults (database drivers, no daemons) |

## Open items affecting the schema

- **Agent wholesale price**: the column exists, but no value is set yet.
- **Chain data providers and API keys** (ETH/JPYC indexer, Solana RPC).
- **Whether a merchant can have multiple stores.** Currently one merchant is one store.
