# Mallow — Subscription Billing & Usage Metering

Multi-tenant backend that records customer usage, aggregates it daily, and invoices base price plus overage at cycle end. Built with Laravel 12 (PHP 8.2).

## Assumptions

These were not fully specified in the brief; they are the working rules of this implementation.

1. **Billing cycles are calendar cycles in the merchant timezone** (UTC by default). Monthly plans bill the 1st through the last day of the month. Yearly plans bill 1 Jan–31 Dec. A subscription that starts mid-cycle is prorated against the full calendar cycle, which is why mid-cycle start needs proration.
2. **Days are inclusive.** A January cycle has 31 days. Starting on 16 Jan bills 16 days.
3. **Plan prices are snapshotted** onto `subscription_plan_segments` at subscribe/change time. Later catalog edits do not rewrite an in-flight cycle.
4. **A plan change takes effect on the effective date.** The previous segment ends the day before. Same-day changes replace the open segment.
5. **Included units are prorated per segment and pooled** for the cycle. Unused allowance from one segment covers usage in another.
6. **Overage uses the rate of the last plan segment in the billed window.** Documented trade-off: simpler invoices; a production system could split overage by the plan active on each usage day.
7. **Money is stored to 4 decimal places** and calculated with decimal arithmetic. Currency defaults to USD.
8. **One active subscription per customer.** Usage is rejected if none exists.
9. **Late usage after invoice issue is still recorded**, but issued invoices are not auto-adjusted in this exercise.
10. **Dashboard “this month” is calendar month-to-date.** Churn risk compares month-to-date usage with the same day-range in the previous month, so a partial current month is not compared with a full previous month.
11. **Projected overage** extrapolates usage-to-date across the remaining billable days of the current cycle, then applies the same proration/overage calculator used for invoices.
12. **50 lakh (50L) means 5,000,000+ usage-event rows.**

## Setup

Requirements: PHP 8.2+, Composer, MySQL/MariaDB (XAMPP is fine). SQLite is used by the test suite.

```bash
composer install
copy .env.example .env   # Windows
php artisan key:generate
```

Create the database, then:

```bash
php artisan migrate --seed
php artisan serve
```

Seeded merchant API token: `mallow_demo_token_acme`

Open `http://127.0.0.1:8000` for the merchant list and dashboard UI.

Repository: `https://github.com/nithyathirumoorthi/mallow-billing` (private). Share it with the reviewers from GitHub **Settings → Collaborators**.

Queue worker (needed for aggregation/invoice commands unless `QUEUE_CONNECTION=sync`):

```bash
php artisan queue:work
php artisan billing:aggregate-daily
php artisan billing:generate-invoices
```

The scheduler runs daily aggregation at 00:30 and monthly invoices on the 1st at 01:15.

## API

Authenticate merchant routes with `Authorization: Bearer <token>`.

### `POST /usage`

Records a usage event. Safe to retry.

Headers:

- `Authorization: Bearer mallow_demo_token_acme`
- `Idempotency-Key: unique-client-key` (or send `idempotency_key` in the body)

```json
{
  "customer_id": 1,
  "quantity": 1,
  "occurred_at": "2026-12-21T10:00:00Z"
}
```

- `201` first write
- `200` duplicate retry (`duplicate: true`) — quantity is not counted again
- Rate limit: 300 requests/minute per merchant (`USAGE_RATE_LIMIT_PER_MINUTE`)

The write path is intentionally small: validate, insert the event, increment the daily aggregate. Unique `(merchant_id, idempotency_key)` makes concurrent retries safe.

### `GET /merchants/{id}/dashboard`

Requires the merchant token as `Authorization: Bearer <token>` or `?token=`. Returns JSON when `Accept: application/json`, otherwise the HTML dashboard. The token must belong to `{id}`.

Payload:

- current cycle usage versus included allowance
- projected overage revenue for the current cycle
- active plan
- top 5 customers by usage this cycle, including percent of allowance
- customers whose usage dropped more than 50% month-over-month
- daily usage trend for the last 30 days
- informational system status

