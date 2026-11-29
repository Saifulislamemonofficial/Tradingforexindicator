<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Serves the read-only bridge files from the repository's bridge/ folder.
 * Only whitelisted files can be downloaded; they contain no secrets.
 */
class BridgeDownloadController extends Controller
{
    private const FILES = [
        'tradepilot_bridge.py' => 'python/tradepilot_bridge.py',
        'requirements.txt' => 'python/requirements.txt',
        'config.example.ini' => 'python/config.example.ini',
        'TradePilotExporter.mq5' => 'mql5/TradePilotExporter.mq5',
        'tradepilot_import_template.csv' => 'csv/tradepilot_import_template.csv',
    ];

    public function __invoke(string $file): BinaryFileResponse
    {
        abort_unless(isset(self::FILES[$file]), 404);

        return response()->download(base_path('bridge/'.self::FILES[$file]), $file, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
