<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BridgeSyncRequest;
use App\Models\TradingAccount;
use App\Services\Sync\Mt5SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only MT5 bridge endpoints. The bridge pushes data in; nothing here
 * can send instructions to the terminal or place/close trades.
 */
class BridgeSyncController extends Controller
{
    public function __construct(private readonly Mt5SyncService $sync) {}

    public function status(Request $request): JsonResponse
    {
        return response()->json($this->sync->status($this->account($request)));
    }

    public function push(BridgeSyncRequest $request): JsonResponse
    {
        $run = $this->sync->push($this->account($request), $request->validated());

        return response()->json([
            'run' => $run->public_id,
            'status' => $run->status,
            'received' => $run->received,
            'created' => $run->created,
            'updated' => $run->updated,
            'skipped' => $run->skipped,
            'warnings' => $run->warnings ?? [],
        ]);
    }

    public function error(Request $request): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'max:1000']]);
        $this->sync->reportBridgeError($this->account($request), $data['message']);

        return response()->json(['recorded' => true]);
    }

    private function account(Request $request): TradingAccount
    {
        return $request->attributes->get('trading_account');
    }
}
