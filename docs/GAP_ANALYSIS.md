<div style="font-family:Segoe UI,Arial,sans-serif;background:linear-gradient(135deg,#071526 0%,#0b3a73 100%);color:#e8f1ff;padding:28px 32px;border-radius:16px;">
  <div style="letter-spacing:.18em;font-size:12px;color:#93c5fd;text-transform:uppercase;">Mallow · Review</div>
  <h1 style="margin:8px 0 6px;color:#ffffff;font-size:32px;">Gap Analysis</h1>
  <p style="margin:0;color:#c7ddf8;max-width:860px;line-height:1.55;">
    Checked against the take-home brief on 21 Dec 2026. Functional requirements, dashboard auth, cache keys, and the prompt log are in place. Remaining items are production-hardening choices.
  </p>
</div>

<br>

<div style="font-family:Segoe UI,Arial,sans-serif;display:flex;gap:12px;flex-wrap:wrap;">
  <div style="background:#0b1f3a;color:#fff;padding:14px 18px;border-radius:12px;border:1px solid #2563eb;min-width:160px;">
    <div style="color:#93c5fd;font-size:12px;">FUNCTIONAL REQS</div>
    <div style="font-size:26px;">7 / 7 built</div>
  </div>
  <div style="background:#0b1f3a;color:#fff;padding:14px 18px;border-radius:12px;border:1px solid #2563eb;min-width:160px;">
    <div style="color:#93c5fd;font-size:12px;">TESTS</div>
    <div style="font-size:26px;">20 passed</div>
  </div>
  <div style="background:#0b1f3a;color:#fff;padding:14px 18px;border-radius:12px;border:1px solid #2563eb;min-width:160px;">
    <div style="color:#93c5fd;font-size:12px;">OPEN GAPS</div>
    <div style="font-size:26px;">3 hardening</div>
  </div>
</div>

<br>

## Verdict

The seven functional requirements are implemented. Dashboard cache keys match, the dashboard requires the merchant token, and `/prompts` stores the prompt log in order. Remaining gaps are production-hardening items, documented rather than hidden.

## Remaining hardening gaps

| # | Gap | Severity | Why it matters | Status |
| --- | --- | --- | --- | --- |
| 1 | Usage events are not partitioned | Medium | README documents 50L+ partitioning, but the migration does not apply it so SQLite tests and local MariaDB share one schema | Documented only |
| 2 | No customer-create API | Low | Customers can be seeded, but a reviewer cannot create one over HTTP | Open |
| 3 | Subscription cancel flow is incomplete | Low | `cancelled_on` is billed if present, but there is no cancel endpoint | Open |

## Closed during review

- Dashboard cache invalidation now uses `merchant:{id}:dashboard`, matching the read key
- `GET /merchants/{id}/dashboard` requires the merchant token
- Dashboard UI uses the blue theme
- Prompt log saved in `/prompts`, in order

## Ambiguities already handled

These were gaps in the brief, not in the code. They are documented in `README.md`.

- Calendar-month cycles vs anniversary cycles
- Inclusive day counting
- Plan-change timing and pooled allowance
- Overage rate after a plan change
- Month-to-date churn comparison
- Run-rate projection for current-cycle overage
- 50L interpreted as 5,000,000 rows

## What is covered

- `POST /usage` exists, is idempotent, and is rate-limited
- Aggregation and invoice jobs are queued and chunked
- Proration and overage tests exist
- Plan cache and invalidation strategy are implemented and documented
- Dashboard returns top 5 usage, projected overage, and >50% MoM drop
