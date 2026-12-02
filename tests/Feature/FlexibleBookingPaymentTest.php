<?php

use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\BookingPaymentRequest;
use App\Models\BookingPaymentTransaction;
use App\Services\Payment\BookingPaymentPolicy;
use App\Services\Payment\GoTymePaymentService;
use App\Services\Payment\InstallmentPaymentService;
use App\Services\Payment\PaymentEnvironmentResolver;
use App\Services\Payment\PaymentGatewayException;
use App\Services\SystemSettingsService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(Carbon::parse('2026-10-16 21:12:00', 'Asia/Manila'));
    Notification::fake();
    Http::preventStrayRequests();
    config(['system_settings.payments.installments_enabled' => true]);
});

function flexiblePaymentBooking(?string $roomDate = null, ?string $tripDate = null): Booking
{
    $booking = Booking::factory()->approved()->for(onboardedUser())->create([
        'net_amount' => '8500.00', 'trip_itineraries' => $tripDate ? [['start_date' => $tripDate, 'days' => []]] : null,
    ]);
    BookingItem::factory()->create(['booking_id' => $booking->id, 'item_type' => 'activity', 'item_title' => 'Flexible island activity',
        'check_in_date' => null, 'check_out_date' => null, 'availability_status' => 'available']);
    if ($roomDate) {
        BookingItem::factory()->create(['booking_id' => $booking->id, 'item_type' => 'room', 'item_title' => 'Fixed hotel stay',
            'check_in_date' => $roomDate, 'check_out_date' => Carbon::parse($roomDate)->addDays(2), 'availability_status' => 'available']);
    }
    $booking->forceFill(app(BookingPaymentPolicy::class)->approvalData($booking))->save();

    return $booking->fresh();
}

test('undated activity bookings offer fixed deposit and an approval relative balance without assigning activity dates', function () {
    $booking = flexiblePaymentBooking();
    expect($booking)->payment_environment->toBe('test')->deposit_required_cents->toBe(425000);
    expect($booking->payment_policy)->toMatchArray(['deposit_eligible' => true, 'balance_rule' => 'after_approval', 'anchor_source' => 'approval']);
    expect($booking->payment_deadline->timezone('Asia/Manila')->toDateTimeString())->toBe('2026-10-18 21:12:00');
    expect($booking->balance_due_at->timezone('Asia/Manila')->toDateTimeString())->toBe('2026-10-23 21:12:00');
    expect($booking->items->first()->check_in_date)->toBeNull();
    $this->actingAs($booking->user)->get(route('booking.pay', $booking->booking_code))->assertOk()
        ->assertSee('Pay 50% to reserve')->assertSee('4,250.00')->assertSee('configured window after approval');
});

test('undated activities do not block deposits anchored to a fixed room or confirmed trip', function (?string $room, ?string $trip, string $source) {
    $booking = flexiblePaymentBooking($room, $trip);
    expect($booking->payment_policy)->toMatchArray(['deposit_eligible' => true, 'balance_rule' => 'before_travel', 'anchor_source' => $source]);
    expect($booking->balance_due_at->timezone('Asia/Manila')->toDateTimeString())->toBe('2026-10-30 09:00:00');
})->with([
    ['2026-11-01', null, 'fixed_service'],
    [null, '2026-11-01', 'confirmed_trip'],
    ['2026-11-03', '2026-11-01', 'confirmed_trip'],
]);

test('optional activity dates do not become fixed payment commitments', function () {
    $booking = flexiblePaymentBooking();
    $booking->items->first()->update(['check_in_date' => '2026-10-17', 'item_snapshot' => ['fixed_date' => false]]);
    $terms = app(BookingPaymentPolicy::class)->approvalData($booking->fresh());
    expect($terms['payment_policy']['balance_rule'])->toBe('after_approval');
    expect($terms['payment_policy']['deposit_eligible'])->toBeTrue();
    expect($booking->fresh()->balance_due_at->equalTo($booking->balance_due_at))->toBeTrue();
});

test('near term room bookings explain their real cutoff without blaming flexible activities', function () {
    config(['system_settings.payments.balance_lead_days' => 7]);
    $booking = flexiblePaymentBooking('2026-10-23');
    expect($booking->payment_policy['deposit_eligible'])->toBeFalse();
    $reason = app(BookingPaymentPolicy::class)->depositUnavailableReason($booking);
    expect($reason)->toContain('Oct 16, 2026 9:00 AM')->not->toContain('no scheduled dates');
    expect($booking->items->where('item_type', 'activity')->first()->check_in_date)->toBeNull();
});

test('extending an initial deadline preserves the Philippine time entered by the admin', function () {
    config(['app.timezone' => 'UTC']);
    $booking = flexiblePaymentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');

    $this->actingAs(settingsAdmin(), 'admin')->post(route('admin.bookings.payment-deadline', $booking->id), [
        'deadline' => '2026-10-20T21:12',
        'reason' => 'Customer requested additional time for the deposit.',
    ])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect($booking->fresh()->payment_deadline->timezone('Asia/Manila')->toDateTimeString())->toBe('2026-10-20 21:12:00');
    expect($request->fresh()->due_at->timezone('Asia/Manila')->toDateTimeString())->toBe('2026-10-20 21:12:00');
});

