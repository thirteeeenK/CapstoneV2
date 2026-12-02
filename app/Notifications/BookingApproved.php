<?php

namespace App\Notifications;

use App\Models\BookingItem;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;

class BookingApproved extends BookingNotification
{
    use Queueable;

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;
        $deadline = $booking->payment_deadline
            ? $booking->payment_deadline->copy()->timezone('Asia/Manila')->format('M j, Y \a\t g:i A').' (Philippine time)'
            : 'soon';

        $unavailableItems = $booking->items()
            ->where('availability_status', BookingItem::AVAIL_UNAVAILABLE)
            ->pluck('item_title');

        $mail = (new MailMessage)
            ->subject("Booking Approved — {$booking->booking_code}")
            ->greeting("Hi {$booking->contact_name},")
            ->line($unavailableItems->isEmpty()
                ? "Your booking **{$booking->booking_code}** has been **approved**. All requested items are available."
                : "Your booking **{$booking->booking_code}** has been **approved**. These items were unavailable and have been removed: ".$unavailableItems->implode(', ').'.')
            ->line('Please complete your payment of **₱'.number_format((float) $booking->net_amount, 2)."** before **{$deadline}** to confirm your reservation.");

        if ($booking->payment_policy['deposit_eligible'] ?? false) {
            $mail->line('You may instead pay a **50% deposit of ₱'.number_format($booking->deposit_required_cents / 100, 2).'** by the same initial deadline. The remaining balance is due **'.$booking->balance_due_at?->copy()->timezone('Asia/Manila')->format('M j, Y g:i A').' (Philippine time)**.');
        } elseif ($booking->payment_policy['deposit_explanation'] ?? null) {
            $mail->line($booking->payment_policy['deposit_explanation']);
        }
        if (($booking->payment_policy['initial_deadline_basis'] ?? null) === 'submission') {
            $mail->line('Your initial payment window started when you submitted the reservation. Approval does not restart it. Your deadline may be shorter than usual so that payment is completed before your check-in or first scheduled activity.');
        }

        if ((float) $booking->promotion_discount_amount > 0) {
            $mail->line('Your Lucky discount of **−₱'.number_format((float) $booking->promotion_discount_amount, 2).'** is included in this amount; it applies to your Lucky itinerary items only.');
        } elseif ($booking->promotionRedemption?->status === 'released') {
            $mail->line('Your Lucky discount no longer applies because an item of its itinerary was unavailable or changed during review, so this amount has no Lucky discount.');
        }

        if ((float) $booking->admin_discount_amount > 0 || (float) $booking->admin_surcharge_amount > 0) {
            $reason = $booking->price_adjustment_reason;

            if ((float) $booking->admin_discount_amount > 0) {
                $mail->line("We've applied a discount of **−₱".number_format((float) $booking->admin_discount_amount, 2).'** to your booking.');
            }
            if ((float) $booking->admin_surcharge_amount > 0) {
                $mail->line('An additional amount of **+₱'.number_format((float) $booking->admin_surcharge_amount, 2).'** has been added to your booking.');
            }
            if ($reason) {
                $mail->line("Reason: {$reason}");
            }
        }

        return $mail
            ->line('Bookings not paid by their agreed initial payment deadline will automatically expire.')
            ->action('Proceed to Payment', route('booking.pay', $booking->booking_code))
            ->line('Thank you for booking with SunnyTrips.');
    }

    protected function message(): string
    {
        $deadline = $this->booking->payment_deadline
            ? $this->booking->payment_deadline->format('M j, g:i A')
            : '';

        return "Booking {$this->booking->booking_code} approved — payment due before {$deadline}.";
    }
}
