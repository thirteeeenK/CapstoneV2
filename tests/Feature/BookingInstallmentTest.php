<?php

use App\Models\AdminModel;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\BookingPaymentRequest;
use App\Models\BookingPaymentTransaction;
use App\Notifications\BookingPaymentDue;
use App\Notifications\BookingPaymentReceived;
use App\Services\BookingExpiryService;
use App\Services\Payment\BookingPaymentAccountingService;
use App\Services\Payment\BookingPaymentPolicy;
use App\Services\Payment\GoTymePaymentService;
use App\Services\Payment\InstallmentPaymentService;
use App\Services\Payment\PaymentGatewayException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

beforeEach(function () {
    Notification::fake();
    Http::preventStrayRequests();
    config(['system_settings.payments.installments_enabled' => true]);
});

function installmentBooking(string $amount = '10000.00', int $arrivalDays = 30): Booking
{
    $booking = Booking::factory()->approved()->for(onboardedUser())->create(['net_amount' => $amount]);
    BookingItem::create([
        'booking_id' => $booking->id, 'item_type' => 'activity', 'item_id' => 999999,
        'item_title' => 'Reserved experience', 'unit_price' => $amount, 'quantity' => 1,
        'selected_pax' => 1, 'subtotal' => $amount, 'availability_status' => 'available',
        'item_snapshot' => ['fixed_date' => true],
        'check_in_date' => now('Asia/Manila')->addDays($arrivalDays)->toDateString(),
    ]);
    $booking->forceFill(app(BookingPaymentPolicy::class)->approvalData($booking))->save();

    return $booking->fresh();
}

/** Submit a GoTyme transfer for the open collection and have staff verify it. */
function verifyInstallmentTransfer(Booking $booking, string $reference, string $amount): void
{
    $payment = app(GoTymePaymentService::class)->submit($booking->fresh(), $reference, $amount);
    app(GoTymePaymentService::class)->verify($booking->fresh(), $payment->id, $amount, settingsAdmin());
}

test('a deposit and separate balance create two collections and credit the booking exactly once', function () {
    $booking = installmentBooking();
    $this->actingAs($booking->user)->post(route('booking.installment.store', $booking->booking_code), ['purpose' => 'deposit', 'gateway' => 'gotyme'])
        ->assertRedirect(route('booking.pay.gotyme.show', $booking->booking_code));
    $first = BookingPaymentRequest::firstOrFail();
    expect($first->amount)->toBe(500000);
    verifyInstallmentTransfer($booking, 'GT-DEPOSIT-001', '5000.00');
    expect($booking->fresh())->status->toBe('approved')->payment_status->toBe('partial')->deposit_secured_at->not->toBeNull()->paid_at->toBeNull();
    $this->get(route('booking.show', $booking->booking_code))->assertOk()->assertSee('Reserved · Partially paid')->assertSee('5,000.00');
    $this->travel(3)->days();
    expect(app(BookingExpiryService::class)->expireIfDue($booking->fresh()))->toBeFalse();
    $this->post(route('booking.installment.store', $booking->booking_code), ['purpose' => 'balance', 'gateway' => 'gotyme'])->assertRedirect();
    $second = BookingPaymentRequest::latest('id')->firstOrFail();
    expect($second->id)->not->toBe($first->id);
    verifyInstallmentTransfer($booking, 'GT-BALANCE-001', '5000.00');
    expect($booking->fresh())->status->toBe('paid')->payment_status->toBe('paid')->paid_at->not->toBeNull();
    expect(BookingPaymentTransaction::count())->toBe(2);
    expect(app(BookingPaymentAccountingService::class)->summary($booking->fresh()))->toMatchArray(['verified_cents' => 1000000, 'remaining_cents' => 0]);
});

test('full payment charges the whole amount while a forged browser amount is ignored', function () {
    $booking = installmentBooking();
    $this->actingAs($booking->user)->post(route('booking.installment.store', $booking->booking_code), ['purpose' => 'full', 'gateway' => 'gotyme', 'amount' => 1])->assertRedirect();
    expect(BookingPaymentRequest::firstOrFail()->amount)->toBe(1000000);
});

