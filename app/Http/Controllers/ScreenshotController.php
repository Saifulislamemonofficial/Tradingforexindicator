<?php

namespace App\Http\Controllers;

use App\Models\TradeScreenshot;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves private trade screenshots to their owner only.
 */
class ScreenshotController extends Controller
{
    public function __invoke(TradeScreenshot $screenshot): StreamedResponse
    {
        Gate::authorize('view', $screenshot);

        abort_unless(in_array($screenshot->mime_type, TradeScreenshot::ALLOWED_MIME_TYPES, true), 404);

        return Storage::disk($screenshot->disk)->response($screenshot->path, null, [
            'Content-Type' => $screenshot->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }
}
