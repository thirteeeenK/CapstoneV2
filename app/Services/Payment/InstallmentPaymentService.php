<?php

declare(strict_types=1);

namespace App\Services\Payment;

use App\Models\Booking;
use App\Models\BookingPaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class InstallmentPaymentService
{
    public function __construct(private readonly BookingPaymentPolicy $policy, private readonly BookingPaymentAccountingService $accounting) {}

    private function gatewayIsLive(string $gateway): bool
    {
        return match ($gateway) {
            'gotyme', 'cash' => app(PaymentEnvironmentResolver::class)->isLive(),
            default => throw new PaymentGatewayException('Select a supported payment method.'),
        };
    }

    /** @return array<string, array{label: string, enabled: bool, reason: ?string}> */
    public function gatewayOptions(Booking $booking): array
    {
        $live = $this->gatewayIsLive('gotyme');
        $environmentMatches = $booking->payment_environment === app(PaymentEnvironmentResolver::class)->mode();

        return [
            'gotyme' => [
                'label' => 'GoTyme QR transfer',
                'enabled' => $environmentMatches,
                'reason' => ! $environmentMatches
                    ? 'Review this booking’s saved payment environment before paying.'
                    : ($live ? 'Your payment is credited after admin verification.' : 'Test mode: do not send real money. Staff verify the test receipt.'),
            ],
        ];
    }

    public function prepare(Booking $booking, string $purpose, string $gateway): BookingPaymentRequest
    {
        return app(PaymentService::class)->withBookingLock($booking->id, fn () => DB::transaction(function () use ($booking, $purpose, $gateway): BookingPaymentRequest {
            $booking = Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $this->policy->assertCollectible($booking);
            $live = $this->gatewayIsLive($gateway);
            if ($live !== ($booking->payment_environment !== 'test')) {
                throw new PaymentGatewayException('This payment method belongs to another environment. Choose a method matching this booking’s live or sandbox mode.');
            }
            $existing = BookingPaymentRequest::where('booking_id', $booking->id)->whereIn('status', BookingPaymentRequest::ACTIVE)->first();
            if ($existing) {
                if ($existing->gateway !== $gateway || $existing->purpose !== $purpose || $existing->status === 'review_required') {
                    throw new PaymentGatewayException('A payment is already in progress or needs review. Continue it before changing the amount or method.');
                }

                return $existing;
            }
            $summary = $this->accounting->summary($booking);
            $amount = match ($purpose) {
                'full' => $summary['remaining_cents'],
                'deposit' => ($booking->payment_policy['deposit_eligible'] ?? false) && ! $booking->deposit_secured_at
                    ? max(0, $booking->deposit_required_cents - $summary['verified_cents']) : 0,
                'balance' => $booking->deposit_secured_at ? $summary['remaining_cents'] : 0,
                default => 0,
            };
            if ($amount < 100 || ($purpose === 'deposit' && $summary['remaining_cents'] - $amount < 100)) {
                throw new PaymentGatewayException('This installment is unavailable or below the minimum payment. Choose full payment.');
            }
            $booking->forceFill(['payment_plan' => $purpose === 'deposit' || $booking->deposit_secured_at ? 'deposit_50' : 'full'])->save();

            return BookingPaymentRequest::create([
                'uuid' => (string) Str::uuid(), 'booking_id' => $booking->id, 'purpose' => $purpose,
                'amount' => $amount, 'quote_amount' => $summary['due_cents'], 'gateway' => $gateway,
                'livemode' => $live, 'status' => 'creating',
                'due_at' => $booking->deposit_secured_at ? $booking->balance_due_at : $booking->payment_deadline,
            ]);
        }));
    }

    /** @return array{url: string} */
    public function start(BookingPaymentRequest $request): array
    {
        if ($request->gateway !== 'gotyme') {
            throw new PaymentGatewayException('Select a supported payment method.');
        }
        DB::transaction(function () use ($request): void {
            Booking::query()->lockForUpdate()->findOrFail($request->booking_id);
            $request->refresh();
            if (! in_array($request->status, ['creating', 'pending'], true)) {
                throw new PaymentGatewayException('This collection is no longer awaiting payment.');
            }
            app(GoTymePaymentService::class)->initialize($request->booking);
            $request->update(['status' => 'pending']);
        });

        return ['url' => route('booking.pay.gotyme.show', $request->booking->booking_code)];
    }

    /**
     * Manual transfers have no provider to poll; this only rejects requests
     * created under another payment environment.
     */
    public function check(BookingPaymentRequest $request): void
    {
        if ($request->livemode !== app(PaymentEnvironmentResolver::class)->isLive()) {
            throw new PaymentGatewayException('This collection belongs to another payment environment and requires review.');
        }
    }

    public function closeUnpaid(BookingPaymentRequest $request): void
    {
        $this->check($request);
        $request->refresh();
        if (! in_array($request->status, BookingPaymentRequest::ACTIVE, true) || $request->status === 'review_required') {
            return;
        }
        DB::transaction(function () use ($request): void {
            Booking::query()->lockForUpdate()->findOrFail($request->booking_id);
            $request->refresh();
            if ($request->status === 'succeeded') {
                return;
            }
            if ($request->booking->payments()->where('booking_payment_request_id', $request->id)->where('status', 'submitted')->exists()) {
                throw new PaymentGatewayException('A submitted manual transfer needs staff review.');
            }
            $request->update(['status' => 'cancelled']);
        });
    }
}