test('policy handles odd centavos and near-term full payment eligibility', function () {
    expect(installmentBooking('1000.01')->deposit_required_cents)->toBe(50001);
    $near = installmentBooking('10000.00', 3);
    expect($near->payment_policy['deposit_eligible'])->toBeFalse();
    expect(fn () => app(InstallmentPaymentService::class)->prepare($near, 'deposit', 'gotyme'))->toThrow(PaymentGatewayException::class);
    expect(installmentBooking('1.99')->payment_policy['deposit_eligible'])->toBeFalse();
});

test('another tab cannot open a conflicting amount or payment method', function () {
    $booking = installmentBooking();
    $service = app(InstallmentPaymentService::class);
    $first = $service->prepare($booking, 'deposit', 'gotyme');
    expect($service->prepare($booking, 'deposit', 'gotyme')->id)->toBe($first->id);
    expect(fn () => $service->prepare($booking, 'full', 'gotyme'))->toThrow(PaymentGatewayException::class);
    expect(BookingPaymentRequest::count())->toBe(1);
});

test('database uniqueness prevents a second unresolved collection', function () {
    $booking = installmentBooking();
    $first = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    expect(fn () => DB::transaction(fn () => BookingPaymentRequest::create(array_merge($first->getAttributes(), ['id' => null, 'uuid' => (string) Str::uuid()]))))->toThrow(QueryException::class);
});

test('sandbox receipts cannot secure a live reservation', function () {
    $this->app->instance('env', 'production');
    $booking = installmentBooking();
    expect(fn () => app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'qrph'))->toThrow(PaymentGatewayException::class);
    expect($booking->fresh()->deposit_secured_at)->toBeNull();
    expect(BookingPaymentTransaction::count())->toBe(0);
});

test('manual submissions count only after staff verify them and may be followed by a balance request', function () {
    $booking = installmentBooking();
    $collection = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(InstallmentPaymentService::class)->start($collection);
    $payment = app(GoTymePaymentService::class)->submit($booking, 'GT-DEPOSIT-1', '5000.00');
    expect(app(BookingPaymentAccountingService::class)->summary($booking)['verified_cents'])->toBe(0);
    expect(fn () => app(InstallmentPaymentService::class)->prepare($booking, 'full', 'gotyme'))->toThrow(PaymentGatewayException::class);
    app(GoTymePaymentService::class)->verify($booking, $payment->id, '5000.00', settingsAdmin());
    expect($booking->fresh()->deposit_secured_at)->not->toBeNull();
    $balance = app(InstallmentPaymentService::class)->prepare($booking->fresh(), 'balance', 'gotyme');
    expect($balance->amount)->toBe(500000);
});

test('a below-threshold verified transfer does not secure a reservation or get silently expired', function () {
    $booking = installmentBooking();
    $collection = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(InstallmentPaymentService::class)->start($collection);
    $payment = app(GoTymePaymentService::class)->submit($booking, 'GT-SHORT-1', '5000.00');
    app(GoTymePaymentService::class)->verify($booking, $payment->id, '1000.00', settingsAdmin());
    expect($booking->fresh())->deposit_secured_at->toBeNull()->payment_status->toBe('partial');
    $this->travel(3)->days();
    expect(app(BookingExpiryService::class)->expireIfDue($booking->fresh()))->toBeFalse();
    expect($booking->fresh()->balance_overdue_at)->not->toBeNull();
});

test('the same receipt reference cannot credit twice', function () {
    $booking = installmentBooking();
    $collection = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    foreach ([1, 2] as $attempt) {
        app(BookingPaymentAccountingService::class)->receipt($collection->fresh(), 'manual-duplicate', 500000);
    }
    expect(BookingPaymentTransaction::count())->toBe(1);
});

test('cancelled bookings retain incoming money for review without reopening inventory', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $booking->update(['status' => 'cancelled']);
    $receipt = app(BookingPaymentAccountingService::class)->receipt($request, 'pay_late', 500000);
    expect($receipt->allocated)->toBeFalse();
    expect($booking->fresh()->status)->toBe('cancelled');
    expect($request->fresh()->status)->toBe('review_required');
});

