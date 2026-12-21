Be a Senior Laravel Developer
Mini Task — Take-Home Assignment

 Please read the full brief before you start. If anything is ambiguous, use
your best judgment, make a reasonable assumption, and document it in your README — we're as interested in how you handle
ambiguity as in the result.
Brief: Subscription Billing & Usage-Metering System
Design and build a small backend that meters customer usage against a subscription plan and produces billing, for a multi-tenant
SaaS-style scenario.
Scope
• Merchants (tenants), each defining one or more Plans (name, base price, billing cycle, included usage units, overage rate per
unit).
• Customers subscribe to a merchant's plan.
• Usage Events are recorded per customer per day (e.g. API calls) — assume high write volume.
• At cycle end, the system generates an invoice: base price + overage beyond the included allowance, with proration if the
subscription started mid-cycle.
• Customers can change their plan at any point during a billing cycle.
Functional Requirements
1. Design a normalized, indexed schema. Document explicitly how you'd expect it to hold up with 50L+ usage-event rows and
note any denormalization/partitioning you'd consider.
2. POST /usage endpoint to record a usage event. It should be safe to call at high throughput and idempotent (a retried request
must not double-count).
3. A queued, chunked job that aggregates a customer's daily usage and, at cycle end, generates the invoice with correct
proration and overage math.
4. Cache plan/pricing lookups (Redis or array cache is fine for the exercise) and document your invalidation strategy.
5. GET /merchants/{id}/dashboard returning: top 5 customers by usage this month, projected overage revenue for the current
cycle, and customers whose usage dropped >50% month-over-month (churn risk).
6. Basic rate-limiting on the usage endpoint.
7. Tests for the aggregation and billing calculation, including proration and overage edge cases.
Suggested UI Reference (Wireframe)
This is a low-fidelity layout reference for the dashboard — it shows the expected panels and data points so you can visualize
scope before you start. Visual styling is entirely up to you; we're evaluating the schema, aggregation and caching decisions behind
it, not the UI polish.

AI-assisted development is welcome and encouraged for this task — we're as interested in how well you use these tools as in the
output itself. See the Prompt Log requirement below.
What to Submit
• Codebase: a GitHub repo (private, shared with us) containing the full application.
• Prompt Log (mandatory): include the exact prompts you typed into AI-assisted tools (Copilot/Cursor/Claude etc.), word for
word and in the order you used them. Save these in a /prompts folder in your repo. Submissions without the prompt log will
be rejected.
