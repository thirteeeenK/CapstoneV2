<?php

namespace App\Services\Payment;

use App\Models\Booking;

final class PaymentEnvironmentResolver
{
    public function mode(): string
    {
        if (app()->environment(['local', 'testing'])) {
            return 'test';
        }
        if (app()->isProduction()) {
            return 'live';
        }
        $mode = config('services.payment.mode');
        if (! in_array($mode, ['live', 'test'], true)) {
            throw new PaymentGatewayException('Configure PAYMENT_MODE as test or live for this deployment.');
        }

        return $mode;
    }

    public function isLive(): bool
    {
        return $this->mode() === 'live';
    }

    public function assertBooking(Booking $booking): void
    {
        if ($booking->payment_environment && $booking->payment_environment !== $this->mode()) {
            throw new PaymentGatewayException('This booking has saved terms from another payment environment. Review its payment history before correcting its terms.');
        }
    }
}
