<?php

namespace App\Services\Billing\Providers;

use App\Enums\BillingCycle;
use App\Enums\PaymentRequestStatus;
use App\Models\PaymentRequest;
use App\Models\Plan;
use App\Models\User;
use App\Notifications\PaymentSubmitted;
use App\Services\ActivityLogger;
use App\Services\Billing\Contracts\PaymentProvider;
use App\Services\Growth\CouponService;
use App\Services\PlatformSettings;
use Brick\Math\BigDecimal;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Offline payments (bKash, Nagad, bank transfer...). The customer pays
 * outside the app and submits the transaction reference; the request stays
 * pending until an admin verifies the money arrived and approves it.
 */
class OfflinePaymentProvider implements PaymentProvider
{
    public function __construct(
        private readonly PlatformSettings $settings,
        private readonly ActivityLogger $logger,
        private readonly CouponService $coupons,
    ) {}

    public function key(): string
    {
        return 'offline';
    }

    public function label(): string
    {
        return 'Offline payment';
    }

    public function isAvailable(): bool
    {
        return (bool) $this->settings->get('payments_enabled') && $this->settings->paymentMethods() !== [];
    }

    public function confirmsAutomatically(): bool
    {
        return false;
    }

    public function checkoutUrl(Plan $plan, BillingCycle $cycle): string
    {
        return route('billing.pay', ['plan' => $plan->slug, 'cycle' => $cycle->value]);
    }

    /**
     * Records a pending payment request. The amount is the plan price at
     * submission time (never typed by the customer).
     *
     * With a coupon, the amount is the discounted price; the coupon is
     * reserved until the payment is reviewed.
     *
     * @param  array{method: string, reference: string, sender?: ?string, paid_on: string, note?: ?string, coupon?: ?string}  $data
     */
    public function submit(User $user, Plan $plan, BillingCycle $cycle, array $data, ?UploadedFile $proof = null): PaymentRequest
    {
        if (! $this->isAvailable()) {
            throw ValidationException::withMessages(['method' => 'Payments are not accepted right now. Please contact support.']);
        }
        if ($plan->isFree() || ! $plan->is_active) {
            throw ValidationException::withMessages(['plan' => 'This plan cannot be purchased.']);
        }
        $methods = collect($this->settings->paymentMethods())->keyBy('key');
        if (! $methods->has($data['method'])) {
            throw ValidationException::withMessages(['method' => 'Choose one of the listed payment methods.']);
        }

        $reference = PaymentRequest::normaliseReference($data['reference']);

        return DB::transaction(function () use ($user, $plan, $cycle, $data, $proof, $reference) {
            // The same transaction ID can only be used once (pending or approved).
            $taken = PaymentRequest::query()->withoutGlobalScopes()
                ->where('method', $data['method'])
                ->where('reference', $reference)
                ->whereIn('status', [PaymentRequestStatus::Pending->value, PaymentRequestStatus::Approved->value])
                ->lockForUpdate()
                ->exists();
            if ($taken) {
                throw ValidationException::withMessages(['reference' => 'This transaction ID has already been submitted.']);
            }

            $pending = PaymentRequest::query()->ownedBy($user)->pending()->count();
            if ($pending >= 3) {
                throw ValidationException::withMessages(['reference' => 'You already have payments waiting for verification. Please wait for them to be reviewed.']);
            }

            $quote = $this->coupons->quote($user, $plan, $cycle, $data['coupon'] ?? null, lock: true);
            if (! BigDecimal::of($quote['amount'])->isPositive()) {
                throw ValidationException::withMessages(['coupon' => 'This coupon covers the full price. Please contact support to activate the plan.']);
            }

            $request = new PaymentRequest([
                'plan' => $plan->slugEnum(),
                'billing_cycle' => $cycle,
                'method' => $data['method'],
                'reference' => $reference,
                'sender' => filled($data['sender'] ?? null) ? trim($data['sender']) : null,
                'paid_on' => Carbon::parse($data['paid_on'])->toDateString(),
                'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
            ]);
            $request->user_id = $user->getKey();
            $request->amount = $quote['amount'];
            $request->list_price = $quote['list_price'];
            $request->discount = $quote['discount'];
            $request->coupon_id = $quote['coupon']?->id;
            $request->currency = $plan->currency;
            $request->status = PaymentRequestStatus::Pending;
            if ($proof) {
                $request->proof_path = $proof->storeAs(
                    'users/'.$user->getKey().'/payments',
                    Str::ulid().'.'.strtolower($proof->guessExtension() ?: $proof->getClientOriginalExtension()),
                    'local',
                );
            }
            $request->save();
            if ($quote['coupon']) {
                $this->coupons->reserve($quote['coupon'], $request, $quote['discount']);
            }

            $this->logger->log('billing.payment_submitted', $user, $request, [
                'plan' => $plan->slug, 'cycle' => $cycle->value, 'method' => $request->method, 'amount' => (string) $request->amount,
                'coupon' => $quote['coupon']?->code,
            ]);
            $user->notify(new PaymentSubmitted($request));

            return $request;
        });
    }

    public function cancel(PaymentRequest $request, User $user): void
    {
        if (! $request->isOwnedBy($user) || ! $request->isPending()) {
            abort(404);
        }
        $request->status = PaymentRequestStatus::Canceled;
        $request->save();
        $this->coupons->release($request);
        if ($request->proof_path) {
            Storage::disk('local')->delete($request->proof_path);
            $request->proof_path = null;
            $request->save();
        }
        $this->logger->log('billing.payment_canceled', $user, $request);
    }
}
