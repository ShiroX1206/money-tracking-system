# Bug Fix Report / Handoff

> Status: **all planned fixes are applied and linted, and the AI path is verified end-to-end.** Remaining items are listed as deferred at the bottom.
> Date: 2026-12-08
> Working tree: uncommitted changes on `main` (the earlier UI refresh is also still uncommitted). `.env` is local and gitignored.

## Verification performed

- PHP: `C:\xampp\php\php.exe` (PHP 8.2.12 CLI).
- `php -l` on every PHP file: **all 9 files pass**.
- `node --check assets/app.js`: passes.
- `docs/api/postman_collection.json`: parses as valid JSON.
- MySQL 8.0.43 was used through a temporary instance on port 3307 (the `MySQL80` service was stopped and could not be started without admin rights). The temporary instance and its data directory were removed afterwards.
- Database tests run against the temporary instance:
  - New schema accepts a user + custom category + transaction + budget, and the account-deletion sequence removes every row without an FK error.
  - Category deletion cascades to transactions and budgets (new `ON DELETE CASCADE`).
  - Worker retry SQL now leaves the event `pending` after failures 1 and 2, and marks it `failed` after failure 3.
- PHP behaviour checks:
  - `money(-1234.5)` returns `-₱1,234.50`.
  - `money(1234.5)` returns `₱1,234.50`.
  - `post_str()` returns the default when the POST value is an array.
  - `valid_iso_date('2026-13-01')` returns `false`.
  - `is_finite((float)'1e999')` returns `false`.
  - Empty-session CSRF POST is rejected with `Invalid form token.`
  - Valid CSRF token is accepted.
- End-to-end smoke test with `php -S 127.0.0.1:8081` and a temporary MySQL database:
  - `GET /index.php?page=login` → 200.
  - `POST` login without CSRF → 419.
  - Register with CSRF → 302 to `index.php?page=login&created=1`.
  - Login with CSRF → 302 to `index.php`; dashboard shows the new user's name.
  - `POST page=logout` with CSRF → 302 to login; dashboard after logout → 302 to login.
  - Transactions page renders `data-type="income"` and `data-type="expense"` options.
  - Income transaction with an expense category is rejected; matching income transaction is saved and appears in the table.
  - API token creation works; `GET` categories/transactions/budgets/savings → 200.
  - Transaction `amount` is serialized as a JSON number (`100`, not `"100"`).
  - `HEAD /api/v1/?resource=transactions` → 200.
  - `DELETE` without id → 400; valid `DELETE ?id=2` → 200; repeat delete → 404.
  - Valid `POST` transaction → 201.
  - Non-finite amount, 256-character description, array amount, and array description → 422.
  - Invalid `limit`, `type`, and `from` → 422.
  - No 500 responses were produced by the smoke test.
- AI configuration checks (Apache + PHP 8.2 CLI):
  - `.env` is loaded by `src/config.php`; real server environment variables take precedence.
  - `GET http://localhost/money/.env` → **403** after `.htaccess` hardening (it returned **200** before the fix).
  - `GET http://localhost/money/.git/config` → **403**.
  - Real AI call succeeded through Apache using Google AI Studio `gemini-3.5-flash-lite` over its OpenAI-compatible `/chat/completions` endpoint.
  - AI Assistant returned `{"ok":true,...}`; AI Report returned `{"ok":true,...}` with the calculated summary.
  - The temporary test account was deleted afterwards.
- Not exercised in this environment:
  - Docker image build / Kubernetes deployment (the app was verified under XAMPP Apache).
  - Ingress TLS and the `MTS_TRUST_PROXY` header path.
  - FreeLLMAPI routing/failover (the direct Google endpoint was used instead).

## Files changed

```
.env.example
.htaccess
Dockerfile
README.md
api.php
assets/app.js
assets/style.css
database/mts.sql
database/upgrade_topics_1_7.sql
deploy/k8s/deployment.yaml
docker-compose.yml
docs/OPERATIONS.md
docs/api/openapi.yaml
docs/api/postman_collection.json
health.php
index.php
privacy_export.php
src/config.php
src/helpers.php
transactions.csv.php
worker.php
BUGFIX_REPORT.md (this file)
```