test('initial and balance deadlines must be strictly ordered even for an explicit override', function () {
    $booking = flexiblePaymentBooking();
    expect(fn () => app(BookingPaymentPolicy::class)->approvalData($booking, $booking->balance_due_at->toIso8601String()))->toThrow(ValidationException::class);
});

test('flexible balance window settings reject a window no longer than initial collection', function () {
    $this->actingAs(settingsAdmin(), 'admin')->patch('/admin/settings/payments', [
        'section' => 'payments', 'revision' => 0,
        'values' => ['installments_enabled' => true, 'initial_window_hours' => 48, 'undated_balance_days' => 2, 'balance_lead_days' => 7, 'service_cutoff_hours' => 24],
    ])->assertSessionHasErrors('values.undated_balance_days');
});

test('local mode is always test despite a forged live selection and live configuration', function () {
    $this->app->instance('env', 'local');
    config(['services.payment.mode' => 'live']);
    $booking = flexiblePaymentBooking();
    $terms = app(BookingPaymentPolicy::class)->approvalData($booking, null, 'live');
    expect($terms['payment_environment'])->toBe('test');
    foreach (app(InstallmentPaymentService::class)->gatewayOptions($booking) as $option) {
        expect($option['enabled'])->toBeTrue();
    }
});

test('local manual GoTyme shows the configured QR with a test-mode warning and credits only simulated verified money', function () {
    app(SystemSettingsService::class)->save('gotyme', ['account_name' => 'SunnyTrips Test Account', 'account_number' => '0123 4567 8901'], 0, settingsAdmin());
    $booking = flexiblePaymentBooking();
    $service = app(InstallmentPaymentService::class);
    foreach (['deposit', 'balance'] as $purpose) {
        $request = $service->prepare($booking->fresh(), $purpose, 'gotyme');
        $service->start($request);
        $this->actingAs($booking->user)->get(route('booking.pay.gotyme.show', $booking->booking_code))->assertOk()
            ->assertSee('Test mode: do not send real money')->assertSee('SunnyTrips Test Account')->assertSee('0123 4567 8901')
            ->assertSee(asset(SystemSettingsService::DEFAULT_GOTYME_QR), false);
        $payment = app(GoTymePaymentService::class)->submit($booking->fresh(), 'TEST-'.$purpose, '4250.00');
        app(GoTymePaymentService::class)->verify($booking->fresh(), $payment->id, '4250.00', settingsAdmin());
    }
    expect($booking->fresh()->payment_status)->toBe('paid');
    expect(BookingPaymentTransaction::where('livemode', true)->count())->toBe(0);
    Http::assertNothingSent();
});

test('retired gateways cannot open an installment collection', function (string $gateway) {
    $booking = flexiblePaymentBooking();
    expect(fn () => app(InstallmentPaymentService::class)->prepare($booking, 'deposit', $gateway))->toThrow(PaymentGatewayException::class);
    expect(BookingPaymentRequest::count())->toBe(0);
    $this->actingAs($booking->user)->post(route('booking.installment.store', $booking->booking_code), ['purpose' => 'deposit', 'gateway' => $gateway])
        ->assertSessionHasErrors('gateway');
    expect(app(InstallmentPaymentService::class)->gatewayOptions($booking))->toHaveKeys(['gotyme'])->toHaveCount(1);
    Http::assertNothingSent();
})->with(['paymongo', 'qrph', 'stripe']);

test('production approvals resolve live and only GoTyme can collect their reservations', function () {
    $this->app->instance('env', 'production');
    $booking = flexiblePaymentBooking(null, '2026-11-01');
    expect($booking->payment_environment)->toBe('live');
    expect(app(InstallmentPaymentService::class)->gatewayOptions($booking)['gotyme']['enabled'])->toBeTrue();
    expect(app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme')->livemode)->toBeTrue();
});

test('local correction previews without writes and applies repeat safely without resetting deadlines', function () {
    $booking = flexiblePaymentBooking();
    $booking->update(['payment_environment' => 'live']);
    $deadline = $booking->payment_deadline->toIso8601String();
    $this->artisan('payments:correct-local', ['booking' => [$booking->id]])->assertSuccessful();
    expect($booking->fresh()->payment_environment)->toBe('live');
    $this->artisan('payments:correct-local', ['booking' => [$booking->id], '--apply' => true])->assertSuccessful();
    $this->artisan('payments:correct-local', ['booking' => [$booking->id], '--apply' => true])->assertSuccessful();
    expect($booking->fresh()->payment_environment)->toBe('test');
    expect($booking->fresh()->payment_deadline->toIso8601String())->toBe($deadline);
    expect($booking->history()->count())->toBe(1);
});

test('local corrections refuse payment history and cannot run in production', function () {
    $booking = flexiblePaymentBooking();
    app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $this->artisan('payments:correct-local', ['booking' => [$booking->id], '--apply' => true])->assertFailed();
    $this->app->instance('env', 'production');
    $this->artisan('payments:correct-local', ['booking' => [$booking->id], '--apply' => true])->assertFailed();
    expect(BookingPaymentRequest::count())->toBe(1);
});

test('unknown deployment environments fail closed until an explicit payment mode is configured', function () {
    $this->app->instance('env', 'staging');
    config(['services.payment.mode' => null]);
    expect(fn () => app(PaymentEnvironmentResolver::class)->mode())->toThrow(PaymentGatewayException::class);
});
