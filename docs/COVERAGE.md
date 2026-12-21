<div style="font-family:Segoe UI,Arial,sans-serif;background:#071526;color:#e8f1ff;padding:28px 32px;border-radius:16px;border:1px solid #1d4f91;">
  <div style="letter-spacing:.18em;font-size:12px;color:#7eb6ff;text-transform:uppercase;">Mallow · Checklist</div>
  <h1 style="margin:8px 0 6px;color:#ffffff;font-size:32px;">Coverage & Pending Work</h1>
  <p style="margin:0;color:#b9d4f5;max-width:820px;line-height:1.55;">
    All seven functional requirements and the mandatory prompt log are implemented. Optional production hardening remains listed below.
  </p>
</div>

<br>

## Brief coverage

| Brief point | Covered? | Evidence |
| --- | --- | --- |
| Merchants / tenants | Yes | `merchants` table, hashed API token |
| Plans: name, base price, cycle, included units, overage rate | Yes | `plans` + price snapshots on segments |
| Customers subscribe to a merchant plan | Yes | `SubscriptionService::subscribe` and `POST /subscriptions` |
| Usage events per customer per day, high write volume | Yes | append-only `usage_events`, daily aggregates |
| Cycle-end invoice: base + overage | Yes | `InvoiceGenerator` + `BillingCalculator` |
| Proration if subscription started mid-cycle | Yes | inclusive day proration, tested |
| Plan change during a cycle | Yes | `POST /subscriptions/{id}/change-plan`, tested |
| 1. Normalized indexed schema + 50L+ notes | Yes | migration indexes + README partitioning notes |
| 2. `POST /usage` high throughput + idempotent | Yes | unique `(merchant_id, idempotency_key)`, retry returns 200 |
| 3. Queued chunked aggregation + cycle-end invoice job | Yes | `AggregateDailyUsageJob`, `GenerateCycleInvoicesJob` |
| 4. Cache plan/pricing + invalidation docs | Yes | `PlanCache`, `PlanObserver`, README |
| 5. Dashboard: top 5, projected overage, churn risk | Yes | `GET /merchants/{id}/dashboard` JSON and HTML |
| 6. Rate limit usage endpoint | Yes | `throttle:usage`, 429 test |
| 7. Tests for aggregation, proration, overage | Yes | 20 tests |
| Suggested dashboard UI | Yes | three required panels plus cycle usage, plan, trend, and status |
| README assumptions | Yes | 12 documented assumptions |
| `/prompts` log | Yes | five prompts in `prompts/`, in order |
| Private GitHub repo | Yes | `nithyathirumoorthi/mallow-billing` |

## Optional remaining work

1. Customer create API
2. Cancel subscription API
3. Live monthly partitioning on `usage_events`
4. Redis instead of array cache

## Test status

`php artisan test` covers:

- full cycle under allowance
- overage
- exact allowance
- zero usage
- mid-cycle start proration
- last-day proration
- plan-change proration
- daily aggregation reconciliation
- invoice idempotency
- usage retry idempotency
- rate limiting
- dashboard top customers, projected overage, churn risk
- dashboard token requirement

## Short answer

**Are all points covered?** Functional points: yes. Prompt log: yes.  
**Any pending?** Only optional hardening: customer create, cancel subscription, live partitioning, and Redis.