## Fixes applied

### High priority

1. **Empty-token CSRF bypass**
   - `src/config.php` → `verify_csrf()`
   - Rejects non-string tokens, missing session tokens, and empty expected tokens before `hash_equals()`.
   - `csrf_token()` now regenerates a non-string session value.
   - Added `post_str()` so array-valued form fields cannot reach string functions.

2. **Account deletion failed with custom categories**
   - `index.php` → privacy/account deletion branch.
   - Deletes child rows explicitly in dependency order: metrics, events, imports, audit logs, budgets, transactions, savings, tokens, categories, then the user.
   - `database/mts.sql` → `fk_tx_category` and `fk_budget_category` now use `ON DELETE CASCADE` for new installs.
   - `database/upgrade_topics_1_7.sql` → re-runnable `ALTER TABLE ... DROP/ADD FOREIGN KEY` statements for existing installs.
   - Verified against MySQL: no FK 1451 error; all user rows removed.

3. **Non-finite / oversized amounts**
   - Added `MTS_MAX_AMOUNT = 9999999999.99` in `src/config.php`.
   - `api.php` → transaction validation uses `is_finite()` and the maximum; description must be a string ≤ 255 characters.
   - `index.php` → budgets, savings, and CSV import reject non-finite/oversized values.
   - `src/helpers.php` → `save_transaction()` also enforces the maximum.

### Medium priority

4. **Worker retry off-by-one**
   - `worker.php` → changed `IF(attempts+1>=3, ...)` to `IF(attempts>=3, ...)` after the left-to-right increment.
   - Verified: attempts 1/2 stay `pending`, attempt 3 becomes `failed`.

5. **Worker create/delete ordering**
   - `worker.php` → removed `SKIP LOCKED`; workers now serialize on the oldest pending event. This prevents a later `transaction.deleted` event from being applied before its `transaction.created` event when multiple workers run.
   - Trade-off: worker throughput is serialized. This is acceptable for the current single-queue demo and safer than out-of-order projections.

6. **Transaction type/category mismatch**
   - `index.php` → category `<option>` elements now carry `data-type`.
   - `assets/app.js` → filters/disables category options when the type changes and selects the first matching category.
   - Server-side `save_transaction()` still validates the pair.

7. **Revoke button stretched full-width**
   - `assets/style.css` → `.inline-form button { width: auto; }`.

8. **Overlong / array-valued form fields**
   - `src/config.php` → `post_str()` helper.
   - `index.php` → registration (name ≤ 120, email ≤ 190, password 12–4096), login, token label ≤ 80, savings name ≤ 120, account deletion, transactions, and budget category all use safe string extraction.
   - Overlong token label now redirects to `index.php?page=integration&error=label` and displays a clear error.

9. **API DECIMAL values returned as JSON strings**
   - `api.php` → added `api_cast_money()` and applied it to transactions, budgets, and savings responses.
   - `src/helpers.php` → `user_summary()` casts each expense-category total to float.
   - OpenAPI already declares these as numbers, so the contract now matches.

10. **Secure cookie behind TLS-terminating proxy**
    - `src/config.php` → trusts `X-Forwarded-Proto: https` only when `MTS_TRUST_PROXY=1`.
    - `deploy/k8s/deployment.yaml` → sets `MTS_TRUST_PROXY=1`.
    - `docker-compose.yml`, `.env.example`, `docs/OPERATIONS.md` → documented/passed through.

11. **Kubernetes web container lacked AI key**
    - `deploy/k8s/deployment.yaml` → optional `secretKeyRef` entries for `openai-api-key` and `openai-model`.
    - `docker-compose.yml` → passes `OPENAI_MODEL` as well as `OPENAI_API_KEY`.

