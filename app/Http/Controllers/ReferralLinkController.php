<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;

/**
 * /r/{code}: remembers the referral code in a cookie and sends the visitor
 * to the landing page. Unknown codes are ignored silently.
 */
class ReferralLinkController
{
    public function __invoke(string $code): RedirectResponse
    {
        $code = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $code), 0, 16));
        $response = redirect()->route('home');

        if (config('tradepilot.referrals.enabled') && $code !== '' && User::query()->where('referral_code', $code)->exists()) {
            $response->withCookie(cookie('tp_ref', $code, (int) config('tradepilot.referrals.cookie_days', 30) * 24 * 60));
        }

        return $response;
    }
}
