@php
    use App\Support\Money;
    $r = $report;
    $m = $r['metrics'];
    $cur = $r['currency'];
    $tz = $user->timezone ?: 'UTC';
    $money = fn ($v, $signed = false) => $v === null ? '—' : Money::format($v, $cur, signed: $signed);
    $pct = fn ($v) => $v === null ? '—' : $v.'%';
    $tone = fn ($v) => $v === null ? '' : (str_starts_with((string) $v, '-') ? 'neg' : ((float) $v > 0 ? 'pos' : ''));
    $c = $r['charts'];
    $p = $psychology['metrics'];
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ config('tradepilot.name') }} performance report</title>
<style>
    @page { margin: 28px 32px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9.5px; color: #0f172a; }
    h1 { font-size: 18px; margin: 0; }
    h2 { font-size: 12px; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #e2e8f0; }
    .muted { color: #64748b; }
    .meta td { padding: 1px 10px 1px 0; }
    table { width: 100%; border-collapse: collapse; }
    .grid td { width: 25%; padding: 6px 8px; border: 1px solid #e2e8f0; vertical-align: top; }
    .grid .label { font-size: 8px; text-transform: uppercase; color: #64748b; letter-spacing: .3px; }
    .grid .value { font-size: 13px; font-weight: bold; margin-top: 2px; }
    .grid .hint { font-size: 7.5px; color: #64748b; margin-top: 2px; }
    .data th { text-align: left; font-size: 8px; text-transform: uppercase; color: #64748b; border-bottom: 1px solid #cbd5e1; padding: 4px; }
    .data td { padding: 3.5px 4px; border-bottom: 1px solid #f1f5f9; }
    .r { text-align: right; }
    .pos { color: #0f766e; }
    .neg { color: #be123c; }
    .bar { height: 7px; background: #0d9488; }
    .bar.neg-bar { background: #e11d48; }
    .cols td { width: 50%; vertical-align: top; padding-right: 10px; }
    .footer { position: fixed; bottom: -12px; left: 0; right: 0; font-size: 7.5px; color: #94a3b8; }
    .page-break { page-break-before: always; }
</style>
</head>
<body>
<div class="footer">{{ config('tradepilot.name') }} · Generated {{ $generated_at->format('d M Y H:i') }} ({{ $tz }}) from your own trade records. Trading involves risk; past results do not guarantee future results.</div>

<h1>Performance report</h1>
<p class="muted" style="margin: 2px 0 8px">{{ $user->name }} · {{ $cur }} accounts</p>
<table class="meta">
    @foreach ($filters as $label => $value)
        <tr><td class="muted">{{ $label }}</td><td>{{ $value }}</td></tr>
    @endforeach
    <tr><td class="muted">Accounts</td><td>{{ $r['accounts']->pluck('name')->implode(', ') ?: '—' }}</td></tr>
</table>

<h2>Key figures</h2>
<table class="grid">
    @foreach (array_chunk($kpis, 4) as $row)
        <tr>
            @foreach ($row as $k)
                <td>
                    <div class="label">{{ $k['label'] }}</div>
                    <div class="value">{{ $k['value'] ?? '—' }}</div>
                    <div class="hint">{{ $k['value'] === null ? $k['empty'] : $k['hint'] }}</div>
                </td>
            @endforeach
        </tr>
    @endforeach
</table>
<table class="data" style="margin-top: 8px">
    <tr>
        <td class="muted">Gross profit</td><td class="r">{{ $money($m['gross_profit']) }}</td>
        <td class="muted">Gross loss</td><td class="r">{{ $money($m['gross_loss']) }}</td>
        <td class="muted">Wins / losses / breakeven</td><td class="r">{{ $m['wins'] }} / {{ $m['losses'] }} / {{ $m['breakeven'] }}</td>
    </tr>
</table>

@if ($m['total'] > 0)
    <h2>Equity curve</h2>
    @if ($equitySvg)
        <img src="{{ $equitySvg }}" style="width: 100%; height: auto" alt="Equity curve">
        <p class="muted" style="margin: 2px 0 0">Starting balance {{ $money($r['starting_balance']) }} → trading equity {{ $money($m['trading_equity']) }} (deposits and withdrawals excluded).</p>
    @else
        <p class="muted">Needs trades on at least two days.</p>
    @endif

    <h2>Monthly results</h2>
    <table class="data">
        <tr><th>Month</th><th class="r">Trades</th><th class="r">Win rate</th><th class="r">Net P&amp;L</th><th style="width: 38%"></th></tr>
        @foreach ($c['monthly']['labels'] as $i => $month)
            @php($v = $c['monthly']['values'][$i])
            <tr>
                <td>{{ \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->format('M Y') }}</td>
                <td class="r">{{ $c['win_rate']['trades'][$i] }}</td>
                <td class="r">{{ $pct($c['win_rate']['values'][$i]) }}</td>
                <td class="r {{ $tone($v) }}">{{ $money($v, true) }}</td>
                <td>@if ((float) $monthlyMax > 0)<div class="bar {{ str_starts_with($v, '-') ? 'neg-bar' : '' }}" style="width: {{ round(abs((float) $v) / (float) $monthlyMax * 100) }}%"></div>@endif</td>
            </tr>
        @endforeach
    </table>

    <table class="cols"><tr>
        <td>
            <h2>Strategies</h2>
            <table class="data">
                <tr><th>Strategy</th><th class="r">Trades</th><th class="r">Win</th><th class="r">PF</th><th class="r">Avg R</th><th class="r">Net</th></tr>
                @foreach (array_filter($strategies, fn ($s) => $s['total'] > 0) as $s)
                    <tr><td>{{ $s['name'] }}</td><td class="r">{{ $s['total'] }}</td><td class="r">{{ $pct($s['win_rate']) }}</td><td class="r">{{ $s['profit_factor'] ?? '—' }}</td><td class="r">{{ $s['average_r'] !== null ? $s['average_r'].'R' : '—' }}</td><td class="r {{ $tone($s['net_profit']) }}">{{ $money($s['net_profit'], true) }}</td></tr>
                @endforeach
            </table>
        </td>
        <td>
            <h2>Symbols</h2>
            <table class="data">
                <tr><th>Symbol</th><th class="r">Trades</th><th class="r">Win</th><th class="r">Net</th></tr>
                @foreach ($c['symbol']['labels'] as $i => $label)
                    <tr><td>{{ $label }}</td><td class="r">{{ $c['symbol']['trades'][$i] }}</td><td class="r">{{ $pct($c['symbol']['win_rate'][$i]) }}</td><td class="r {{ $tone($c['symbol']['values'][$i]) }}">{{ $money($c['symbol']['values'][$i], true) }}</td></tr>
                @endforeach
            </table>
        </td>
    </tr></table>

    <table class="cols"><tr>
        <td>
            <h2>Sessions and direction</h2>
            <table class="data">
                <tr><th></th><th class="r">Trades</th><th class="r">Win</th><th class="r">Net</th></tr>
                @foreach (['session', 'direction'] as $key)
                    @foreach ($c[$key]['labels'] as $i => $label)
                        <tr><td>{{ $label }}</td><td class="r">{{ $c[$key]['trades'][$i] }}</td><td class="r">{{ $pct($c[$key]['win_rate'][$i]) }}</td><td class="r {{ $tone($c[$key]['values'][$i]) }}">{{ $money($c[$key]['values'][$i], true) }}</td></tr>
                    @endforeach
                @endforeach
            </table>
        </td>
        <td>
            <h2>Brokers</h2>
            <table class="data">
                <tr><th>Broker</th><th class="r">Trades</th><th class="r">Win</th><th class="r">PF</th><th class="r">Net</th></tr>
                @foreach ($r['broker_comparison'] as $b)
                    <tr><td>{{ $b['broker'] }}</td><td class="r">{{ $b['total'] }}</td><td class="r">{{ $pct($b['win_rate']) }}</td><td class="r">{{ $b['profit_factor'] ?? '—' }}</td><td class="r {{ $tone($b['net_profit']) }}">{{ $money($b['net_profit'], true) }}</td></tr>
                @endforeach
            </table>
        </td>
    </tr></table>

    <h2>Psychology</h2>
    <table class="data">
        <tr>
            <td class="muted">Journaled trades</td><td class="r">{{ $p['journaled'] }} / {{ $p['total'] }}</td>
            <td class="muted">Plan adherence</td><td class="r">{{ $pct($p['plan_adherence']) }}</td>
            <td class="muted">Net P&amp;L of trades with mistakes</td><td class="r {{ $tone($p['mistake_net']) }}">{{ $money($p['mistake_net'], true) }}</td>
        </tr>
    </table>
    @if ($psychology['groups']['mistake'])
        <table class="data" style="margin-top: 6px">
            <tr><th>Mistake</th><th class="r">Trades</th><th class="r">Win rate</th><th class="r">Net P&amp;L</th></tr>
            @foreach (array_slice($psychology['groups']['mistake'], 0, 8) as $g)
                <tr><td>{{ $g['label'] }}</td><td class="r">{{ $g['total'] }}</td><td class="r">{{ $pct($g['win_rate']) }}</td><td class="r {{ $tone($g['net_profit']) }}">{{ $money($g['net_profit'], true) }}</td></tr>
            @endforeach
        </table>
    @endif

    <table class="cols"><tr>
        @foreach (['Best trades' => $best, 'Worst trades' => $worst] as $title => $list)
            <td>
                <h2>{{ $title }}</h2>
                <table class="data">
                    <tr><th>Date</th><th>Trade</th><th class="r">R</th><th class="r">Net</th></tr>
                    @forelse ($list as $t)
                        <tr><td>{{ $t->closed_at->timezone($tz)->format('d M Y') }}</td><td>{{ $t->symbol }} {{ ucfirst($t->direction->value) }}</td><td class="r">{{ $t->r_multiple !== null ? $t->r_multiple.'R' : '—' }}</td><td class="r {{ $tone($t->net_profit) }}">{{ $money($t->net_profit, true) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="muted">None</td></tr>
                    @endforelse
                </table>
            </td>
        @endforeach
    </tr></table>
@else
    <p class="muted" style="margin-top: 14px">No closed trades in this selection.</p>
@endif
</body>
</html>