### Supporting routes

- `POST /plans`, `PATCH /plans/{plan}`
- `POST /subscriptions`
- `POST /subscriptions/{subscription}/change-plan`

## Schema

Normalized tenant model:

| Table | Role |
| --- | --- |
| `merchants` | Tenant + hashed API token |
| `plans` | Catalog: base price, cycle, included units, overage rate |
| `customers` | Belong to one merchant |
| `subscriptions` | Customer ↔ current plan |
| `subscription_plan_segments` | Plan history and price snapshots for proration |
| `usage_events` | Append-only high-volume facts |
| `daily_usage_aggregates` | Read model for billing and dashboard |
| `invoices` / `invoice_line_items` | Cycle bills |

Indexes that matter:

- `usage_events (merchant_id, idempotency_key)` unique — idempotent writes
- `usage_events (customer_id, usage_date)` — per-customer daily aggregation
- `usage_events (merchant_id, usage_date)` and `(usage_date, customer_id)` — merchant/day scans
- `daily_usage_aggregates (customer_id, usage_date)` unique
- `daily_usage_aggregates (merchant_id, usage_date)` — dashboard month sums
- `invoices (subscription_id, cycle_start)` unique — invoice generation is idempotent
- `subscriptions (merchant_id, status)`, `customers (merchant_id, email)`

### 50L+ usage events

At 5 million+ rows, `usage_events` should stay append-only and narrow. Billing and dashboards read `daily_usage_aggregates`, which grows with customers × days, not with raw events.

What I would add in production, beyond this exercise schema:

1. **Monthly RANGE partitioning** on `usage_date`. MySQL/MariaDB require the partition key in every unique index, so the idempotency unique key would become `(usage_date, merchant_id, idempotency_key)`.
2. **Drop or archive partitions** older than the retention window after aggregation and invoice close. Raw events are then an audit log, not the reporting store.
3. **Avoid `SELECT *` and offset pagination** on events. Aggregation already keyset-chunks by `customer_id`.
4. **Hot counters in Redis** (`INCRBY` per customer/day) with periodic flush, if write QPS outgrows a single primary. The unique event insert remains the idempotency source of truth.
5. **Read replica** for dashboard queries.
6. Optional denormalization: keep `merchant_id` on events/aggregates/invoices (already done) so tenant filters never join back to customers.

MariaDB 10.4 in local XAMPP can partition, but the unique-key rebuild is omitted here so SQLite tests and local MySQL share one migration.

## Aggregation and invoicing

`billing:aggregate-daily` queues `AggregateDailyUsageJob`, which keyset-chunks customer ids for that date (default 500) and dispatches `AggregateCustomerDailyUsageJob`. Each chunk recomputes `SUM(quantity)` from events and upserts the daily aggregate. Events are the source of truth; the write path also increments the aggregate so dashboards are not a day behind.

`billing:generate-invoices` queues `GenerateCycleInvoicesJob`, which chunks subscriptions that overlap the cycle and dispatches `GenerateSubscriptionInvoiceJob`. Each invoice:

1. Builds the billable window: `max(cycle start, started_on)` through `min(cycle end, cancelled_on)`.
2. Prorates each plan segment by inclusive days / cycle days.
3. Sums usage from daily aggregates.
4. Charges `max(0, usage - prorated included) * overage rate`.

Re-running invoice generation for the same subscription and cycle returns the existing invoice.

## Caching and invalidation

Plan/pricing lookups go through `PlanCache` (`plan:{id}`, TTL 1 hour). Array cache is the default so the exercise runs without Redis; set `CACHE_STORE=redis` in production.

Invalidation:

