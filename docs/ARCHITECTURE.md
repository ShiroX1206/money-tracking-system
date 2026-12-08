# Architecture and course topic implementation map

## System view

The current application is a small, modular monolith: a PHP web application serves HTML pages and a documented JSON API, with MySQL as its system of record. `api.php` authenticates API calls using opaque, revocable bearer tokens. New transactions enqueue durable `transaction.created` events in `integration_events`; `worker.php` is a simple local subscriber demonstration. The database outbox can later be replaced or bridged to RabbitMQ/Kafka without changing the user-facing transaction flow. The OpenAI service is an external HTTPS API used only for generated text based on server-calculated aggregates.

## Topics 1–7 coverage added

1. **System integration and enterprise architecture:** this document describes system boundaries, data ownership, external services, integration benefits and tradeoffs. TOGAF and Zachman are architecture methods for planning and documenting an organization; this small app does not claim to implement either framework.
2. **Architecture styles and integration patterns:** documents a modular monolith, client/server split, synchronous REST request/response, and asynchronous outbox publish/subscribe. This is intentionally not deployed as SOA or microservices.
3. **API and web services:** `/api/v1/` offers user-scoped transaction CRUD, paging, date/type filters, category/budget/savings/summary reads; `docs/api/openapi.yaml` and the Postman collection document sample calls. Payloads use JSON. SOAP/XML/WSDL are not implemented.
4. **Middleware and messaging:** writes generate durable outbox records; `worker.php` consumes transaction create/update/delete events and maintains an idempotent metrics projection. It retries up to three times and can run continuously. This educational queue runs in MySQL, not RabbitMQ/Kafka or an ESB; there is one local subscriber rather than broker-based fan-out.
5. **Cloud and containers:** `Dockerfile` and `docker-compose.yml` run the PHP and MySQL services in containers; `deploy/k8s/deployment.yaml` is a starting Deployment and Service manifest. Kubernetes needs an externally provisioned MySQL service and Kubernetes Secret. No public cloud account or deployment is configured.
6. **Security and privacy:** password hashes, sessions, CSRF checks, prepared statements, scoped expiring bearer tokens, user-scoped queries, consent before AI requests, audit entries, personal-data export and account removal are present. The API uses opaque tokens rather than OAuth 2.0/JWT. Rate limits, HTTPS enforcement, encryption at rest, formal privacy review and centralized sessions remain deployment work.
7. **Database and enterprise integration:** MySQL connectivity and relational schema are provided; `index.php?page=import` supports limited transactional CSV ETL with basic date/category normalization, file history and identical-file detection. `transactions.csv.php` exports only the signed-in user's rows and guards spreadsheet formula text. The event projection is a synchronization example. Replication and legacy-system connectors are not configured.

## ISO/IEC 25010 review checklist

Use these quality characteristics to evaluate a release: functional suitability (correct totals and ownership), performance efficiency (query plans and pagination), compatibility (API contract and import/export format), usability (clear validation and errors), reliability (backup/restore and outbox retries), security (access control, secrets, HTTPS, logging), maintainability (separated helpers and documented interfaces), and portability (container build and deployment configuration). Record evidence and defects for each before calling the system production-ready.

## Cloud model and deployment choices

- **IaaS:** run the containers or virtual machines on managed compute; the operator maintains the OS, PHP runtime, database backups and network controls.
- **PaaS:** host the web container on a managed application platform and use a managed MySQL service; configure environment secrets, health checks, TLS and backups through that provider.
- **SaaS:** the current MTS is not a hosted multi-tenant SaaS product. Making it one requires tenant isolation, operations, support, privacy processes, monitoring and a managed release process.
- **Deployment strategy:** the included Compose setup is for local development. A small pilot can use a single-region managed app plus managed database; use rolling releases only after schema changes are backward-compatible and backups are verified. Kubernetes is a starter manifest, not a configured cloud deployment.

## Database migration

For an existing database, apply the new `api_tokens` and `integration_events` table definitions from `database/mts.sql` once. Fresh installations get them when importing the full schema. Keep the database and API behind trusted networks; the example compose credentials are development defaults only.
