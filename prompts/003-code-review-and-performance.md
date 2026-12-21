Please review the current Laravel implementation as a senior engineer would.

Check billing correctness, proration, overage, plan changes, idempotent usage writes, queue chunking, cache invalidation, and dashboard queries. Also check performance for high write volume and 50L+ usage events, including indexes, date filters, N+1 queries, and unnecessary reads on the usage path.

List the issues by severity, then fix them in the code. After the fixes, run the tests and confirm that aggregation, proration, overage, and dashboard behaviour still pass.
