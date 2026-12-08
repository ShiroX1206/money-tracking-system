# Topics 1–2 architecture deliverables

These diagrams describe the current educational system. They are architecture artifacts for this project, not a claim that the code is a full enterprise TOGAF or Zachman implementation.

## Enterprise architecture layers

```mermaid
flowchart TB
  subgraph B[Business]
    U[Personal finance user]
    UC[Record transactions, set budgets, review savings]
  end
  subgraph D[Data]
    DB[(MySQL: users, categories, transactions, budgets, savings)]
    O[(Integration event outbox and metrics projection)]
  end
  subgraph A[Application]
    WEB[PHP web application]
    API[JSON API surface]
    WK[CLI event subscriber]
    AI[Optional AI report and assistant]
  end
  subgraph T[Technology]
    AP[Apache and PHP 8.2]
    MYSQL[MySQL 8]
    DOCKER[Docker Compose]
    K8S[Kubernetes starter manifest]
  end
  U --> UC --> WEB
  WEB --> DB
  API --> DB
  WEB --> O
  API --> O
  O --> WK --> DB
  WEB -. optional HTTPS request .-> AI
  AP --> WEB
  MYSQL --> DB
  DOCKER -. packages .-> AP
  DOCKER -. packages .-> MYSQL
  K8S -. deployment starter .-> AP
```

## TOGAF ADM learning map

| ADM phase | MTS project artifact |
|---|---|
| Preliminary | Scope: personal finance tracking for an individual user; principles: data ownership, least privilege, simple interfaces. |
| A: Architecture Vision | Business and system-layer diagram above; goals and stakeholders. |
| B: Business Architecture | User journeys: capture income/expense, establish budget, review monthly overview. |
| C: Information Systems Architecture | `database/mts.sql`, API contract, and ownership boundaries for user financial data. |
| D: Technology Architecture | PHP/Apache/MySQL runtime, Docker Compose, Kubernetes starting point. |
| E–F: Opportunities, solutions, migration | Move from a single app to separately deployed API/worker only when scaling and operational needs justify it. |
| G: Implementation Governance | Review access control, migrations, backups, API contract and quality checklist before release. |
| H: Change Management | Version the API and schema; review changed requirements and update the diagrams. |

This is a course mapping to the ADM phases, not a certified TOGAF repository or full enterprise architecture practice.

## Zachman perspective matrix (selected cells)

| Perspective | What (data) | How (function) | Where (network) | Who (people) | When (time) | Why (motivation) |
|---|---|---|---|---|---|---|
| Planner | Financial records | Track and review money | Local web deployment | User | Monthly | Improve visibility |
| Owner | Income, expense, goals | Add, import, summarize | Browser to application | Account owner | Transaction date and report month | Budget decisions |
| Designer | Relational entities and JSON events | Web forms, REST, outbox | PHP app, MySQL, optional AI API | Authenticated user and integrations | Synchronous requests and queued processing | Reliable, private records |
| Builder | MySQL tables and API payloads | PHP handlers and CLI worker | Apache, Docker, optional Kubernetes | User ID and bearer token | SQL dates and event timestamps | Working educational system |

The matrix is intentionally scoped to the application; an organization-wide Zachman model needs stakeholder and business information beyond this repository.

## UML interaction sketch

```mermaid
sequenceDiagram
  actor User
  participant Web as PHP web app
  participant DB as MySQL
  participant Worker as Event subscriber
  User->>Web: Submit transaction form
  Web->>DB: Save transaction and outbox event in one transaction
  DB-->>Web: Commit
  Web-->>User: Success redirect
  Worker->>DB: Lock pending event
  Worker->>DB: Update integration metrics projection
  Worker->>DB: Mark event processed
```

## Sample reflection

This project shows that integration is more than connecting one database to one application. The JSON API gives another program a defined way to exchange transaction data, while the event outbox separates a successful user action from later subscriber work. Keeping the application as one deployable PHP system makes the first version easier to understand and operate. It also means the code does not yet demonstrate independent SOA or microservice deployments. A future version could route events through RabbitMQ, add a legacy data adapter, and evaluate the system against ISO/IEC 25010 using recorded test evidence. Financial data needs particular care: access should be limited to its owner, external AI use must be clearly disclosed, and backups and retention practices should be decided before real users rely on the system.
