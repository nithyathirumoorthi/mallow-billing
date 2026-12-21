@php
    $usage = $dashboard['current_cycle_usage'];
    $plan = $dashboard['active_plan'];
    $trend = $dashboard['daily_usage_trend'];
    $maxTrend = max(1, collect($trend)->max('units') ?? 1);
    $coords = collect($trend)->values()->map(function ($row, $index) use ($trend, $maxTrend) {
        $x = count($trend) === 1 ? 0 : ($index / (count($trend) - 1)) * 640;
        $y = 168 - (($row['units'] / $maxTrend) * 138);
        return ['x' => round($x, 1), 'y' => round($y, 1)];
    });
    $line = $coords->map(fn ($p) => $p['x'].','.$p['y'])->implode(' ');
    $area = '0,180 '.$line.' 640,180';
    $currency = $dashboard['projected_overage_revenue']['currency'];
    $used = (float) $usage['used_units'];
    $included = max(1, (float) $usage['included_units']);
    $usagePct = round(($used / $included) * 100, 1);
    $usageBar = min(100, $usagePct);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Merchant Dashboard — {{ $merchant->name }}</title>
    <style>
        :root {
            --ink: #08203f;
            --blue: #2563eb;
            --cyan: #06b6d4;
            --violet: #7c3aed;
            --amber: #f59e0b;
            --rose: #e11d48;
            --mint: #10b981;
            --muted: #5b7190;
            --card: rgba(255,255,255,.92);
            --line: rgba(148, 184, 224, .45);
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            min-height: 100vh;
            color: var(--ink);
            font-family: "Segoe UI", Inter, Arial, sans-serif;
            background:
                radial-gradient(circle at 12% 8%, rgba(37,99,235,.28), transparent 28%),
                radial-gradient(circle at 88% 0%, rgba(6,182,212,.22), transparent 26%),
                linear-gradient(180deg, #07162c 0%, #0b2a52 180px, #eef5ff 180px, #f7fbff 100%);
        }
        .shell { max-width: 1180px; margin: 0 auto; padding: 28px 20px 40px; }
        header { display: flex; justify-content: space-between; align-items: flex-end; color: #fff; margin-bottom: 22px; }
        .eyebrow { letter-spacing: .16em; text-transform: uppercase; font-size: 11px; color: #93c5fd; }
        h1 { margin: 6px 0 0; font-size: 1.8rem; }
        header a { color: #dbeafe; text-decoration: none; background: rgba(255,255,255,.08); padding: 8px 12px; border-radius: 999px; }
        .kpis, .split { display: grid; gap: 16px; }
        .kpis { grid-template-columns: repeat(3, 1fr); }
        .split { grid-template-columns: 1.4fr .9fr; margin-top: 16px; }
        .card {
            background: var(--card);
            border: 1px solid var(--line);
            border-radius: 18px;
            padding: 18px 18px 16px;
            box-shadow: 0 18px 40px rgba(8, 32, 63, .08);
        }
        .kpi { position: relative; overflow: hidden; }
        .kpi:before { content: ""; position: absolute; inset: 0 auto 0 0; width: 6px; }
        .kpi.usage:before { background: linear-gradient(var(--blue), var(--cyan)); }
        .kpi.revenue:before { background: linear-gradient(#f59e0b, #f97316); }
        .kpi.plan:before { background: linear-gradient(var(--mint), #34d399); }
        .label { color: var(--muted); font-size: .82rem; margin-bottom: 8px; }
        .value { font-size: 1.55rem; font-weight: 750; letter-spacing: -.02em; }
        .bar { height: 8px; background: #e2e8f0; border-radius: 99px; margin-top: 12px; overflow: hidden; }
        .bar > span { display: block; height: 100%; background: linear-gradient(90deg, var(--blue), var(--cyan)); }
        h2 { margin: 0 0 14px; font-size: 1.02rem; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; color: #1e40af; font-size: .78rem; padding: 8px 8px 10px; border-bottom: 1px solid var(--line); }
        td { padding: 11px 8px; border-bottom: 1px solid #edf2f7; font-size: .93rem; }
        .pct { display: flex; align-items: center; gap: 8px; }
        .mini { flex: 1; height: 7px; background: #e2e8f0; border-radius: 99px; overflow: hidden; }
        .mini > span { display: block; height: 100%; background: linear-gradient(90deg, #38bdf8, #2563eb); }
        .mini.hot > span { background: linear-gradient(90deg, #fb7185, #e11d48); }
        .risk { background: linear-gradient(180deg, #fff1f2, #fff); }
        .risk h2 { color: var(--rose); }
        .pill {
            display: flex; justify-content: space-between; align-items: center;
            background: #fff; border: 1px solid #fecdd3; border-radius: 12px; padding: 10px 12px; margin-bottom: 8px;
        }
        .pill strong { color: var(--rose); }
        .status { background: linear-gradient(180deg, #eff6ff, #fff); }
        .status li { margin: 0 0 10px; color: #1e3a8a; }
        .chart { width: 100%; height: 190px; }
        .note { color: var(--muted); font-size: .78rem; margin-top: 8px; }
        @media (max-width: 900px) { .kpis, .split { grid-template-columns: 1fr; } header { flex-direction: column; align-items: flex-start; gap: 12px; } }
    </style>
</head>
<body>
<div class="shell">
    <header>
        <div>
            <div class="eyebrow">Merchant dashboard</div>
            <h1>{{ $merchant->name }}</h1>
        </div>
        <a href="{{ url('/') }}">All merchants</a>
    </header>

    <div class="kpis">
        <section class="card kpi usage">
            <div class="label">Current cycle usage</div>
            <div class="value">{{ number_format($usage['used_units']) }} / {{ number_format($usage['included_units']) }}</div>
            <div class="bar"><span style="width: {{ $usageBar }}%"></span></div>
            <div class="note">{{ $usagePct }}% of pooled allowance used</div>
        </section>
        <section class="card kpi revenue">
            <div class="label">Projected overage revenue</div>
            <div class="value">{{ $currency }} {{ number_format((float) $dashboard['projected_overage_revenue']['amount'], 2) }}</div>
            <div class="note">Run-rate projection for the current cycle</div>
        </section>
        <section class="card kpi plan">
            <div class="label">Active plan</div>
            <div class="value">
                @if ($plan)
                    {{ $plan['name'] }} · {{ ucfirst($plan['billing_cycle']) }}
                @else
                    No active plan
                @endif
            </div>
            @if ($plan && $plan['other_plan_count'] > 0)
                <div class="note">+ {{ $plan['other_plan_count'] }} other active plan{{ $plan['other_plan_count'] === 1 ? '' : 's' }}</div>
            @endif
        </section>
    </div>

    <div class="split">
        <section class="card">
            <h2>Top 5 customers by usage this cycle</h2>
            <table>
                <thead>
                    <tr><th>Customer</th><th>Usage</th><th>% of allowance</th></tr>
                </thead>
                <tbody>
                @forelse ($dashboard['top_customers_by_usage'] as $row)
                    @php $pct = $row['allowance_percent'] ?? 0; @endphp
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td>{{ number_format($row['usage_units']) }}</td>
                        <td>
                            <div class="pct">
                                <div class="mini {{ $pct > 100 ? 'hot' : '' }}"><span style="width: {{ min(100, $pct) }}%"></span></div>
                                <span>{{ $row['allowance_percent'] !== null ? $row['allowance_percent'].'%' : '—' }}</span>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="3">No usage recorded this cycle.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
        <section class="card risk">
            <h2>Churn risk · usage down more than 50%</h2>
            @forelse ($dashboard['churn_risk_customers'] as $row)
                <div class="pill">
                    <span>{{ $row['name'] }}</span>
                    <strong>{{ $row['drop_percent'] }}% drop</strong>
                </div>
            @empty
                <p class="note">No customers currently match the churn-risk rule.</p>
            @endforelse
        </section>
    </div>

    <div class="split">
        <section class="card">
            <h2>Daily usage trend · last 30 days</h2>
            <svg class="chart" viewBox="0 0 640 180" role="img" aria-label="Daily usage trend">
                <defs>
                    <linearGradient id="fill" x1="0" x2="0" y1="0" y2="1">
                        <stop offset="0%" stop-color="#2563eb" stop-opacity=".35"/>
                        <stop offset="100%" stop-color="#2563eb" stop-opacity="0"/>
                    </linearGradient>
                </defs>
                <polygon points="{{ $area }}" fill="url(#fill)"></polygon>
                <polyline fill="none" stroke="#1d4ed8" stroke-width="3" points="{{ $line }}"></polyline>
            </svg>
        </section>
        <section class="card status">
            <h2>System status</h2>
            <ul>
                <li>Plan pricing cache: {{ $dashboard['system_status']['plan_cache_store'] }}, TTL {{ (int) ($dashboard['system_status']['plan_cache_ttl_seconds'] / 60) }}m</li>
                <li>Nightly aggregation: queued, chunked {{ number_format($dashboard['system_status']['aggregation_chunk_size']) }} customers/batch</li>
                <li>Usage endpoint: {{ $dashboard['system_status']['usage_rate_limit_per_minute'] }} requests/min per merchant</li>
            </ul>
        </section>
    </div>
</div>
</body>
</html>