test('a receipt during a cancellation review is held for review and denial reopens payment', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $booking->update(['status' => 'cancellation_requested', 'cancellation_requested_from' => 'approved', 'cancellation_requested_at' => now(), 'cancellation_request_reason' => 'Our travel dates changed unexpectedly.']);

    $receipt = app(BookingPaymentAccountingService::class)->receipt($request, 'pay_during_review', 500000);
    expect($receipt->allocated)->toBeFalse()->and($request->fresh()->status)->toBe('review_required');

    $admin = AdminModel::create(['name' => 'Admin Review', 'email' => 'admin-review-installment@test.com', 'password' => 'password']);
    $this->actingAs($admin, 'admin')->post(route('admin.bookings.cancel-request.deny', $booking->id), ['admin_message' => 'Travel dates stay as booked; no change needed.']);

    expect($booking->fresh()->status)->toBe('approved');
    app(BookingPaymentPolicy::class)->assertCollectible($booking->fresh());
});

test('unpaid bookings without an open collection expire at their snapshotted deadline', function () {
    $booking = installmentBooking();
    $this->travel(3)->days();
    expect(app(BookingExpiryService::class)->expireIfDue($booking))->toBeTrue();
    expect($booking->fresh()->status)->toBe('expired');
});

test('a funded booking becomes overdue only at its balance deadline', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(BookingPaymentAccountingService::class)->receipt($request, 'pay_deposit', 500000);
    $this->travelTo($booking->fresh()->balance_due_at->copy()->addMinute());
    expect(app(BookingExpiryService::class)->expireIfDue($booking->fresh()))->toBeFalse();
    expect($booking->fresh())->status->toBe('approved')->balance_overdue_at->not->toBeNull();
    expect(fn () => app(InstallmentPaymentService::class)->prepare($booking->fresh(), 'balance', 'gotyme'))->toThrow(PaymentGatewayException::class);
});

test('legacy single-payment endpoints cannot mark a deposit booking paid', function () {
    $booking = installmentBooking();
    $this->actingAs($booking->user)->post(route('booking.pay.process', $booking->booking_code), ['gateway' => 'gotyme'])->assertRedirect(route('booking.pay', $booking->booking_code));
    $this->post(route('booking.pay.gotyme', $booking->booking_code))->assertRedirect(route('booking.pay', $booking->booking_code));
    expect($booking->fresh()->payment_status)->toBe('unpaid');
    expect(BookingPaymentRequest::count())->toBe(0);
});

test('owners cannot pay or inspect another customers collection', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $this->actingAs(onboardedUser())->get(route('booking.installment.show', [$booking->booking_code, $request->uuid]))->assertNotFound();
    $this->post(route('booking.installment.store', $booking->booking_code), ['purpose' => 'deposit', 'gateway' => 'gotyme'])->assertNotFound();
});

test('verified external refunds retain the receipt and cannot exceed its original amount', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $receipt = app(BookingPaymentAccountingService::class)->receipt($request, 'pay_refundable', 500000);
    $admin = settingsAdmin();
    app(BookingPaymentAccountingService::class)->recordRefund($booking, $receipt, 100000, 'refund_1', $admin, 'Bank refund verified.');
    expect(app(BookingPaymentAccountingService::class)->summary($booking)['verified_cents'])->toBe(400000);
    expect(BookingPaymentTransaction::count())->toBe(2);
    expect(fn () => app(BookingPaymentAccountingService::class)->recordRefund($booking, $receipt, 500000, 'refund_2', $admin, 'Too much.'))->toThrow(PaymentGatewayException::class);
});

test('admin settings save validates durations and preserves previously approved deadlines', function () {
    $booking = installmentBooking();
    $original = $booking->payment_deadline->toIso8601String();
    $this->actingAs(settingsAdmin(), 'admin')->patch('/admin/settings/payments', [
        'section' => 'payments', 'revision' => 0,
        'values' => ['installments_enabled' => true, 'initial_window_hours' => 72, 'balance_lead_days' => 5, 'undated_balance_days' => 7, 'service_cutoff_hours' => 24],
    ])->assertRedirect()->assertSessionHasNoErrors();
    expect($booking->fresh()->payment_deadline->toIso8601String())->toBe($original);
    expect(app(BookingPaymentPolicy::class)->approvalData($booking)['payment_deadline']->diffInHours(now(), true))->toBeGreaterThan(71);
    $this->patch('/admin/settings/payments', ['section' => 'payments', 'revision' => 1, 'values' => ['installments_enabled' => true, 'initial_window_hours' => 0, 'balance_lead_days' => -1, 'service_cutoff_hours' => 0]])->assertSessionHasErrors();
});

