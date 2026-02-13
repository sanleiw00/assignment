# AlertHub

Multi-tenant alert management platform. Organizations receive webhook events from external services (GitHub, Stripe, monitoring tools), process them through configurable rules, and deliver notifications to subscribers.

## Quick Start

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate:fresh --seed
php artisan serve
```

Visit `http://127.0.0.1:8000` to see all available endpoints.

## Run Tests

```bash
php artisan test          # all 48 tests
```

## Run Full Demo

With the server running in one terminal, open another and run:

```bash
bash demo.sh
```

This runs an automated 3-part verification:
1. **Working demo** — tenant auth, isolation, webhook send, notification trace, deduplication
2. **Bug fix regression tests** — AH-101 through AH-105
3. **Full test suite** — 48 tests, 89 assertions

![Demo Output](Screenshot%20for%20Demo.png)

---

## API Endpoints

All endpoints require `Authorization: Bearer {api_token}` unless marked public.

| Method | Endpoint | Description |
|--------|----------|-------------|
| `GET` | `/api/projects` | List projects |
| `POST` | `/api/projects` | Create project |
| `GET` | `/api/projects/{id}` | Project detail (`?includes=subscribers,alert_rules,notifications,webhook_sources`) |
| `PUT` | `/api/projects/{id}` | Update project |
| `GET` | `/api/projects/{id}/subscribers` | List subscribers (paginated) |
| `POST` | `/api/projects/{id}/subscribers` | Create subscriber |
| `GET` | `/api/projects/{id}/notifications` | List notifications (filter: `status`, `channel`, `subscriber_id`, `from`, `to`) |
| `GET` | `/api/projects/{id}/alert-rules` | List alert rules |
| `POST` | `/api/projects/{id}/alert-rules` | Create alert rule |
| `POST` | `/api/projects/{id}/webhook-sources` | Register webhook source |
| `POST` | `/api/webhooks/{uuid}/{source_key}` | **Public** — receive webhook, returns `202` |

**Seeded API tokens:**
- Acme Corp: `acme-api-token-xxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxxx`
- Globex Inc: `globex-api-token-yyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyyy`

---

## Architecture

### Data Model

```
Organization (tenant, identified by API token)
  └── Project
        ├── Subscriber
        ├── AlertRule
        ├── Notification
        └── WebhookSource
```

### Webhook Processing Pipeline (Chain of Responsibility)

```
Webhook → DeduplicationHandler → ValidationHandler → SubscriberMatchHandler
          → RuleEvaluationHandler → NotificationDispatchHandler
```

Each handler returns `CONTINUE`, `QUIT`, or `SKIP_TO_DISPATCH`. Easy to extend with new handlers.

### Event System

`Notification` creation fires `NotificationCreated`, handled by 3 ordered listeners:

1. `UpdateSubscriberStats` — increment count + update last_notified_at
2. `CheckEscalation` — escalate if threshold exceeded (10 in 60min)
3. `RecordAlertMetrics` — record in MetricsAggregator

### Queue Jobs

- `ProcessWebhookEvent` — runs the pipeline, `ShouldBeUnique` by payload hash
- `SendNotification` — delivers notification, 3 retries with backoff

---

## Legacy Module (AlertMetrics)

Integrated from `packages/alert-metrics/src/` under the `AlertMetrics` namespace.

| Component | Wired Into |
|-----------|-----------|
| `SubscriberResolver` | `SubscriberMatchHandler` in pipeline |
| `MetricsAggregator` | `RecordAlertMetrics` listener |
| `EngagementScorer` | `SubscriberResource` API responses |
| `DigestScheduler` | Available for scheduled digest commands |
| `MetricsServiceProvider` | Registered in `bootstrap/providers.php` |

### Bug Fixes (5 tickets)

Full root cause analysis in [`BUG_REPORT.md`](BUG_REPORT.md).

| Ticket | Bug | Fix |
|--------|-----|-----|
| AH-101 | Metrics counts all projects | Added `$projectId` param to scope queries + cache keys |
| AH-102 | Monitoring webhooks create duplicate subscribers | Lookup by email OR external_id; scope lock key per project+identifier |
| AH-103 | Digest window always null | Fixed listener order: `GenerateDigestId` before `CalculateDigestWindow` |
| AH-104 | Only first digest runs per subscriber | Include alert IDs hash in `uniqueId()` |
| AH-105 | Engagement score changes after digest runs | Include context (`realtime`/`digest`) in cache key |

---

## Project Structure

```
app/
├── Events/NotificationCreated.php
├── Http/
│   ├── Controllers/Api/          # 6 API controllers
│   ├── Middleware/ResolveTenant.php
│   └── Resources/                # 6 API resources with conditional includes
├── Jobs/                         # ProcessWebhookEvent, SendNotification
├── Listeners/                    # UpdateSubscriberStats, CheckEscalation, RecordAlertMetrics
├── Models/                       # Organization, Project, Subscriber, AlertRule, Notification, WebhookSource
└── Pipeline/
    ├── Handler.php               # Abstract base handler
    ├── HandlerResult.php         # CONTINUE / QUIT / SKIP_TO_DISPATCH enum
    ├── Pipeline.php              # Chain runner
    └── Handlers/                 # 5 concrete handlers

packages/alert-metrics/src/       # Legacy module (with bug fixes)

tests/
├── Feature/Api/                  # API + tenant isolation tests
├── Feature/BugFixes/             # One test class per bug (AH-101 to AH-105)
├── Feature/EventListenerTest.php # Listener ordering + escalation
└── Unit/Pipeline/                # Pipeline pattern + handler tests
```

---

## Design Decisions

1. **Pipeline extensibility** — New handlers extend `Handler` and are added to the chain. No other code changes needed.
2. **Tenant isolation** — All queries go through `$org->projects()->findOrFail()`. No global scopes that could be accidentally bypassed.
3. **Conditional includes** — `?includes=` parameter with `whenLoaded()` avoids N+1 queries while keeping default responses lean.
4. **Listener ordering** — Explicit `Event::forget()` + `Event::listen()` in `booted()` callback to guarantee order over Laravel's auto-discovery.
5. **Legacy package isolation** — Kept in own namespace. Bug fixes applied with clear `FIX AH-XXX` comments in-place.
