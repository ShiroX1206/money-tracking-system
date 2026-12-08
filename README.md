# Money Tracking System (MTS) — PHP/MySQL + AI

## Requirements
- PHP 8.1+ with PDO MySQL and cURL extensions
- MySQL 8+
- Apache (XAMPP is suitable)

## Installation (XAMPP)
1. Copy this folder into `C:\xampp\htdocs\money-tracking-system`.
2. Start Apache and MySQL in XAMPP.
3. Open phpMyAdmin and import `database/mts.sql` (for a database you already have, import `database/upgrade_topics_1_7.sql` instead).
4. Set `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in the PHP server environment, or adjust local defaults in `src/config.php`.
5. Enable AI features (optional): create a `.env` file in the project root with `OPENAI_API_KEY=your_key` (optionally `OPENAI_MODEL=your_model`). PHP reads `.env` automatically for XAMPP and `php -S`; `.env` is gitignored, so never commit it. The key can also be exported in the server environment (`$env:OPENAI_API_KEY="your_key"` for `php -S` or Apache's environment). Never place the key in JavaScript.
6. Open `http://localhost/money-tracking-system/`.
7. Register an account. The first registered account is a regular user; promote an administrator manually in phpMyAdmin by setting `users.role='admin'`.

## AI features
The AI Assistant and Generative Report use the OpenAI Responses API from PHP server-side. Set `OPENAI_API_KEY` and `OPENAI_MODEL` in `.env` or the server environment (the code default is `gpt-4o-mini`; set it to a model available to your account). To use an OpenAI-compatible router instead of OpenAI, set `OPENAI_BASE_URL` (for example `http://localhost:3001/v1` for FreeLLMAPI) and a model such as `auto`. For providers that expose only `/chat/completions` (for example Google AI Studio at `https://generativelanguage.googleapis.com/v1beta/openai`), also set `OPENAI_API_STYLE=chat`. If no key is configured, the app displays a clear setup message; all non-AI financial functions still work.
AI receives only a summarized set of the signed-in user's own financial records. Do not submit bank credentials, card numbers, or other secrets. AI output is informational, may be inaccurate, and is not financial advice.

## Included
- Registration/login/logout with password hashing and session checks
- User-owned transactions, categories, budgets and savings goals
- Dashboard calculations and recent activity
- AI chat based on the signed-in user's summary
- AI-generated monthly narrative report
- MySQL schema and seed categories
- Basic CSRF protection and prepared SQL statements
- Documented user-scoped JSON API with revocable bearer tokens and OpenAPI contract
- CSV transaction import/export and durable database outbox with a CLI subscriber demo
- Docker Compose setup and a Kubernetes starter manifest
- Architecture/topic map and ISO/IEC 25010 review checklist in `docs/ARCHITECTURE.md`

## Integration and deployment notes
See `docs/ARCHITECTURE.md` and `docs/COURSE_ARTIFACTS.md` for the topic 1–7 map, architecture diagrams, framework mappings and implementation limits. See `docs/OPERATIONS.md` for migration and backup guidance. Importing transactions requires the header `date,type,category,amount,description`. API tokens are created under Integration, shown once, and can be restricted to read or write with a fixed expiry; send them as `Authorization: Bearer <token>`. The versioned API is under `/api/v1/`; import `docs/api/postman_collection.json` for sample requests (the OpenAPI contract is `docs/api/openapi.yaml`). Use HTTPS outside local development. For existing databases, apply `database/upgrade_topics_1_7.sql` after updating the app. For containers, copy `.env.example` to `.env`, replace both placeholder passwords with strong random values, then run `docker compose up --build`. Kubernetes requires an external MySQL database and a Secret named `mts-secrets` (create it with `kubectl create secret generic mts-secrets --from-literal=db-host=... --from-literal=db-user=... --from-literal=db-pass=...`; add `--from-literal=openai-api-key=...` and optionally `--from-literal=openai-model=...` to enable AI features). Replace the example image tag with the image in your registry. `deploy/k8s/ingress-tls.example.yaml` is an ingress-controller-specific TLS starting point. Keep web replicas at one until PHP sessions use shared storage.

## Project structure
```
index.php               Web front controller (pages and forms)
api.php, api/v1/        JSON API (versioned entry point: /api/v1/)
health.php              Health check for Docker and Kubernetes
worker.php              CLI event subscriber (php worker.php --loop)
privacy_export.php      Download your personal data as JSON
transactions.csv.php    Download your transactions as CSV
src/                    Shared PHP code: config.php, helpers.php
assets/                 Browser files: style.css, app.js
database/               SQL: mts.sql (full schema), upgrade_topics_1_7.sql
docs/                   ARCHITECTURE.md, COURSE_ARTIFACTS.md, OPERATIONS.md, ai-integration.md
docs/api/               openapi.yaml, postman_collection.json
deploy/k8s/             Kubernetes manifests
Dockerfile, docker-compose.yml, .dockerignore, .env.example, .htaccess
```

## Important
This is an educational starter implementation. Review, test, harden, and adapt it before public deployment. Add HTTPS, rate limiting, backups, production error logging, and a formal privacy notice before handling real financial data.