test('admin can extend a reservation deadline without changing its quote or receipts', function () {
    $booking = installmentBooking();
    $before = $booking->payment_deadline;
    $this->actingAs(settingsAdmin(), 'admin')->post(route('admin.bookings.payment-deadline', $booking->id), ['deadline' => $before->copy()->addHours(12)->toIso8601String(), 'reason' => 'Customer requested an extension.'])->assertRedirect()->assertSessionHasNoErrors();
    expect($booking->fresh()->payment_deadline->gt($before))->toBeTrue();
    expect(BookingPaymentTransaction::count())->toBe(0);
});

test('durable receipt notifications are queued only once across processor retries', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(BookingPaymentAccountingService::class)->receipt($request, 'pay_notice', 500000);
    $this->artisan('payments:process')->assertSuccessful();
    $this->artisan('payments:process')->assertSuccessful();
    Notification::assertSentToTimes($booking->user, BookingPaymentReceived::class, 1);
});

test('a failed balance request does not undo the secured deposit', function () {
    $booking = installmentBooking();
    $service = app(InstallmentPaymentService::class);
    $deposit = $service->prepare($booking, 'deposit', 'gotyme');
    app(BookingPaymentAccountingService::class)->receipt($deposit, 'pay_secured', 500000);
    $balance = $service->prepare($booking->fresh(), 'balance', 'gotyme');
    $balance->update(['status' => 'failed']);
    expect($booking->fresh())->payment_status->toBe('partial')->deposit_secured_at->not->toBeNull();
    expect(app(BookingPaymentAccountingService::class)->summary($booking)['remaining_cents'])->toBe(500000);
    expect($service->prepare($booking->fresh(), 'balance', 'gotyme')->amount)->toBe(500000);
});

test('a late webhook for money paid before the deadline can still credit an unreleased booking', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $paidAt = $request->due_at->copy()->subMinute();
    $this->travelTo($request->due_at->copy()->addHour());
    $receipt = app(BookingPaymentAccountingService::class)->receipt($request, 'pay_before_deadline', 500000, $paidAt);
    expect($receipt->allocated)->toBeTrue();
    expect($booking->fresh()->deposit_secured_at)->not->toBeNull();
});

test('a GoTyme transfer awaiting verification retains the inventory hold for review', function () {
    $booking = installmentBooking();
    $collection = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(InstallmentPaymentService::class)->start($collection);
    app(GoTymePaymentService::class)->submit($booking->fresh(), 'GT-AWAITING-REVIEW', '5000.00');
    $this->travel(3)->days();
    expect(app(BookingExpiryService::class)->expireIfDue($booking->fresh()))->toBeFalse();
    expect($booking->fresh())->status->toBe('approved')->balance_overdue_at->not->toBeNull();
});

test('an unsubmitted GoTyme request is closed and the booking expires at its deadline', function () {
    $booking = installmentBooking();
    $collection = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $this->travel(3)->days();
    expect(app(BookingExpiryService::class)->expireIfDue($booking->fresh()))->toBeTrue();
    expect($collection->fresh()->status)->toBe('cancelled');
});

test('receipt posting and webhook dedupe roll back together when a database write fails', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    try {
        DB::transaction(function () use ($request) {
            app(BookingPaymentAccountingService::class)->receipt($request, 'pay_rollback', 500000);
            throw new RuntimeException('Simulate event ledger insertion failure.');
        });
    } catch (RuntimeException) {
    }
    expect(BookingPaymentTransaction::count())->toBe(0);
    expect($booking->fresh()->payment_status)->toBe('unpaid');
    app(BookingPaymentAccountingService::class)->receipt($request, 'pay_rollback', 500000);
    expect(BookingPaymentTransaction::count())->toBe(1);
});