12. **Login page never showed `deleted=1`**
    - `index.php` → login/register notice branch now handles `deleted=1`.

13. **Health checks / worker started sessions**
    - `health.php` and `worker.php` define `MTS_SKIP_SESSION` before loading config.
    - `src/config.php` skips `session_start()` when that constant is defined.

14. **Missing token policy failed open**
    - `src/helpers.php` → `api_identity()` now inner-joins `api_token_policies` and requires `expires_at > NOW()`.
    - `index.php` integration list shows `none` for legacy tokens without a policy instead of implying `read_write`.

15. **API `HEAD` returned 405**
    - `api.php` → `HEAD` is treated as a read method; output is buffered and discarded at shutdown.
    - `Allow` header now includes `HEAD`.

16. **API `DELETE` without id returned 405**
    - `api.php` → missing/invalid id now returns `400`.

17. **Invalid API filters silently ignored**
    - `api.php` → `limit`, `offset`, `type`, `from`, and `to` are validated and return `422` on invalid values.
    - `limit` must be 1–100; `offset` must be a non-negative integer.

18. **Invalid report month accepted**
    - `index.php` → report month must match `YYYY-MM` and be a real month (`valid_iso_date($month.'-01')`).
    - `src/helpers.php` → `user_summary()` also falls back to the current month for invalid input.

19. **Negative money formatting**
    - `src/config.php` → `money()` now returns `-₱1,234.50` instead of `₱-1,234.50`.

20. **Logout was a CSRF-able GET**
    - `src/helpers.php` → nav renders a POST form with a CSRF token.
    - `index.php` → `page=logout` only acts on POST; GET redirects to the dashboard.
    - `assets/style.css` → added `.logout-form` / `button.logout` styles.

### Lower priority / hardening

21. **Docker ignored `.htaccess`**
    - `Dockerfile` → added an Apache conf with `AllowOverride All` for `/var/www/html` and enabled it.
    - This activates `Options -Indexes`, the Authorization rewrite, and the security headers.

22. **CSV export/import deprecations and caching**
    - `transactions.csv.php` → added `Cache-Control: no-store` and `Pragma: no-cache`; `fputcsv()` now passes an explicit empty escape argument.
    - `index.php` → both `fgetcsv()` calls pass an explicit empty escape argument (PHP 8.4 deprecation).

23. **Privacy export ignored `json_encode` failure**
    - `privacy_export.php` → uses `JSON_INVALID_UTF8_SUBSTITUTE`, checks for `false`, and returns a 500 JSON error if encoding still fails.

24. **AI input cap / encode failure**
    - `index.php` → questions over 4,000 characters are rejected with a safe message.
    - `src/helpers.php` → `ai_response()` uses `JSON_INVALID_UTF8_SUBSTITUTE` and throws if encoding fails.
    - Default model changed from the placeholder `gpt-6.2-astra` to `gpt-4o-mini`; `README.md` documents overriding it.

25. **OpenAPI / Postman contract mismatch**
    - `docs/api/openapi.yaml` → server URL is `http://localhost/money-tracking-system`; path is `/api/v1/` (trailing slash avoids the directory 301); amount has `maximum: 9999999999.99`; DELETE documents `400`.
    - `docs/api/postman_collection.json` → base URL is `http://localhost/money-tracking-system/api/v1/`.

26. **README claimed a monthly chart**
    - `README.md` → replaced “monthly chart” with “recent activity”.

### AI configuration follow-up

27. **`.env` was documented but never read outside Docker**
    - `src/config.php` → loads the optional gitignored `.env` from the project root before session/DB setup.
    - Real server environment variables win over `.env`; quoted values and comments are handled.
    - `README.md`, `docs/ai-integration.md`, and `.env.example` now document this.
    - The setup message now says: `AI is not configured. Set OPENAI_API_KEY in .env or the PHP server environment.`

