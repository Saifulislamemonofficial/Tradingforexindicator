<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Livewire\Admin\Revenue;
use App\Services\ActivityLogger;
use App\Services\Admin\AdminMetrics;
use App\Support\CsvWriter;
use Illuminate\Http\Request;

/**
 * CSV of paid invoices in a date range (accounting export).
 */
class RevenueExportController extends Controller
{
    public function __invoke(Request $request, ActivityLogger $logger)
    {
        $tz = $request->user()->timezone;
        [$start, $end] = Revenue::range((string) $request->query('from', ''), (string) $request->query('to', ''), $tz);
        $logger->log('admin.revenue_exported', $request->user(), null, ['from' => $start->toIso8601String(), 'to' => $end->toIso8601String()]);

        $filename = 'tradepilot-invoices-'.$start->setTimezone($tz)->format('Ymd').'-'.$end->setTimezone($tz)->subDay()->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($start, $end, $tz) {
            $out = fopen('php://output', 'w');
            $csv = new CsvWriter($out);
            $csv->row(['Invoice', 'Paid at ('.$tz.')', 'Customer', 'Email', 'Plan', 'Cycle', 'Description', 'Subtotal', 'Tax', 'Total', 'Currency', 'Status']);
            AdminMetrics::invoices()->with('user:id,name,email')
                ->where('paid_at', '>=', $start)->where('paid_at', '<', $end)
                ->orderBy('paid_at')
                ->chunk(500, function ($invoices) use ($csv, $tz) {
                    foreach ($invoices as $inv) {
                        $csv->row([
                            $inv->number, $inv->paid_at?->timezone($tz)->format('Y-m-d H:i'), $inv->user?->name, $inv->user?->email,
                            $inv->plan?->value, $inv->billing_cycle?->value, $inv->description,
                            (string) $inv->subtotal, (string) $inv->tax, (string) $inv->total, $inv->currency, $inv->status->value,
                        ]);
                    }
                });
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'no-store, private']);
    }
}
