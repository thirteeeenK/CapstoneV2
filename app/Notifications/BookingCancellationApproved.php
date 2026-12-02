<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

class BookingCancellationApproved extends BookingNotification
{
    use Queueable;

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;
        $requestReason = $booking->cancellation_request_reason;
        $adminNote = $booking->cancellation_reason === 'Cancellation approved by admin.' ? null : $booking->cancellation_reason;

        $mail = (new MailMessage)
            ->subject("Cancellation Approved — {$booking->booking_code}")
            ->greeting("Hi {$booking->contact_name},")
            ->line("Your cancellation request for booking **{$booking->booking_code}** has been **approved**.");

        if ($requestReason) {
            $mail->line("Your reason: {$requestReason}");
        }
        if ($adminNote && $adminNote !== $requestReason) {
            $mail->line("Note from our team: {$adminNote}");
        }

        return $mail
            ->line(in_array($booking->payment_status, ['paid', 'partial'], true)
                ? 'Your recorded payments stay on file. Cancelling does not issue a refund automatically: our team reviews any refundable amount under the booking terms and will confirm the outcome with its reference.'
                : 'No payment was taken for this booking.')
            ->line(match ($booking->cancellation_preference) {
                'refund' => 'You asked for a refund. Our team will confirm the refundable amount and send you its reference once it is processed.',
                'rebook' => 'You asked to rebook. Open your booking and choose "Add Back to Trip Basket" to pick new dates; a rebooking is a new request at current prices and availability.',
                default => 'You may rebook at any time; a rebooking is a new request at current prices and availability.',
            })
            ->action('View Booking', route('booking.show', $booking->booking_code))
            ->line('Thank you. — SunnyTrips Team');
    }

    protected function message(): string
    {
        $extra = $this->booking->cancellation_reason ?: $this->booking->cancellation_request_reason;

        return "Cancellation approved for {$this->booking->booking_code}".($extra ? ": {$extra}" : '.');
    }
}
