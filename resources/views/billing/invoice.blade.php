<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Invoice {{ $invoice->number }} · {{ config('tradepilot.name') }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body { margin: 0; background: #f1f5f9; color: #0f172a; font: 14px/1.5 ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; }
        .page { max-width: 760px; margin: 24px auto; background: #fff; border: 1px solid #e2e8f0; border-radius: 16px; padding: 32px; }
        h1 { margin: 0; font-size: 22px; }
        .muted { color: #64748b; }
        .row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 24px; }
        th, td { padding: 10px 8px; border-bottom: 1px solid #e2e8f0; text-align: left; vertical-align: top; }
        th { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: #64748b; font-weight: 600; }
        .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .total td { font-weight: 700; border-bottom: 0; font-size: 16px; }
        .badge { display: inline-block; padding: 2px 10px; border-radius: 999px; background: #dcfce7; color: #166534; font-size: 12px; font-weight: 600; }
        .actions { max-width: 760px; margin: 0 auto; text-align: right; padding: 0 16px; }
        button { font: inherit; border: 1px solid #cbd5e1; background: #fff; border-radius: 10px; padding: 6px 14px; cursor: pointer; }
        @media (max-width: 640px) { .page { margin: 0; border-radius: 0; border-left: 0; border-right: 0; padding: 20px 16px; } }
        @media print { body { background: #fff; } .page { border: 0; margin: 0; } .actions { display: none; } }
    </style>
</head>
<body>
    <div class="actions"><p><button type="button" onclick="window.print()">Print / save as PDF</button></p></div>
    <main class="page">
        <div class="row">
            <div>
                <h1>{{ config('tradepilot.name') }}</h1>
                <p class="muted">Invoice / receipt @if ($supportEmail)· {{ $supportEmail }}@endif</p>
            </div>
            <div style="text-align:right">
                <p><strong>{{ $invoice->number }}</strong><br>
                <span class="badge">{{ $invoice->status->label() }}</span></p>
            </div>
        </div>

        <div class="row" style="margin-top:24px">
            <div>
                <p class="muted" style="margin:0">Billed to</p>
                <p style="margin:0"><strong>{{ $customer->name }}</strong><br>{{ $customer->email }}</p>
            </div>
            <div style="text-align:right">
                <p class="muted" style="margin:0">Paid on</p>
                <p style="margin:0">{{ $invoice->paid_at?->timezone($tz)->format('d M Y H:i') }}</p>
            </div>
        </div>

        <table>
            <thead><tr><th>Description</th><th>Period</th><th class="num">Amount</th></tr></thead>
            <tbody>
                <tr>
                    <td>{{ $invoice->description }}</td>
                    <td>{{ $invoice->period_start?->timezone($tz)->format('d M Y') }} – {{ $invoice->period_end?->timezone($tz)->format('d M Y') }}</td>
                    <td class="num">{{ \App\Support\Money::format($invoice->subtotal, $invoice->currency) }}</td>
                </tr>
                @if ((float) $invoice->discount !== 0.0)
                    <tr><td colspan="2" class="num">Discount{{ $invoice->coupon_code ? ' ('.$invoice->coupon_code.')' : '' }}</td><td class="num">−{{ \App\Support\Money::format($invoice->discount, $invoice->currency) }}</td></tr>
                @endif
                @if ((float) $invoice->tax !== 0.0)
                    <tr><td colspan="2" class="num">Tax</td><td class="num">{{ \App\Support\Money::format($invoice->tax, $invoice->currency) }}</td></tr>
                @endif
                <tr class="total"><td colspan="2" class="num">Total paid</td><td class="num">{{ \App\Support\Money::format($invoice->total, $invoice->currency) }}</td></tr>
            </tbody>
        </table>

        @if ($invoice->paymentRequest)
            <p class="muted" style="margin-top:24px">Paid by {{ $invoice->paymentRequest->methodLabel() }}, transaction ID {{ $invoice->paymentRequest->reference }}, verified {{ $invoice->paymentRequest->reviewed_at?->timezone($tz)->format('d M Y') }}.</p>
        @endif
    </main>
</body>
</html>
