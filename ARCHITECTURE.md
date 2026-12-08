# Architecture and course topic implementation map

## System view

The current application is a small, modular monolith: a PHP web application serves HTML pages and a documented JSON API, with MySQL as its system of record. `api.php` authenticates API calls using opaque, revocable bearer tokens. New transactions enqueue durable `transaction.created` events in `integration_events`; `worker.php` is a simple local subscriber demonstration. The database outbox can later be replaced or bridged to RabbitMQ/Kafka without changing the user-facing transaction flow. The OpenAI service is an external HTTPS API used only for generated text based on server-calculated aggregates.

## Topics 1–7 coverage added

1. **System integration and enterprise architecture:** this document describes system boundaries, data ownership, external services, integration benefits and tradeoffs. TOGAF and Zachman are architecture methods for planning and documenting an organization; this small app does not claim to implement either framework.
2. **Architecture styles and integration patterns:** documents a modular monolith, client/server split, synchronous REST request/response, and asynchronous outbox publish/subscribe. This is intentionally not deployed as SOA or microservices.
3. **API and web services:** `api.php` offers authenticated GET/POST transaction endpoints; `openapi.yaml` documents request and response contracts. Payloads use JSON and standard HTTP methods. SOAP and Postman collections are not included.
4. **Middleware and messaging:** new writes generate durable outbox records; `worker.php` acts as a CLI subscriber and demonstrates event handling. This educational queue runs in MySQL, not RabbitMQ/Kafka or an ESB. A broker adapter is the next step for a multi-service deployment.
5. **Cloud and containers:** `Dockerfile` and `docker-compose.yml` run the PHP and MySQL services in containers; `k8s/deployment.yaml` is a starting Deployment and Service manifest. Kubernetes needs an externally provisioned MySQL service and Kubernetes Secret. No public cloud account or deployment is configured.
6. **Security and privacy:** password hashes, sessions, CSRF checks, prepared statements, token hashing/revocation and per-user query scoping are present. The API uses bearer tokens rather than OAuth 2.0/JWT. Deploy behind HTTPS/TLS, use strong secrets, rotate keys, set cookie security flags, rate-limit sign-in/API traffic, and publish a privacy notice before real use. Data-at-rest encryption depends on the database/storage environment.
7. **Database and enterprise integration:** MySQL connectivity and relational schema are provided; `index.php?page=import` supports transactional CSV ETL import and `transactions.csv.php` exports only the signed-in user's rows. The event table provides a synchronization starting point. Replication and legacy-system connectors require environment-specific infrastructure and are not configured here.

## ISO/IEC 25010 review checklist

Use these quality characteristics to evaluate a release: functional suitability (correct totals and ownership), performance efficiency (query plans and pagination), compatibility (API contract and import/export format), usability (clear validation and errors), reliability (backup/restore and outbox retries), security (access control, secrets, HTTPS, logging), maintainability (separated helpers and documented interfaces), and portability (container build and deployment configuration). Record evidence and defects for each before calling the system production-ready.

## Database migration

For an existing database, apply the new `api_tokens` and `integration_events` table definitions from `mts.sql` once. Fresh installations get them when importing the full schema. Keep the database and API behind trusted networks; the example compose credentials are development defaults only.
