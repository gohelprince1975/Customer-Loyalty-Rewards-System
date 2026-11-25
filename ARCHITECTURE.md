# Architecture

## Stack and rationale

The app uses PHP, PDO SQLite, HTML, and vanilla JavaScript/CSS. PHP and SQLite are available in the supplied XAMPP environment; the combination runs without a package manager, external API, or database service. It is intentionally a small single-process application for a single factory, not a multi-tenant SaaS design.

## Component diagram

```text
┌────────────────────── Browser ───────────────────────┐
│ index.php shell │ assets/app.js │ assets/styles.css  │
│ customer account │ claim/redeem UI │ owner dashboard │
└──────────────────────────┬───────────────────────────┘
                           │ JSON + session cookie + CSRF token
                           ▼
┌──────────────────── PHP application ─────────────────┐
│ api.php: routes, session/auth checks, rate limits     │
│ lib.php: validation, domain rules, SQLite transactions│
└──────────────────────────┬───────────────────────────┘
                           │ PDO prepared statements
                           ▼
            SQLite file outside the public web root
```

## Data model

```text
customers 1 ───── * point_ledger
    │                   ▲
    ├───── * box_codes  │   (used_by is nullable until claimed)
    └───── * redemptions * ───── 1 rewards

rate_limits: short-lived hashed-IP attempt counters by action
```

- **customers** — unique case-insensitive email, password hash, and current non-negative points balance.
- **box_codes** — unique SHA-256 code hash, product label, points granted, and optional customer/claim timestamp. The clear code is returned once at generation and never persisted.
- **rewards** — owner-managed description, positive point cost, and active/paused state.
- **point_ledger** — append-only earn/spend records. The balance is updated in the same transaction, enabling monitoring and an audit trail.
- **redemptions** — reward, points charged, and unique customer-facing voucher code.
- **rate_limits** — request timestamps keyed by action and an HMAC of the client IP; expired entries for an action/IP are removed as requests arrive.

## Claim and redemption integrity

The claim endpoint normalizes a typed code, hashes it, then starts an SQLite `BEGIN IMMEDIATE` transaction. It selects only the matching hash, conditionally changes the code from unused to used, credits the member's balance, and inserts an earn-ledger entry before committing. A duplicate/invalid code or missing member aborts the transaction.

Reward redemption similarly locks the database for the transaction, reads an active reward, conditionally debits only when the balance is sufficient, creates a unique voucher, and inserts a spend-ledger entry. Any failed step rolls back; a member cannot spend a negative balance. Owner code creation stores each hash in one transaction and returns the raw values only to the currently authenticated browser response.

## HTTP and session boundary

`api.php` is a same-origin JSON endpoint. All state changes use POST and require a per-session CSRF token sent in `X-CSRF-Token`. Customer passwords are stored using PHP's `PASSWORD_DEFAULT`. Owner credentials and the app key are read from `.env`/environment variables and must be replaced before use. Sessions regenerate their ID after sign-in and use HTTP-only and SameSite=Strict cookies; the Secure flag is set when HTTPS is detected. No secrets or SQLite file are intended to be served from the document root.

## Production follow-up

Before a real public launch, add verified email and secure account recovery, stronger owner authentication and secret management, HTTPS enforcement/proxy-aware configuration, durable database backups, appropriate privacy/retention policies, operational monitoring, and integration with the business's actual order/discount fulfillment flow. This demo does not email vouchers or validate them at checkout.
