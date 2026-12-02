<?php

namespace App\Services\Payment;

use App\Models\Booking;
use App\Models\BookingPaymentRequest;
use Illuminate\Support\Facades\Cache;

/**
 * Shared payment guards. Manual GoTyme transfer is the only payment method;
 * admins verify each submitted transfer before it is credited.
 */
class PaymentService
{
    public function assertCanSelectGateway(Booking $booking, string $gateway): void
    {
        app(PaymentEnvironmentResolver::class)->assertBooking($booking);
        if ($booking->payment_plan_version !== 2) {
            return;
        }

        $active = BookingPaymentRequest::where('booking_id', $booking->id)->whereIn('status', BookingPaymentRequest::ACTIVE)->first();
        if ($active && $active->gateway !== $gateway) {
            throw new PaymentGatewayException('Another payment is still in progress. Complete or reconcile that payment before changing methods.');
        }
    }

    public function withBookingLock(int $bookingId, callable $operation): mixed
    {
        $lock = Cache::lock('payment-booking-'.$bookingId, 60);
        if (! $lock->get()) {
            throw new PaymentGatewayException('A payment request is already in progress. Please try again shortly.');
        }
        try {
            return $operation();
        } finally {
            $lock->release();
        }
    }
}
