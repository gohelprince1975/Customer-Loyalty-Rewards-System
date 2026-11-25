# Box Club

Box Club is a small customer-loyalty app for a factory that sells boxed products. Customers create an account, enter the unique code printed inside a purchased box, collect points, and exchange them for rewards. The factory owner can issue code batches, manage the reward shelf, and monitor claims and redemptions.

There is no deployed instance yet.

## What it does

- **Prove a purchase:** a customer signs in and enters the one-time random code packed inside a box.
- **Limit fraud and reuse:** codes have 128 bits of randomness, are stored as SHA-256 hashes, are rate-limited per IP, and are claimed once inside a database transaction. Customer and owner sign-in are rate-limited; customer passwords are hashed.
- **Keep points accountable:** a customer balance and append-only earn/spend ledger are updated atomically with claims and redemptions. Insufficient balances and paused rewards are rejected without changing points.
- **Give the owner control:** a password-protected owner dashboard shows program totals and recent activity, generates one-time code batches, adds rewards, and pauses/reactivates rewards. Raw codes are shown once at generation and are never saved in the database.

## Tech stack

- PHP 8.1+ (developed with PHP 8.3), PDO SQLite, and native PHP sessions
- Vanilla JavaScript and responsive CSS; no frontend framework or package install
- SQLite data file outside the public web root by default

## Run locally

PHP must have the PDO SQLite extension enabled. XAMPP users can open PowerShell in this folder and use the bundled PHP:

1. Copy `.env.example` to `.env`.
2. Replace both placeholder values with private values. Generate random values with `php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"` (or use `C:\xampp\php\php.exe` in place of `php`). Use a private, unique owner password of at least 16 characters.
3. Start the PHP development server:

   ```powershell
   C:\xampp\php\php.exe -S localhost:8000 -t C:\xampp\htdocs\clr
   ```

4. Open <http://localhost:8000>. Sign up as a customer or use the **Factory owner** tab with the password configured in `.env`.

The database is created automatically at `%TEMP%\boxloyalty-<app-id>.sqlite`. It is not in the web root. To use another location, uncomment `LOYALTY_DB_PATH` in `.env` and set a writable path outside the public web root. Back up this SQLite file to back up customer accounts, points, and rewards.

For Apache, serve this directory with PHP enabled. `.htaccess` disables directory listings and blocks `.env` downloads. Use HTTPS, a strong private owner password and app key, a protected database backup, and the normal security controls of your hosting provider for any public deployment.

## Tests

Run the automated domain tests from PowerShell:

```powershell
C:\xampp\php\php.exe tests\run.php
```

The tests use an in-memory SQLite database and cover account validation, code generation and hashing, successful and repeated claims, failed and successful redemptions, paused rewards, ledger entries, and owner totals. Expected result: `23 checks passed.`

## Project files

- `index.php` — accessible single-page application shell
- `api.php`, `lib.php` — JSON endpoints, validation, authentication, persistence, and transactional reward logic
- `assets/` — browser interface and responsive styles
- `tests/run.php` — automated backend/domain tests
- `ASSUMPTIONS.md`, `ARCHITECTURE.md`, `AI_LOG.md` — decisions, design, and AI-use record
