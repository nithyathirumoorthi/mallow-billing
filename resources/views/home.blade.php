<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Mallow Billing</title>
    <style>
        body {
            margin: 0; min-height: 100vh; color: #08203f;
            font-family: "Segoe UI", Inter, Arial, sans-serif;
            background:
                radial-gradient(circle at 10% 0%, rgba(37,99,235,.28), transparent 30%),
                linear-gradient(180deg, #07162c 0%, #0b2a52 220px, #eef5ff 220px);
        }
        main { max-width: 860px; margin: 0 auto; padding: 48px 20px; }
        h1 { color: #fff; font-size: 2.2rem; margin: 0 0 8px; }
        .lead { color: #dbeafe; }
        .card {
            background: rgba(255,255,255,.94); border: 1px solid rgba(148,184,224,.45);
            border-radius: 18px; padding: 18px 20px; margin-top: 14px;
            box-shadow: 0 18px 40px rgba(8,32,63,.08);
        }
        code { background: #dbeafe; padding: 2px 6px; border-radius: 6px; }
        input, button { padding: 9px 12px; border-radius: 10px; }
        input { border: 1px solid #cbd5e1; width: min(68%, 100%); }
        button { background: #2563eb; color: #fff; border: 0; cursor: pointer; }
        .row { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
    </style>
</head>
<body>
<main>
    <h1>Subscription billing</h1>
    <p class="lead">Usage metering, proration, overage invoices, and merchant dashboards.</p>
    <div class="card">
        <p>API token for the seeded merchant: <code>mallow_demo_token_acme</code></p>
        @forelse ($merchants as $merchant)
            <form method="get" action="{{ url('/merchants/'.$merchant->id.'/dashboard') }}" style="margin-top: 12px;">
                <strong>{{ $merchant->name }}</strong>
                <div class="row">
                    <input name="token" value="mallow_demo_token_acme" aria-label="Merchant API token">
                    <button type="submit">Open dashboard</button>
                </div>
            </form>
        @empty
            <p>No merchants yet. Run <code>php artisan migrate --seed</code>.</p>
        @endforelse
    </div>
</main>
</body>
</html>
