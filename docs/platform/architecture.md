# MinaPay Crypto platform: architecture decisions

Status: draft (2026-12-06). The screen mockup in `mockup/` is the functional spec.

## Environment (confirmed by the owner)

| Item | Value |
|---|---|
| Hosting | Xserver (sv17308), shared hosting |
| SSH | Available, public-key auth, port 10022 |
| PHP | 8.0–8.5 selectable. **Use 8.4** (8.5 is too new for the ecosystem) |
| DB | MariaDB 10.11 |
| Cron | Available in the control panel. Every-minute schedule to be verified with a test job |
| Existing data | None. No data migration from the old system |

## Stack

- **Laravel 13** (PHP ^8.3), one application for every portal.
  - Reason: migrations, auth guards, mail, queue, scheduler, validation and tests come built in, so we write business logic rather than plumbing. It runs on shared hosting without daemons.
- **Blade + the mockup's CSS** (`mockup/style.css` becomes the design system). No SPA framework; small vanilla JS only where the mockup is interactive.
- **MariaDB 10.11** in production; tests run on SQLite in memory plus a MariaDB job in CI.

## One app, four areas

| Area | Path | Auth guard |
|---|---|---|
| Admin portal | `/admin` | `admin` (admin_users) |
| Merchant portal | `/merchant` | `merchant` (merchant_users) |
| Agent portal | `/agent` | `agent` (agent_users) |
| Public pages (checkout, invoice, applications, terms, manuals) | `/`, `/c/{payment}`, `/apply`, `/terms/*` | none |
| Public API | `/v1/*` | API keys (Bearer) |
| Terminal API | `/terminal/v1/*` | terminal tokens |

## Payment monitoring without daemons

Shared hosting has no long-running workers, so detection is split in two:

1. **On demand (fast path).** While a checkout page or terminal is waiting, it polls `GET .../payments/{id}` every few seconds. That request checks the chain for this one payment, throttled to once every 5 s per payment. Detection latency is therefore seconds, not minutes.
2. **Cron (slow path).** `php artisan schedule:run` every minute advances confirmations, expires payments, raises delay alerts (BTC 120 min, others 30 min) and verifies refund TxHashes, even after the customer has left.

Chain data sources: mempool.space (BTC), an EVM RPC/indexer for ETH and JPYC (ERC-20), Solana RPC (`getSignaturesForAddress` with the reference key), XRPL JSON-RPC (destination tag). The provider and API keys are still to be decided.

## Money handling rules

- Crypto amounts: `DECIMAL(36,18)` in the DB and strings in the API. Never use floats.
- JPY: integer yen.
- Rates: `DECIMAL(30,10)`.
- Fee rates, prices and tax rates are **effective-dated**, so past calculations never change.
- The platform fee rate excludes tax; screens and invoices show tax-inclusive amounts (10%).
- Refunds are records only. Refunded payments still count for the fee and the cashback.

## Deployment

- Git is the only source of truth. Nothing is edited on the server.
- GitHub Actions:
  - On push to `main`, run the tests.
  - On a manual "deploy" run:
    1. Run `composer install --no-dev`.
    2. rsync over SSH (port 10022) to `releases/<timestamp>`.
    3. Run `php artisan migrate --force`.
    4. Switch the `current` symlink. A rollback switches the symlink back.
- The domain's document root points to `current/public`.
- The Admin "system update (zip)" screen applies the same release zip that CI builds, so both paths deploy identical artifacts.
- Environments: **staging** first (a subdomain), then production.

## Security baseline

- 2-step verification for all users.
  - Email by default; TOTP is optional.
  - Merchants and agents may trust a browser for 30 days. Admins may not.
- Audit log for every state change: who, what, before and after, reason.
- API secret keys and TOTP secrets are encrypted at rest; tokens are stored as hashes only.
- Rate limiting on login, OTP and API.

## Owner actions needed before the first deploy

1. Choose the staging and production domains (e.g. `staging.<domain>`).
2. Create an SSH key pair for deployment.
   - Register the **public** key in Xserver › SSH settings.
   - Store the **private** key as a GitHub Actions secret.
   - Never paste it into chat.
3. Create the MariaDB database and user in the Xserver panel, and store the credentials as GitHub secrets.
4. Pick the chain data providers (or accept the defaults above) and supply API keys as secrets.