- `PlanObserver` forgets `plan:{id}` and the merchant dashboard key on plan save/delete.
- Plan create/update endpoints also forget the plan key.
- Invoice generation forgets the merchant dashboard key.
- Dashboard responses are cached for 60 seconds (`merchant:{id}:dashboard`). Usage writes do **not** bust this cache on every event; a one-minute TTL is the freshness bound under high write volume.
- TTL remains a safety net if a process dies after a DB write and before invalidation.

Price snapshots on segments mean a stale plan cache cannot change an already-open subscription’s billed rates. Cache is used for new subscriptions and catalog reads.

## Tests

```bash
php artisan test
```

Coverage includes:

- full-cycle base, overage, exact allowance, zero usage
- mid-cycle start proration
- last-day-of-cycle proration
- mid-cycle plan change with pooled allowance
- daily aggregation reconciliation
- invoice idempotency
- usage idempotency and rate limiting
- dashboard top customers, projected overage, churn risk

## Architecture

```text
POST /usage
  -> merchant token + rate limit
  -> insert usage_events (unique idempotency key)
  -> increment daily_usage_aggregates

Nightly
  -> AggregateDailyUsageJob chunks customers
  -> reconciles aggregates from usage_events

Cycle end
  -> GenerateCycleInvoicesJob chunks subscriptions
  -> BillingCalculator applies proration + overage
  -> invoices + line items
```

The write path stays small. Billing and the dashboard read daily aggregates, not raw events.

## Demo walkthrough

```bash
php artisan migrate --seed
php artisan serve
```

1. Open `http://127.0.0.1:8000`.
2. Open the Acme Metering dashboard with token `mallow_demo_token_acme`.
3. Post the same usage payload twice with one `Idempotency-Key`. The second call returns `duplicate: true`.
4. Generate last month's invoices:

```bash
php artisan billing:generate-invoices 2026-11-15
php artisan queue:work --stop-when-empty
```

## Security and tenancy

- Merchant API tokens are stored as SHA-256 hashes.
- Usage, plan, and subscription routes require the merchant bearer token.
- The dashboard requires the same token and rejects a token that belongs to another merchant.
- Usage is rejected when the customer does not belong to the authenticated merchant.

## Performance notes

- Usage writes insert one event and increment one daily aggregate. They do not scan historical events.
- Date filters compare `usage_date` directly so the `(customer_id, usage_date)` and `(merchant_id, usage_date)` indexes can be used.
- Dashboard projected overage loads cycle usage once, then calculates per subscription in memory.
- Churn-risk customers are loaded in one query after the aggregate comparison.
- Aggregation and invoicing keyset-chunk by id, default 500, so a large tenant is processed in bounded jobs.

## Evaluation checklist

| Brief requirement | Status |
| --- | --- |
| Normalized indexed schema and 50L+ notes | Done |
| Idempotent `POST /usage` | Done |
| Queued chunked aggregation and invoicing | Done |
| Plan/pricing cache and invalidation docs | Done |
| Dashboard: top 5, projected overage, churn risk | Done |
| Usage rate limiting | Done |
| Aggregation, proration, and overage tests | Done |
| README assumptions | Done |
| `/prompts` log | Done |
| Private GitHub repository | Done |

## Failure handling

- Duplicate usage retries return the original event and do not increment usage again.
- Concurrent first writes rely on the unique `(merchant_id, idempotency_key)` index.
- Invoice generation returns the existing invoice if the cycle was already billed.
- Late usage after invoice issue is stored, but the issued invoice is not rewritten in this exercise.

## Reviewer guide

A short evaluation path is in [`docs/REVIEWER_GUIDE.md`](docs/REVIEWER_GUIDE.md).

## Prompt log

The prompt log, in order, is in [`prompts/`](prompts/).

## Review docs

- Reviewer guide: [`docs/REVIEWER_GUIDE.md`](docs/REVIEWER_GUIDE.md)
- Gap analysis: [`docs/GAP_ANALYSIS.md`](docs/GAP_ANALYSIS.md)
- Coverage and pending work: [`docs/COVERAGE.md`](docs/COVERAGE.md)
