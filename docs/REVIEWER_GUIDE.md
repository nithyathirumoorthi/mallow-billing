# Reviewer guide

This is a short walkthrough for evaluating the take-home without reading every file first.

## 10-minute review path

1. Read the assumptions at the top of `README.md`.
2. Run `php artisan test`.
3. Open `http://127.0.0.1:8000` and the seeded dashboard.
4. Retry `POST /usage` with the same `Idempotency-Key` and confirm the second response is `duplicate: true`.
5. Run `php artisan billing:generate-invoices 2026-11-15` and `php artisan queue:work --stop-when-empty`.
6. Check `prompts/` for the prompt log, in order.

## What to look at

| Concern | Where |
| --- | --- |
| Schema and indexes | `database/migrations/2026_12_21_000001_create_billing_tables.php` |
| Idempotent usage writes | `app/Services/UsageRecorder.php` |
| Billing math | `app/Services/BillingCalculator.php` |
| Plan-change history | `app/Services/SubscriptionService.php` |
| Chunked jobs | `app/Jobs/` |
| Cache invalidation | `app/Services/PlanCache.php`, `app/Observers/PlanObserver.php` |
| Dashboard queries | `app/Services/DashboardService.php` |
| Edge-case tests | `tests/Unit/BillingCalculatorTest.php`, `tests/Feature/` |

## Demo credentials

- Merchant: Acme Metering
- Token: `mallow_demo_token_acme`
- Dashboard: `/merchants/1/dashboard?token=mallow_demo_token_acme`

## Design choices worth noting

- Usage events are the write model. Daily aggregates are the read model.
- Plan prices are snapshotted onto subscription segments so later catalog edits do not rewrite an open cycle.
- Invoice generation is unique per subscription and cycle start, so the job can be retried.
- Dashboard cache uses a 60-second TTL because usage writes are high volume.
- Date filters compare the `usage_date` column directly so the indexes can be used.

## Known limits

- Partitioning for 50L+ rows is documented, not applied, so SQLite tests and local MariaDB share one migration.
- Issued invoices are not auto-adjusted if a late usage event arrives.
- There is no customer-create or subscription-cancel HTTP endpoint; seed data and the existing subscribe/change-plan routes cover the billing path.
