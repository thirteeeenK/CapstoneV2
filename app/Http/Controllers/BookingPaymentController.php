<?php

namespace App\Http\Controllers;

use App\Http\Requests\SubmitGoTymePaymentRequest;
use App\Models\AdminModel;
use App\Models\Booking;
use App\Models\BookingPaymentRequest;
use App\Notifications\BookingCancellationRequested;
use App\Services\AdminNotificationService;
use App\Services\BookingExpiryService;
use App\Services\BookingJourneyContext;
use App\Services\BookingRequestService;
use App\Services\Payment\GoTymePaymentService;
use App\Services\Payment\PaymentGatewayException;
use App\Services\SystemSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BookingPaymentController extends Controller
{
    protected BookingExpiryService $expiryService;

    protected BookingRequestService $bookingRequestService;

    public function __construct(
        BookingExpiryService $expiryService,
        BookingRequestService $bookingRequestService,
        protected GoTymePaymentService $goTymePaymentService,
    ) {
        $this->expiryService = $expiryService;
        $this->bookingRequestService = $bookingRequestService;
    }

    /**
     * Payment page — only reachable while the booking is approved.
     */
    public function show($bookingCode)
    {
        $booking = $this->loadOwnedBooking($bookingCode);
        if ($booking->payment_plan_version === 2) {
            return app(BookingInstallmentController::class)->page($bookingCode);
        }

        if ($this->expiryService->expireIfDue($booking)) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking expired because payment was not completed by the agreed payment deadline.');
        }

        if ($booking->status !== Booking::STATUS_APPROVED) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking is not ready for payment.');
        }

        if ($this->goTymePaymentService->hasActiveTransfer($booking)) {
            return redirect()->route('booking.pay.gotyme.show', $booking->booking_code);
        }

        return view('booking.pay', compact('booking'));
    }

    /**
     * Start payment with the selected method. GoTyme is the only method.
     */
    public function pay(Request $request, $bookingCode)
    {
        $booking = $this->loadOwnedBooking($bookingCode);
        if ($booking->payment_plan_version === 2) {
            return redirect()->route('booking.pay', $bookingCode);
        }

        if ($this->expiryService->expireIfDue($booking)) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking expired because payment was not completed by the agreed payment deadline.');
        }

        if ($booking->status !== Booking::STATUS_APPROVED) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking is not ready for payment.');
        }

        if ($request->input('gateway') !== 'gotyme') {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'Please select a payment method before proceeding.');
        }

        return $this->goTymeInit($bookingCode);
    }

    public function goTymeInit(string $bookingCode): RedirectResponse
    {
        $booking = $this->loadOwnedBooking($bookingCode);
        if ($booking->payment_plan_version === 2) {
            return redirect()->route('booking.pay', $bookingCode);
        }

        if ($this->expiryService->expireIfDue($booking)) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking expired because payment was not completed by the agreed payment deadline.');
        }

        try {
            $this->goTymePaymentService->initialize($booking);
        } catch (PaymentGatewayException $exception) {
            return redirect()->route('booking.show', $booking->booking_code)->with('error', $exception->getMessage());
        }

        return redirect()->route('booking.pay.gotyme.show', $booking->booking_code);
    }

    public function goTymeShow(string $bookingCode): RedirectResponse|View
    {
        $booking = $this->loadOwnedBooking($bookingCode);
        if ($booking->payment_plan_version === 2 && ! BookingPaymentRequest::where('booking_id', $booking->id)->where('gateway', 'gotyme')->whereIn('status', BookingPaymentRequest::ACTIVE)->exists()) {
            return redirect()->route('booking.pay', $bookingCode);
        }

        if ($this->expiryService->expireIfDue($booking)) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking expired because payment was not completed by the agreed payment deadline.');
        }

        if ($booking->status !== Booking::STATUS_APPROVED) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking is not ready for payment.');
        }

        if ($booking->gateway !== 'gotyme') {
            try {
                $booking = $this->goTymePaymentService->initialize($booking);
            } catch (PaymentGatewayException $exception) {
                return redirect()->route('booking.show', $booking->booking_code)->with('error', $exception->getMessage());
            }
        }

        $booking->load(['payments' => fn ($query) => $query->where('provider', 'gotyme')]);

        return view('booking.gotyme', [
            'booking' => $booking,
            'paymentSummary' => $this->goTymePaymentService->summary($booking),
            'collection' => $booking->payment_plan_version === 2 ? BookingPaymentRequest::where('booking_id', $booking->id)->where('gateway', 'gotyme')->whereIn('status', BookingPaymentRequest::ACTIVE)->first() : null,
            'goTyme' => app(SystemSettingsService::class)->goTymeDetails(),
        ]);
    }

    public function goTymeSubmit(SubmitGoTymePaymentRequest $request, string $bookingCode): RedirectResponse
    {
        $booking = $this->loadOwnedBooking($bookingCode);

        if ($this->expiryService->expireIfDue($booking)) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking expired because payment was not completed by the agreed payment deadline.');
        }

        $validated = $request->validated();
        try {
            $this->goTymePaymentService->submit(
                $booking,
                $validated['sender_ref'],
                (string) $validated['claimed_amount']
            );
        } catch (PaymentGatewayException $exception) {
            return redirect()->route('booking.show', $booking->booking_code)->with('error', $exception->getMessage());
        }

        return redirect()->route('booking.pay.gotyme.show', $booking->booking_code)
            ->with('success', 'GoTyme transfer submitted — awaiting admin verification. Your balance changes only after verification.');
    }

    /**
     * User requests cancellation (pending/approved → cancellation_requested).
     * Reason is required.
     */
    public function cancel(Request $request, $bookingCode)
    {
        $booking = $this->loadOwnedBooking($bookingCode);

        if (! $this->canRequestCancellation($booking)) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', $booking->hasDeniedCancellationRequest()
                    ? 'A cancellation request for this booking was already reviewed. Contact support if you still need to cancel.'
                    : 'This booking can no longer be cancelled.');
        }

        $hasPayments = in_array($booking->payment_status, [Booking::PAYMENT_PAID, Booking::PAYMENT_PARTIAL], true);
        $allowedPreferences = $hasPayments
            ? [Booking::CANCELLATION_PREFERENCE_REBOOK, Booking::CANCELLATION_PREFERENCE_REFUND]
            : [Booking::CANCELLATION_PREFERENCE_REBOOK];

        $validated = $request->validate([
            'reason' => 'required|string|min:10|max:2000',
            'preference' => [$hasPayments ? 'required' : 'nullable', 'string', Rule::in($allowedPreferences)],
        ], [
            'preference.required' => 'Choose whether you want to rebook or get a refund.',
            'preference.in' => 'Choose whether you want to rebook or get a refund.',
        ]);

        $reason = trim($validated['reason']);
        $from = $booking->status;

        $updated = $booking->transitionTo(
            Booking::STATUS_CANCELLATION_REQUESTED,
            [Booking::STATUS_PENDING, Booking::STATUS_APPROVED, Booking::STATUS_PAID],
            [
                'cancellation_request_reason' => $reason,
                'cancellation_requested_at' => now(),
                'cancellation_requested_from' => $from,
                'cancellation_preference' => $validated['preference'] ?? null,
            ],
            'Cancellation requested: '.$reason.(isset($validated['preference']) ? ' (prefers '.$validated['preference'].')' : '')
        );

        if (! $updated) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'This booking can no longer be cancelled.');
        }

        // Notify admins (DB + mail via Notifiable)
        try {
            $admins = AdminModel::all();
            if ($admins->isNotEmpty()) {
                foreach ($admins as $admin) {
                    $admin->notify(new BookingCancellationRequested($booking->fresh(), includeMail: false));
                }
            }
        } catch (\Throwable $e) {
            // Admin notification failure should not block the request.
            Log::warning('cancellation-request admin notify dispatch failed', [
                'booking_id' => $booking->getKey(),
                'exception' => $e->getMessage(),
            ]);
        }

        app(AdminNotificationService::class)->send('cancellation_requested', $booking->fresh());

        return redirect()->route('booking.show', $booking->booking_code)
            ->with('success', 'Cancellation requested. Our team will review your request and reply with a decision.'
                .(in_array($booking->payment_status, [Booking::PAYMENT_PAID, Booking::PAYMENT_PARTIAL], true) ? ' Your payments stay recorded; a request does not issue a refund by itself.' : ''));
    }

    /**
     * Pending, approved (including deposit-paid) and fully paid bookings may ask
     * for review until the trip ends, unless a request was already denied.
     */
    public static function canRequestCancellation(Booking $booking): bool
    {
        if (! in_array($booking->status, [Booking::STATUS_PENDING, Booking::STATUS_APPROVED, Booking::STATUS_PAID], true) || $booking->hasDeniedCancellationRequest()) {
            return false;
        }
        $end = BookingJourneyContext::for($booking)->tripEnd();

        return $booking->status !== Booking::STATUS_PAID || $end === null || $end->isFuture();
    }

    /**
     * Withdraw a pending cancellation request (cancellation_requested → prior status).
     */
    public function withdrawCancellation($bookingCode)
    {
        $booking = $this->loadOwnedBooking($bookingCode);

        if ($booking->status !== Booking::STATUS_CANCELLATION_REQUESTED) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'No cancellation request to withdraw.');
        }

        $restoreTo = $booking->cancellation_requested_from ?: Booking::STATUS_PENDING;
        if (! in_array($restoreTo, [Booking::STATUS_PENDING, Booking::STATUS_APPROVED, Booking::STATUS_PAID], true)) {
            $restoreTo = Booking::STATUS_PENDING;
        }

        // A withdrawn request leaves no open request behind; the history keeps the record.
        $updated = $booking->transitionTo(
            $restoreTo,
            [Booking::STATUS_CANCELLATION_REQUESTED],
            ['cancellation_request_reason' => null, 'cancellation_requested_at' => null, 'cancellation_requested_from' => null, 'cancellation_preference' => null],
            'Cancellation request withdrawn by customer.'
        );

        if (! $updated) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'Could not withdraw the request.');
        }

        return redirect()->route('booking.show', $booking->booking_code)
            ->with('success', 'Cancellation request withdrawn. Your booking is active again.');
    }

    /**
     * Rebuild cart items from the booking for rebooking.
     */
    public function rebook($bookingCode, Request $request)
    {
        $booking = $this->loadOwnedBooking($bookingCode);

        if (! in_array($booking->status, [Booking::STATUS_REJECTED, Booking::STATUS_CANCELLED, Booking::STATUS_EXPIRED], true)) {
            return redirect()->route('booking.show', $booking->booking_code)
                ->with('error', 'Only rejected, cancelled, or expired bookings can be rebooked.');
        }

        $count = $this->bookingRequestService->recreateCartFromBooking($booking, $request);

        return redirect()->route('cart.index')
            ->with('success', "Added {$count} item".($count === 1 ? '' : 's')." back to your Trip Basket as a new booking request. Review the dates; prices and availability are rechecked at checkout, and payments or promo codes from {$booking->booking_code} do not carry over.");
    }

    /**
     * Resolve a booking by code, restricted to its owner or an administrator.
     * 404 is returned (not 403) so booking codes cannot be probed.
     */
    protected function loadOwnedBooking(string $bookingCode): Booking
    {
        $booking = Booking::with(['items', 'user', 'history', 'payments'])
            ->where('booking_code', $bookingCode)
            ->first();

        $isOwner = auth()->check() && $booking && $booking->user_id === auth()->id();
        $isAdmin = auth('admin')->check();

        if (! $booking || (! $isOwner && ! $isAdmin)) {
            abort(404);
        }

        return $booking;
    }
}
