<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Scopes\OwnedByAuthenticatedUserScope;
use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Http\Request;

/**
 * Printable invoice / receipt. Owners see their own; admins can see any.
 */
class InvoiceController extends Controller
{
    public function __invoke(Request $request, string $invoice, PlatformSettings $settings)
    {
        /** @var User $viewer */
        $viewer = $request->user();
        $query = Invoice::query();
        if ($viewer->is_admin) {
            $query->withoutGlobalScopes();
        }
        $model = $query->where('public_id', $invoice)->with(['paymentRequest' => fn ($q) => $q->withoutGlobalScope(OwnedByAuthenticatedUserScope::class)])->firstOrFail();
        $customer = User::query()->findOrFail($model->user_id);

        return response()
            ->view('billing.invoice', [
                'invoice' => $model,
                'customer' => $customer,
                'tz' => $viewer->timezone,
                'supportEmail' => $settings->get('support_email'),
            ])
            ->header('Cache-Control', 'no-store, private');
    }
}
