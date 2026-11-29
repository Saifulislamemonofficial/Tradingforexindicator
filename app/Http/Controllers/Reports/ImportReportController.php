<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\BrokerImportRow;
use App\Models\BrokerSyncRun;
use App\Services\Sync\CsvTradeImporter;
use App\Support\CsvWriter;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Row-by-row report of a CSV import: status, message and the mapped values
 * of every row, so errors can be fixed in the original file.
 */
class ImportReportController extends Controller
{
    public function __invoke(BrokerSyncRun $run): StreamedResponse
    {
        Gate::authorize('view', $run);
        abort_unless($run->source === 'csv', 404);

        $fields = array_keys(CsvTradeImporter::LABELS);
        $filename = 'import-report-'.$run->started_at->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($run, $fields) {
            $csv = new CsvWriter(fopen('php://output', 'w'));
            $csv->row(['Row', 'Status', 'Message', ...array_values(CsvTradeImporter::LABELS)]);
            BrokerImportRow::query()->where('broker_sync_run_id', $run->id)->orderBy('row_number')
                ->each(function (BrokerImportRow $row) use ($csv, $fields) {
                    $csv->row([
                        $row->row_number,
                        $row->status,
                        $row->error,
                        ...array_map(fn ($f) => $row->payload[$f] ?? null, $fields),
                    ]);
                });
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