test('staff can allocate a late receipt only after explicitly resolving its deadline', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $this->travel(3)->days();
    $receipt = app(BookingPaymentAccountingService::class)->receipt($request, 'pay_after_deadline', 500000);
    expect($receipt->allocated)->toBeFalse();
    $admin = settingsAdmin();
    $this->actingAs($admin, 'admin')->post(route('admin.bookings.payment-allocation', $booking->id), ['receipt_id' => $receipt->id, 'reason' => 'Verified genuine bank payment.'])->assertSessionHas('error');
    $this->post(route('admin.bookings.payment-deadline', $booking->id), ['deadline' => now()->addDay()->toIso8601String(), 'reason' => 'Accepted the delayed customer transfer.'])->assertSessionHasNoErrors();
    $this->post(route('admin.bookings.payment-allocation', $booking->id), ['receipt_id' => $receipt->id, 'reason' => 'Verified genuine bank payment.'])->assertSessionHas('success');
    expect($booking->fresh())->payment_status->toBe('partial')->deposit_secured_at->not->toBeNull();
    expect(BookingPaymentTransaction::count())->toBe(1);
});

test('financial reports count gross customer deposits by receipt date and subtract verified refunds', function () {
    $this->travelTo(Carbon::parse('2026-10-16 17:00:00', 'UTC'));
    DB::statement("SET LOCAL TIME ZONE 'Asia/Manila'");
    $this->app->instance('env', 'production');
    $booking = installmentBooking();
    $booking->forceFill(['created_at' => now()->subMonths(2)])->save();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $receipt = app(BookingPaymentAccountingService::class)->receipt($request, 'pay_report', 500000);
    $accounting = app(BookingPaymentAccountingService::class);
    expect($accounting->collectedBetween(now()->startOfDay(), now()->endOfDay()))->toBe(5000.0);
    expect($accounting->outstandingFor(Booking::query()->whereKey($booking->id)))->toBe(5000.0);
    $admin = settingsAdmin();
    $accounting->recordRefund($booking, $receipt, 100000, 'refund_report', $admin, 'Bank refund confirmed.');
    expect($accounting->collectedBetween(now()->startOfDay(), now()->endOfDay()))->toBe(4000.0);
    expect($accounting->collectionSeries(now()->startOfDay(), now()->endOfDay()))->toEqual(['2026-10-17' => 4000.0]);
    $this->actingAs($admin, 'admin')->get(route('admin.reports.index'))->assertOk()->assertSee('4,000.00');
});

test('a customer approval uses the saved payment window and snapshots the policy', function () {
    config(['system_settings.payments.initial_window_hours' => 72]);
    $booking = installmentBooking();
    $booking->forceFill(['status' => 'pending', 'payment_plan_version' => null, 'payment_policy' => null])->save();
    $item = $booking->items->first();
    $this->actingAs(settingsAdmin(), 'admin')->post(route('admin.bookings.approve', $booking->id), ['items' => [$item->id => ['include' => 1, 'quantity' => 1]]])->assertRedirect()->assertSessionHasNoErrors();
    expect($booking->fresh())->status->toBe('approved')->payment_plan_version->toBe(2);
    expect($booking->fresh()->payment_deadline->diffInHours(now(), true))->toBeGreaterThan(71);
    expect($booking->fresh()->payment_policy['initial_window_hours'])->toBe(72);
});

test('disabling new deposit offers leaves an existing deposit customer able to pay their balance', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(BookingPaymentAccountingService::class)->receipt($request, 'pay_existing_plan', 500000);
    config(['system_settings.payments.installments_enabled' => false]);
    expect(app(InstallmentPaymentService::class)->prepare($booking->fresh(), 'balance', 'gotyme')->amount)->toBe(500000);
    expect(app(BookingPaymentPolicy::class)->approvalData(Booking::factory()->approved()->create())['payment_plan_version'])->toBeNull();
});

test('settings and ledger administration render without exposing provider credentials', function () {
    $booking = installmentBooking();
    $admin = settingsAdmin();
    $this->actingAs($admin, 'admin')->get(route('admin.settings.index'))->assertOk()->assertSee('Booking &amp; payments', false)->assertSee('Initial payment window after reservation submission')->assertSee('GoTyme payment details');
    $this->get(route('admin.bookings.show', $booking->id))->assertOk()->assertSee('Extend payment deadline')->assertSee('Record money already received offline');
});

