<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\PaymentRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Streams the receipt a customer attached to an offline payment.
 * Only the customer and admins can open it.
 */
class PaymentProofController extends Controller
{
    public function __invoke(Request $request, string $paymentRequest)
    {
        $query = PaymentRequest::query();
        if ($request->user()->is_admin) {
            $query->withoutGlobalScopes();
        }
        $model = $query->where('public_id', $paymentRequest)->firstOrFail();
        abort_if($model->proof_path === null || ! Storage::disk('local')->exists($model->proof_path), 404);

        return Storage::disk('local')->response($model->proof_path, 'payment-'.$model->public_id.'.'.pathinfo($model->proof_path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ]);
    }
}
