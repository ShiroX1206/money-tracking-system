# Money Tracking System (MTS) — PHP/MySQL + AI

## Requirements
- PHP 8.1+ with PDO MySQL and cURL extensions
- MySQL 8+
- Apache (XAMPP is suitable)

## Installation (XAMPP)
1. Copy this folder into `C:\xampp\htdocs\money-tracking-system`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin and import `mts.sql`.
4. Set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the PHP server environment, or adjust local defaults in `config.php`.
5. Set the OpenAI key on the server (optional):
   - Windows PowerShell for current terminal: `$env:OPENAI_API_KEY="your_key"`
   - Or set it in Apache's environment configuration. Never place the key in JavaScript or commit it to Git.
6. Open `http://localhost/money-tracking-system/`.
7. Register an account. The first registered account is a regular user; promote an administrator manually in phpMyAdmin by setting `users.role='admin'`.

## AI features
The AI Assistant and Generative Report use the OpenAI Responses API from PHP server-side. Set `OPENAI_API_KEY` and optionally `OPENAI_MODEL` (default: `gpt-6.2-astra`). If no key is configured, the app displays a clear setup message; all non-AI financial functions still work.
AI receives only a summarized set of the signed-in user's own financial records. Do not submit bank credentials, card numbers, or other secrets. AI output is informational, may be inaccurate, and is not financial advice.

## Included
- Registration/login/logout with password hashing and session checks
- User-owned transactions, categories, budgets and savings goals
- Dashboard calculations and monthly chart
- AI chat based on the signed-in user's summary
- AI-generated monthly narrative report
- MySQL schema and seed categories
- Basic CSRF protection and prepared SQL statements
- Documented user-scoped JSON API with revocable bearer tokens and OpenAPI contract
- CSV transaction import/export and durable database outbox with a CLI subscriber demo
- Docker Compose setup and a Kubernetes starter manifest
- Architecture/topic map and ISO/IEC 25010 review checklist in `ARCHITECTURE.md`

## Integration and deployment notes
See `ARCHITECTURE.md` for the topic 1–7 map and implementation limits. Importing transactions requires the header `date,type,category,amount,description`. API tokens are created under Integration and shown once; send them as `Authorization: Bearer <token>`. Use HTTPS outside local development. For existing databases, apply the added `api_tokens` and `integration_events` table definitions in `mts.sql` once. `docker compose up --build` starts the local container setup; the included credentials are for local development only. Kubernetes requires an external MySQL database and a Secret named `mts-secrets`.

## Important
This is an educational starter implementation. Review, test, harden, and adapt it before public deployment. Add HTTPS, rate limiting, backups, production error logging, and a formal privacy notice before handling real financial data.