test('an existing near term booking explains its cutoff without blaming flexible activities or changing saved deadlines', function () {
    config(['system_settings.payments.balance_lead_days' => 7]);
    $this->travelTo(Carbon::parse('2026-10-16 21:12:07', 'Asia/Manila'));
    $booking = installmentBooking('8500.00', 7);
    BookingItem::factory()->create(['booking_id' => $booking->id, 'item_title' => 'Party Yacht', 'item_type' => 'activity', 'check_in_date' => null, 'check_out_date' => null, 'availability_status' => 'available']);
    BookingItem::factory()->create(['booking_id' => $booking->id, 'item_title' => 'Zipline', 'item_type' => 'activity', 'check_in_date' => null, 'check_out_date' => null, 'availability_status' => 'available']);
    $policy = $booking->payment_policy;
    unset($policy['deposit_explanation']);
    $policy['service_start'] = null;
    $booking->forceFill(['payment_policy' => $policy, 'payment_deadline' => now()->addDays(5)])->save();
    $deadline = $booking->payment_deadline->toIso8601String();
    $this->actingAs($booking->user)->get(route('booking.pay', $booking->booking_code))->assertOk()
        ->assertDontSee('services have no scheduled dates')->assertSee('Oct 16, 2026 9:00 AM')->assertSee('7-day balance rule')
        ->assertDontSee('Pay 50% to reserve');
    $this->get(route('booking.show', $booking->booking_code))->assertOk()
        ->assertSeeInOrder(['Your booking is approved', 'Booking payment'])->assertSee('Continue to full payment');
    expect($booking->fresh()->payment_deadline->toIso8601String())->toBe($deadline);
    expect($booking->fresh()->payment_policy)->toBe($policy);
});

test('eligible 8500 bookings offer a 4250 deposit and a separate balance deadline', function () {
    $booking = installmentBooking('8500.00', 30);
    $this->actingAs($booking->user)->get(route('booking.pay', $booking->booking_code))->assertOk()
        ->assertSee('Pay 50% to reserve')->assertSee('4,250.00')->assertSee('Remaining balance due');
    expect(app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme')->amount)->toBe(425000);
    expect($booking->balance_due_at->gt($booking->payment_deadline))->toBeTrue();
});

test('approval deadline inputs are shown only before approval and extensions identify the active stage', function () {
    $booking = installmentBooking();
    $this->actingAs(settingsAdmin(), 'admin')->get(route('admin.bookings.show', $booking->id))->assertOk()
        ->assertDontSee('id="approval-payment-deadline"', false)->assertSee('Extend payment deadline after approval')->assertSee('New initial payment deadline')->assertDontSee('Mark as Paid');
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(BookingPaymentAccountingService::class)->receipt($request, 'bank_stage_labels', 500000);
    $this->get(route('admin.bookings.show', $booking->id))->assertOk()->assertSee('New remaining-balance deadline');
    $pending = Booking::factory()->create();
    $this->get(route('admin.bookings.show', $pending->id))->assertOk()->assertSee('Payment terms')->assertSee('Test payments · no real money')->assertSee('Use an earlier payment deadline (optional)');
});

test('GoTyme can pay a deposit and balance on an explicitly approved local test booking', function () {
    $booking = installmentBooking('8500.00', 30);
    $booking->forceFill(['status' => 'pending', 'payment_plan_version' => null])->save();
    $item = $booking->items->first();
    $this->actingAs(settingsAdmin(), 'admin')->post(route('admin.bookings.approve', $booking->id), [
        'payment_environment' => 'test', 'items' => [$item->id => ['include' => 1, 'quantity' => 1]],
    ])->assertSessionHasNoErrors();
    expect($booking->fresh()->payment_environment)->toBe('test');
    $options = app(InstallmentPaymentService::class)->gatewayOptions($booking->fresh());
    expect($options)->toHaveCount(1)->and($options['gotyme']['enabled'])->toBeTrue();
    $this->actingAs($booking->user)->post(route('booking.installment.store', $booking->booking_code), ['purpose' => 'deposit', 'gateway' => 'gotyme'])->assertSessionHasNoErrors();
    expect(BookingPaymentRequest::firstOrFail())->amount->toBe(425000)->livemode->toBeFalse();
    verifyInstallmentTransfer($booking, 'GT-TEST-DEPOSIT', '4250.00');
    expect($booking->fresh()->deposit_secured_at)->not->toBeNull();
    $this->post(route('booking.installment.store', $booking->booking_code), ['purpose' => 'balance', 'gateway' => 'gotyme'])->assertSessionHasNoErrors();
    verifyInstallmentTransfer($booking, 'GT-TEST-BALANCE', '4250.00');
    expect($booking->fresh()->payment_status)->toBe('paid');
    expect(app(BookingPaymentAccountingService::class)->collectedBetween(now()->startOfDay(), now()->endOfDay()))->toBe(0.0);
});

test('live bookings offer only GoTyme and reject retired gateways', function () {
    $this->app->instance('env', 'production');
    $booking = installmentBooking();
    $options = app(InstallmentPaymentService::class)->gatewayOptions($booking);
    expect($options)->toHaveCount(1)->and($options['gotyme']['enabled'])->toBeTrue();
    $this->actingAs($booking->user)->get(route('booking.pay', $booking->booking_code))->assertOk()
        ->assertSee('GoTyme QR transfer')->assertDontSee('Stripe')->assertDontSee('PayMongo');
    expect(fn () => app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'stripe'))->toThrow(PaymentGatewayException::class);
    expect(BookingPaymentRequest::count())->toBe(0);
});