28. **AI endpoint was hardcoded to OpenAI's Responses API**
    - `src/helpers.php` → added `OPENAI_BASE_URL` (default `https://api.openai.com/v1`) and `OPENAI_API_STYLE` (`responses` or `chat`).
    - `chat` posts to `/chat/completions` and parses `choices[0].message.content`; `responses` keeps the existing `/responses` parser.
    - This allows Google AI Studio, FreeLLMAPI, and other OpenAI-compatible gateways.
    - `docker-compose.yml` passes `OPENAI_BASE_URL` through.

29. **`.env` and `.git` were publicly downloadable**
    - `.htaccess` → denies dotfiles (including `.env`) and `.git` paths.
    - Verified with Apache: both return **403** while app pages still return **200**.

### Live AI configuration used for verification

- Provider: Google AI Studio (Gemini), OpenAI-compatible endpoint.
- `OPENAI_BASE_URL=https://generativelanguage.googleapis.com/v1beta/openai`
- `OPENAI_API_STYLE=chat`
- `OPENAI_MODEL=gemini-3.5-flash-lite` (`gemini-2.5-flash` returned 404 on this endpoint; `gemini-3.5-flash-lite` and `gemini-3.1-flash-lite` responded).
- The key is stored only in the gitignored `.env`; it is not in Git or this report.
- Alternative: add the Google key inside the FreeLLMAPI desktop app, then set `OPENAI_API_KEY` to its `freellmapi-...` unified key, `OPENAI_BASE_URL=http://127.0.0.1:31415/v1`, `OPENAI_MODEL=auto`, and remove `OPENAI_API_STYLE` (or set `responses`).

## Where I stopped

All 29 fixes listed above are applied and the PHP/JS/JSON/smoke checks pass. This includes the AI configuration work: `.env` loading, configurable base URL/style, dotfile hardening, and a successful live AI Assistant/Report test through Apache. **No edit is currently half-finished.** The next work is optional/deferred hardening below.

## Remaining / deferred items

These were intentionally not changed:

- **Login rate limiting / account lockout** — needs a durable attempt store (table or shared cache) and a policy decision. Current code has no brute-force protection.
- **Docker image runs as root** — the official `php:8.2-apache` image starts Apache as root and drops workers to `www-data`. Making the container fully non-root needs a tested Apache port/pid/log configuration.
- **HTTPS/HSTS enforcement** — belongs at the ingress/reverse-proxy layer. The app now sets `Secure` cookies when `MTS_TRUST_PROXY=1` and `X-Forwarded-Proto: https` is present, but does not redirect HTTP to HTTPS or send HSTS.
- **Shared PHP sessions for multiple web replicas** — the app still uses local file sessions. The README correctly says to keep web replicas at one until shared storage is configured.
- **API JSON encoding of invalid UTF-8** — the API still uses plain `json_encode()` in most responses. MySQL `utf8mb4` should reject invalid stored strings, but a defensive `JSON_INVALID_UTF8_SUBSTITUTE` wrapper would be a good follow-up.
- **`/api/v1` without a trailing slash** — the docs now use the trailing slash. Apache's directory redirect can still turn an old POST without the slash into a GET; an optional rewrite to a method-preserving 308 could be added if legacy clients must be supported.
- **Automated tests** — there is still no test suite. Verification here was manual lint plus targeted PHP/MySQL checks.
- **Category management UI** — still absent; custom categories can only be added directly in the database.

## Commands used for verification

```powershell
# PHP lint
$php='C:\xampp\php\php.exe'
Get-ChildItem -Recurse -Filter *.php | ForEach-Object { & $php -l $_.FullName }

# JS syntax
node --check assets/app.js

# JSON syntax
Get-Content -Raw 'docs\api\postman_collection.json' | ConvertFrom-Json | Out-Null
```

MySQL note: the `MySQL80` Windows service was stopped and could not be started without administrator rights. Verification used a temporary `mysqld` instance on port 3307 with a temporary data directory, which was removed afterwards. To re-run database tests, start `MySQL80` or start a temporary instance the same way.
