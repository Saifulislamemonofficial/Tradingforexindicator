<?php

namespace App\Http\Middleware;

use App\Enums\ConnectorType;
use App\Models\TradingAccount;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates every MT5 bridge request by its per-account token
 * (`Authorization: Bearer tp_...`). Only the SHA-256 hash is stored, so a
 * database leak does not reveal usable tokens. Requires HTTPS when enabled.
 */
class AuthenticateBridgeToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('tradepilot.mt5_bridge.require_https') && ! $request->secure()) {
            return response()->json(['message' => 'HTTPS is required.'], 403);
        }

        $token = (string) $request->bearerToken();
        $account = str_starts_with($token, 'tp_') && strlen($token) <= 100
            ? TradingAccount::findBySyncToken($token)
            : null;

        if ($account === null || $account->connector !== ConnectorType::Mt5 || ! $account->is_active || $account->user?->isSuspended()) {
            return response()->json(['message' => 'Invalid or revoked bridge token.'], 401);
        }

        $request->attributes->set('trading_account', $account->load('user', 'broker'));

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}
