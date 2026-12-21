<?php

return [
    'currency' => env('BILLING_CURRENCY', 'USD'),
    'usage_rate_limit_per_minute' => (int) env('USAGE_RATE_LIMIT_PER_MINUTE', 300),
    'plan_cache_ttl_seconds' => (int) env('PLAN_CACHE_TTL_SECONDS', 3600),
    'dashboard_cache_ttl_seconds' => (int) env('DASHBOARD_CACHE_TTL_SECONDS', 60),
    'aggregation_chunk_size' => (int) env('AGGREGATION_CHUNK_SIZE', 500),
    'invoice_chunk_size' => (int) env('INVOICE_CHUNK_SIZE', 200),
];
