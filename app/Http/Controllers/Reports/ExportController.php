<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\Analytics\PerformanceFilters;
use App\Services\Reports\PdfReportRenderer;
use App\Services\Reports\ReportBuilder;
use App\Services\Reports\TradeCsvExporter;
use App\Services\Reports\XlsxReportWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads: trade CSV, Excel performance report and PDF performance
 * report. Only the signed-in user's own trades are ever included.
 */
class ExportController extends Controller
{
    public function __construct(private readonly ActivityLogger $logger) {}

    public function tradesCsv(Request $request, TradeCsvExporter $exporter): StreamedResponse
    {
        $user = $request->user();
        $filters = $this->filters($request);
        $this->logger->log('export.trades_csv', $user);

        return response()->streamDownload(
            fn () => $exporter->write($user, $filters, fopen('php://output', 'w')),
            $this->filename('trades', 'csv'),
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    public function xlsx(Request $request, ReportBuilder $builder, XlsxReportWriter $writer): BinaryFileResponse
    {
        $user = $request->user();
        $path = tempnam(sys_get_temp_dir(), 'tp-xlsx-');
        $writer->write($builder->performance($user, $this->filters($request)), $path);
        $this->logger->log('export.report_xlsx', $user);

        return response()->download($path, $this->filename('performance-report', 'xlsx'), [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function pdf(Request $request, ReportBuilder $builder, PdfReportRenderer $renderer): Response
    {
        $user = $request->user();
        $pdf = $renderer->render($builder->performance($user, $this->filters($request)));
        $this->logger->log('export.report_pdf', $user);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$this->filename('performance-report', 'pdf').'"',
        ]);
    }

    /**
     * Same validation as the dashboard filters; invalid values are ignored.
     */
    private function filters(Request $request): PerformanceFilters
    {
        $text = fn (string $key, string $pattern) => is_string($v = $request->query($key)) && preg_match($pattern, $v) ? $v : null;

        return new PerformanceFilters(
            account: $text('account', '/^[0-9a-z]{26}$/i'),
            from: $text('from', '/^\d{4}-\d{2}-\d{2}$/'),
            to: $text('to', '/^\d{4}-\d{2}-\d{2}$/'),
            symbol: $text('symbol', '/^[A-Za-z0-9._#\-]{1,30}$/'),
            strategy: $text('strategy', '/^[0-9a-z]{26}$/i'),
            currency: $text('currency', '/^[A-Z]{3,4}$/'),
        );
    }

    private function filename(string $name, string $ext): string
    {
        return Str::slug(config('tradepilot.name')).'-'.$name.'-'.now()->format('Y-m-d').'.'.$ext;
    }
}