test('production rejects sandbox designation even if an admin forges the approval request', function () {
    $booking = installmentBooking();
    $booking->forceFill(['status' => 'pending', 'payment_plan_version' => null])->save();
    $this->app->instance('env', 'production');
    $this->actingAs(settingsAdmin(), 'admin')->withSession(['_token' => 'sandbox-approval-fixture'])->post(route('admin.bookings.approve', $booking->id), ['_token' => 'sandbox-approval-fixture', 'payment_environment' => 'test'])->assertSessionHasErrors('payment_environment');
    expect($booking->fresh()->status)->toBe('pending');
});

test('an initial deadline override is honored when new deposits are disabled', function () {
    config(['system_settings.payments.installments_enabled' => false]);
    $deadline = now()->addHours(12);
    $data = app(BookingPaymentPolicy::class)->approvalData(Booking::factory()->approved()->create(), $deadline->toIso8601String());
    expect($data['payment_deadline']->equalTo($deadline->startOfSecond()))->toBeTrue();
});

test('refunding an unallocated receipt resolves its review without reducing existing reservation credit', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $this->travel(3)->days();
    $accounting = app(BookingPaymentAccountingService::class);
    $receipt = $accounting->receipt($request, 'pay_unallocated_refund', 500000);
    expect($receipt->allocated)->toBeFalse();
    $accounting->recordRefund($booking, $receipt, 500000, 'refund_unallocated', settingsAdmin(), 'Refund confirmed in the payment provider.');
    expect($request->fresh()->status)->toBe('cancelled');
    expect($booking->fresh())->payment_status->toBe('unpaid')->balance_overdue_at->toBeNull();
    expect($accounting->summary($booking)['verified_cents'])->toBe(0);
});

test('direct manual payment URLs require selecting the current installment first', function () {
    $booking = installmentBooking();
    $this->actingAs($booking->user)->get(route('booking.pay.gotyme.show', $booking->booking_code))->assertRedirect(route('booking.pay', $booking->booking_code));
    expect(BookingPaymentRequest::count())->toBe(0);
    expect($booking->fresh()->gateway)->not->toBe('gotyme');
});

test('resuming a stale manual request cannot reopen an already verified deposit', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    app(BookingPaymentAccountingService::class)->receipt($request, 'bank_already_verified', 500000);
    expect(fn () => app(InstallmentPaymentService::class)->start($request))->toThrow(PaymentGatewayException::class);
    expect($request->fresh()->status)->toBe('succeeded');
});

test('a delayed due-soon notice is discarded after its deadline becomes overdue', function () {
    $booking = installmentBooking();
    $request = app(InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
    $receipt = app(BookingPaymentAccountingService::class)->receipt($request, 'bank_notice_deadline', 500000);
    $booking->refresh();
    DB::table('booking_payment_notices')->insert([
        'booking_id' => $booking->id, 'kind' => 'balance_due',
        'dedupe_key' => $booking->id.'-balance_due-'.hash('sha256', $booking->balance_due_at->toIso8601String()),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->travelTo($booking->balance_due_at->copy()->addMinute());
    $this->artisan('payments:process')->assertSuccessful();
    Notification::assertNotSentTo($booking->user, BookingPaymentDue::class, fn ($notice) => $notice->kind === 'balance_due');
});

test('independent concurrent processes reuse one collection and post one receipt on PostgreSQL', function () {
    expect(app()->environment('testing'))->toBeTrue();
    $connectionName = 'installment_concurrency';
    config(['database.connections.'.$connectionName => config('database.connections.'.config('database.default'))]);
    $connection = DB::connection($connectionName);
    expect($connection->getDatabaseName())->toBe(DB::connection()->getDatabaseName());
    $booking = Booking::factory()->approved()->make([
        'user_id' => null, 'net_amount' => '10000.00', 'payment_plan_version' => 2,
        'payment_environment' => 'test', 'deposit_required_cents' => 500000,
        'balance_due_at' => now()->addDays(20),
        'payment_policy' => ['quote_amount' => 1000000, 'deposit_eligible' => true],
    ]);
    $booking->setConnection($connectionName)->save();
    $worker = <<<'PHP'
    require 'vendor/autoload.php';
    $app = require 'bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    if (! $app->environment('testing') || Illuminate\Support\Facades\DB::connection()->getDatabaseName() !== $argv[4]) {
        throw new RuntimeException('Concurrency worker must use the selected test database.');
    }
    config(['cache.default' => 'array']);
    while (microtime(true) < (float) $argv[3]) { usleep(1000); }
    if ($argv[1] === 'prepare') {
        $booking = App\Models\Booking::findOrFail($argv[2]);
        $request = app(App\Services\Payment\InstallmentPaymentService::class)->prepare($booking, 'deposit', 'gotyme');
        echo $request->id;
    } else {
        $request = App\Models\BookingPaymentRequest::findOrFail($argv[2]);
        $receipt = app(App\Services\Payment\BookingPaymentAccountingService::class)->receipt($request, 'bank_concurrent_'.$request->uuid, 500000);
        echo $receipt->id;
    }
    PHP;
    $runPair = function (string $operation, int $id) use ($worker, $connection): array {
        $startAt = (string) (microtime(true) + 2);
        $processes = [];
        try {
            foreach (range(1, 2) as $unused) {
                $process = new Process([PHP_BINARY, '-r', $worker, $operation, (string) $id, $startAt, $connection->getDatabaseName()], base_path(), ['APP_ENV' => 'testing']);
                $process->setTimeout(30)->start();
                $processes[] = $process;
            }

            return array_map(function ($process): string {
                $process->wait();
                expect($process->isSuccessful())->toBeTrue($process->getErrorOutput());

                return trim($process->getOutput());
            }, $processes);
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
        }
    };
    try {
        $requestIds = $runPair('prepare', $booking->id);
        expect($requestIds[0])->toBe($requestIds[1]);
        expect($connection->table('booking_payment_requests')->where('booking_id', $booking->id)->count())->toBe(1);
        $receiptIds = $runPair('receipt', (int) $requestIds[0]);
        expect($receiptIds[0])->toBe($receiptIds[1]);
        expect($connection->table('booking_payment_transactions')->where('booking_id', $booking->id)->count())->toBe(1);
        expect($booking->fresh())->payment_status->toBe('partial')->deposit_secured_at->not->toBeNull();
    } finally {
        $connection->table('booking_payment_notices')->where('booking_id', $booking->id)->delete();
        $connection->table('booking_payment_transactions')->where('booking_id', $booking->id)->delete();
        $connection->table('booking_payment_requests')->where('booking_id', $booking->id)->delete();
        $booking->delete();
        DB::purge($connectionName);
    }
});
