<?php

use App\Models\ActivityModel;
use App\Models\AddOnModel;
use App\Models\AdminModel;
use App\Models\Booking;
use App\Models\CartItem;
use App\Models\DestinationModel;
use App\Models\Package;
use App\Models\RoomType;
use App\Models\User;
use App\Notifications\BookingApproved;
use App\Notifications\BookingExpired;
use App\Notifications\BookingPaid;
use App\Notifications\BookingRejected;
use App\Services\Payment\GoTymePaymentService;
use App\Services\RoomAvailabilityService;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();

    $this->room = RoomType::factory()->create([
        'room_name' => 'Deluxe Ocean View',
        'base_price' => 2000.00,
        'base_occupancy' => 2,
        'max_occupancy' => 4,
        'extra_person_fee' => 500.00,
        'total_rooms' => 5,
    ]);

    $this->user = onboardedUser();

    $this->admin = AdminModel::create([
        'name' => 'Test Admin',
        'email' => 'admin@sunnytripstest.com',
        'password' => 'password',
    ]);
});

function addRoomToCart(User $user, RoomType $room): CartItem
{
    return CartItem::create([
        'user_id' => $user->id,
        'item_type' => 'room',
        'item_id' => $room->id,
        'quantity' => 1,
        'check_in_date' => '2026-12-01',
        'check_out_date' => '2026-12-04',
        'selected_pax' => 2,
        'is_selected' => true,
    ]);
}

it('refuses checkout when a basket listing was hidden after it was added', function () {
    addRoomToCart($this->user, $this->room);
    $this->room->update(['is_shown' => false]);

    $this->actingAs($this->user)->postJson(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ])->assertUnprocessable()->assertJsonValidationErrors('cart');

    expect(Booking::count())->toBe(0);
});

it('creates a pending booking from the cart via checkout', function () {
    addRoomToCart($this->user, $this->room);

    $response = $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'special_requests' => null,
        'guest_manifest' => json_encode([
            ['full_name' => 'Juan Dela Cruz', 'category' => 'Adult', 'special_notes' => ''],
        ]),
    ]);

    $response->assertOk()->assertJson(['success' => true]);

    $booking = Booking::first();
    expect($booking)->not->toBeNull()
        ->and($booking->status)->toBe('pending')
        ->and($booking->payment_status)->toBe('unpaid')
        ->and($booking->total_amount)->toBe('6000.00')
        ->and($booking->net_amount)->toBe('6000.00')
        ->and($booking->booking_code)->toMatch('/^ST-\d{4}-[A-Z0-9]{5}$/');

    expect($booking->items)->toHaveCount(1)
        ->and($booking->items->first()->item_title)->toContain('Deluxe Ocean View');

    expect(CartItem::count())->toBe(0);
});

it('admin can approve a pending booking opening a 48-hour payment window', function () {
    $cartItem = addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();

    $this->actingAs($this->admin, 'admin')->post(route('admin.bookings.approve', $booking->id), [
        'items' => [
            $booking->items->first()->id => ['include' => '1', 'quantity' => 1],
        ],
        'admin_notes' => 'Welcome!',
    ])->assertRedirect(route('admin.bookings.show', $booking->id));

    $booking->refresh();
    expect($booking->status)->toBe('approved')
        ->and($booking->approved_at)->not->toBeNull()
        ->and($booking->payment_deadline)->not->toBeNull()
        ->and(now()->diffInHours($booking->payment_deadline, false))->toBeLessThanOrEqual(48)
        ->and($booking->reviewed_by_admin_id)->toBe($this->admin->id);

    $item = $booking->items->first();
    expect($item->availability_status)->toBe('available');

    Notification::assertSentTo($this->user, BookingApproved::class);
});

it('leaves a pending booking unchanged when approval excludes every item', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();
    $item = $booking->items->first();

    $this->actingAs($this->admin, 'admin')->post(route('admin.bookings.approve', $booking->id), [
        'items' => [
            $item->id => ['include' => '0', 'quantity' => 1, 'admin_note' => 'Sold out for these dates'],
        ],
    ])->assertRedirect();

    $booking->refresh();
    $item->refresh();

    expect($booking->status)->toBe(Booking::STATUS_PENDING)
        ->and($item->availability_status)->toBe('pending')
        ->and($item->admin_note)->toBeNull()
        ->and((float) $booking->total_amount)->toBe(6000.00)
        ->and((float) $booking->net_amount)->toBe(6000.00);
});

it('prevents one user from modifying another users cart item', function () {
    $victimItem = addRoomToCart($this->user, $this->room);
    $attacker = onboardedUser();

    $this->actingAs($attacker)->patchJson(route('cart.update', $victimItem->id), [
        'quantity' => 4,
    ])->assertNotFound();

    $this->actingAs($attacker)->postJson(route('cart.toggle', $victimItem->id))->assertOk();
    $this->actingAs($attacker)->deleteJson(route('cart.remove', $victimItem->id))->assertOk();

    expect($victimItem->fresh())->not->toBeNull()
        ->and($victimItem->fresh()->quantity)->toBe(1)
        ->and($victimItem->fresh()->is_selected)->toBeTrue();
});

it('rejects checkout when another held booking exhausts enclosing room dates', function () {
    $this->room->update(['total_rooms' => 1]);
    addRoomToCart($this->user, $this->room);

    $heldBooking = Booking::factory()->create(['status' => Booking::STATUS_PENDING]);
    $heldBooking->items()->create([
        'item_type' => 'room',
        'item_id' => $this->room->id,
        'item_title' => $this->room->room_name,
        'unit_price' => 2000,
        'quantity' => 1,
        'selected_pax' => 2,
        'check_in_date' => '2026-11-30',
        'check_out_date' => '2026-12-05',
        'nights' => 5,
        'subtotal' => 10000,
    ]);

    $this->actingAs($this->user)->postJson(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
    ])->assertUnprocessable();

    expect(Booking::where('user_id', $this->user->id)->count())->toBe(0)
        ->and(CartItem::where('user_id', $this->user->id)->count())->toBe(1);
});

it('rejects a room manifest that exceeds the rooms maximum occupancy', function () {
    addRoomToCart($this->user, $this->room);
    $manifest = collect(range(1, 5))->map(fn (int $number) => [
        'full_name' => "Guest {$number}",
        'category' => 'Adult',
        'special_notes' => '',
    ])->all();

    $this->actingAs($this->user)->postJson(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => json_encode($manifest),
    ])->assertJsonValidationErrors('guest_manifest');

    expect(Booking::count())->toBe(0);
});

it('rejects a pending booking with a required reason', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();

    $this->actingAs($this->admin, 'admin')->post(route('admin.bookings.reject', $booking->id), [])
        ->assertSessionHasErrors('rejection_reason');

    $this->actingAs($this->admin, 'admin')->post(route('admin.bookings.reject', $booking->id), ['rejection_reason' => 'Rooms unavailable'])
        ->assertRedirect();

    $booking->refresh();
    expect($booking->status)->toBe('rejected')
        ->and($booking->rejection_reason)->toBe('Rooms unavailable');

    Notification::assertSentTo($this->user, BookingRejected::class);
});

it('expires approved bookings after the 48-hour window', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();
    $booking->status = 'approved';
    $booking->payment_deadline = now()->subHour();
    $booking->save();

    $this->artisan('bookings:expire')->assertSuccessful();

    $booking->refresh();
    expect($booking->status)->toBe('expired')
        ->and($booking->expired_at)->not->toBeNull();

    Notification::assertSentTo($this->user, BookingExpired::class);
});

it('marks a booking paid after staff verify its GoTyme transfer', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();
    $booking->status = 'approved';
    $booking->payment_deadline = now()->addHours(48);
    $booking->save();

    $this->actingAs($this->user)->post(route('booking.pay.gotyme.submit', $booking->booking_code), [
        'sender_ref' => 'GOTYME-FLOW-001', 'claimed_amount' => number_format((float) $booking->net_amount, 2, '.', ''),
    ])->assertRedirect(route('booking.pay.gotyme.show', $booking->booking_code));
    $payment = $booking->payments()->firstOrFail();
    app(GoTymePaymentService::class)->verify($booking, $payment->id, (string) $booking->net_amount, settingsAdmin());

    $booking->refresh();
    expect($booking->status)->toBe('paid')
        ->and($booking->payment_status)->toBe('paid')
        ->and($booking->paid_at)->not->toBeNull();

    Notification::assertSentTo($this->user, BookingPaid::class);
});

it('allows the user to request cancellation on a pending booking via admin review', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();

    $this->actingAs($this->user)->post(route('booking.cancel', $booking->booking_code), [
        'reason' => 'Change of plans, need to cancel this booking for personal reasons.',
    ])->assertRedirect(route('booking.show', $booking->booking_code));

    $booking->refresh();
    expect($booking->status)->toBe(Booking::STATUS_CANCELLATION_REQUESTED)
        ->and($booking->cancellation_requested_at)->not->toBeNull()
        ->and($booking->cancellation_request_reason)->toBe('Change of plans, need to cancel this booking for personal reasons.')
        ->and($booking->isHoldStatus())->toBeTrue();
});

it('rebooks items back into the cart after expiry', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();
    $booking->status = 'expired';
    $booking->expired_at = now();
    $booking->save();

    $this->actingAs($this->user)->post(route('booking.rebook', $booking->booking_code))
        ->assertRedirect(route('cart.index'));

    expect(CartItem::count())->toBe(1)
        ->and(CartItem::first()->item_id)->toBe($this->room->id);
});

it('submits a rebooking as a new linked request without carrying over payments', function () {
    addRoomToCart($this->user, $this->room);
    $request = ['contact_name' => 'Juan Dela Cruz', 'contact_email' => $this->user->email, 'contact_phone' => '09171234567', 'guest_manifest' => null];
    $this->actingAs($this->user)->post(route('checkout.process'), $request);
    $original = Booking::first();
    $original->update(['status' => 'cancelled', 'payment_status' => 'refunded']);

    $this->post(route('booking.rebook', $original->booking_code));
    $this->post(route('checkout.process'), $request)->assertOk();

    $rebooked = Booking::whereKeyNot($original->id)->sole();
    expect($rebooked)->rebooked_from_booking_id->toBe($original->id)->payment_status->toBe(Booking::PAYMENT_UNPAID)
        ->and($rebooked->history()->pluck('note')->join(' '))->toContain($original->booking_code)->toContain('not transferred')
        ->and($original->history()->pluck('note')->join(' '))->toContain('Rebooked as new request '.$rebooked->booking_code);
});

it('holds inventory in availability counts and releases on expiry', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $service = app(RoomAvailabilityService::class);
    $result = $service->check($this->room, now()->parse('2026-12-01'), now()->parse('2026-12-04'));

    expect($result['booked_count'])->toBe(1)
        ->and($result['remaining'])->toBe(4)
        ->and($result['available'])->toBeTrue();

    Booking::first()->update(['status' => 'expired']);

    $released = $service->check($this->room, now()->parse('2026-12-01'), now()->parse('2026-12-04'));
    expect($released['booked_count'])->toBe(0)
        ->and($released['remaining'])->toBe(5);
});

it('redirects unauthenticated visitors away from booking pages', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();

    auth()->logout();

    $this->get(route('booking.show', $booking->booking_code))
        ->assertRedirect(route('login'));
    $this->post(route('booking.pay.gotyme', $booking->booking_code))
        ->assertRedirect(route('login'));
    $this->post(route('booking.cancel', $booking->booking_code))
        ->assertRedirect(route('login'));
});

it('hides another user booking (IDOR) with a 404 for owner-only views', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'special_requests' => 'Contact: 09171234567, Email: victim@mail.com',
        'guest_manifest' => '[{"full_name":"Victim","category":"Adult","special_notes":""}]',
    ]);

    $booking = Booking::first();

    $attacker = onboardedUser();

    $this->actingAs($attacker)->get(route('booking.show', $booking->booking_code))->assertNotFound();
    $this->actingAs($attacker)->post(route('booking.cancel', $booking->booking_code))->assertNotFound();
    $this->actingAs($attacker)->post(route('booking.pay.gotyme', $booking->booking_code))->assertNotFound();

    $booking->refresh();
    expect($booking->status)->toBe('pending');
});

it('allows the owner but not others to view booking pages', function () {
    addRoomToCart($this->user, $this->room);
    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ]);

    $booking = Booking::first();

    $this->actingAs($this->user)->get(route('booking.show', $booking->booking_code))->assertOk();
});

it('correctly calculates activity range pricing and airport transfer tier pricing with passenger manifest', function () {
    $activity = ActivityModel::create([
        'destination_id' => $this->room->hotel->destination_id,
        'activity_name' => 'Clear Kayak Rental',
        'rate' => '₱300–₱500/person',
        'category' => 'Water Activity',
        'activity_level' => 'Relaxing',
        'description' => 'Test kayak',
        'vibe_tags' => [],
        'is_shown' => true,
    ]);

    $addon = AddOnModel::create([
        'destination_id' => $this->room->hotel->destination_id,
        'name' => 'Airport to Hotel Roundtrip Transfer',
        'type' => 'Transfer',
        'description' => 'Test transfer',
        'pricing_tiers' => [
            ['min_pax' => 1, 'max_pax' => 1, 'rate' => 1850],
            ['min_pax' => 2, 'max_pax' => 2, 'rate' => 1450],
            ['min_pax' => 3, 'max_pax' => 3, 'rate' => 1250],
        ],
        'is_shown' => true,
    ]);

    $actCart = CartItem::create([
        'user_id' => $this->user->id,
        'item_type' => 'activity',
        'item_id' => $activity->id,
        'quantity' => 1,
        'selected_pax' => 2,
        'is_selected' => true,
    ]);

    $addonCart = CartItem::create([
        'user_id' => $this->user->id,
        'item_type' => 'addon',
        'item_id' => $addon->id,
        'quantity' => 1,
        'selected_pax' => 2,
        'is_selected' => true,
    ]);

    // Clear Kayak for 2 pax @ 500 = 1000 subtotal
    expect($actCart->unit_rate)->toBe(500.0)
        ->and($actCart->subtotal)->toBe(1000.0);

    // Airport Transfer for 2 pax @ 1450 = 2900 subtotal
    expect($addonCart->unit_rate)->toBe(1450.0)
        ->and($addonCart->subtotal)->toBe(2900.0);

    $response = $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => json_encode([
            ['full_name' => 'Juan Dela Cruz', 'category' => 'Adult', 'special_notes' => 'Lead'],
            ['full_name' => 'Maria Dela Cruz', 'category' => 'Adult', 'special_notes' => 'Guest 2'],
        ]),
    ]);

    $response->assertOk()->assertJson(['success' => true]);

    $booking = Booking::first();
    expect($booking)->not->toBeNull()
        ->and($booking->total_amount)->toBe('3900.00')
        ->and($booking->guest_manifest)->toHaveCount(2);
});

test('transfer add-on pax count update dynamically calculates tier rates in cart endpoint', function () {
    $dest = DestinationModel::first();
    $addon = AddOnModel::create([
        'destination_id' => $dest->id,
        'name' => 'Airport to Hotel Roundtrip Transfer',
        'type' => 'Transfer',
        'description' => 'Roundtrip transfer',
        'pricing_tiers' => [
            ['min_pax' => 1, 'max_pax' => 1, 'rate' => 1850],
            ['min_pax' => 2, 'max_pax' => 2, 'rate' => 1450],
            ['min_pax' => 3, 'max_pax' => 3, 'rate' => 1250],
            ['min_pax' => 4, 'max_pax' => 4, 'rate' => 1150],
        ],
        'is_shown' => true,
    ]);

    $cartItem = CartItem::create([
        'user_id' => $this->user->id,
        'item_type' => 'addon',
        'item_id' => $addon->id,
        'quantity' => 1,
        'selected_pax' => 1,
        'is_selected' => true,
    ]);

    expect($cartItem->unit_rate)->toBe(1850.0)
        ->and($cartItem->subtotal)->toBe(1850.0);

    // Update to 2 pax via PATCH request
    $res2 = $this->actingAs($this->user)->patchJson(route('cart.update', $cartItem->id), [
        'selected_pax' => 2,
    ]);

    $res2->assertOk()->assertJson(['success' => true]);
    $cartItem->refresh();
    expect($cartItem->selected_pax)->toBe(2)
        ->and($cartItem->unit_rate)->toBe(1450.0)
        ->and($cartItem->subtotal)->toBe(2900.0);

    // Update to 3 pax
    $res3 = $this->actingAs($this->user)->patchJson(route('cart.update', $cartItem->id), [
        'selected_pax' => 3,
    ]);

    $res3->assertOk()->assertJson(['success' => true]);
    $cartItem->refresh();
    expect($cartItem->selected_pax)->toBe(3)
        ->and($cartItem->unit_rate)->toBe(1250.0)
        ->and($cartItem->subtotal)->toBe(3750.0);
});

test('activity item quantity update syncs pax count and displays matching participant count on checkout page', function () {
    $dest = DestinationModel::first();
    $activity = ActivityModel::create([
        'destination_id' => $dest->id,
        'activity_name' => 'Crystal Kayak',
        'category' => 'Water Sports',
        'activity_level' => 'Easy',
        'rate' => '₱300 per person',
        'is_shown' => true,
    ]);

    $cartItem = CartItem::create([
        'user_id' => $this->user->id,
        'item_type' => 'activity',
        'item_id' => $activity->id,
        'quantity' => 1,
        'selected_pax' => 1,
        'is_selected' => true,
    ]);

    // Update quantity to 3 in cart
    $res = $this->actingAs($this->user)->patchJson(route('cart.update', $cartItem->id), [
        'quantity' => 3,
    ]);

    $res->assertOk()->assertJson(['success' => true]);
    $cartItem->refresh();

    expect($cartItem->selected_pax)->toBe(3)
        ->and($cartItem->subtotal)->toBe(900.0);

    // Render Checkout Page
    $checkoutRes = $this->actingAs($this->user)->get(route('checkout.index'));
    $checkoutRes->assertOk()
        ->assertSee('Booked for 3 Pax')
        ->assertSee('Participants: 3');
});

test('package item keeps requested pax while min_pax only gates checkout eligibility', function () {
    $dest = DestinationModel::first();
    $package = Package::create([
        'destination_id' => $dest->id,
        'name' => 'Boracay Sulit Deal 3D2N',
        'type' => 'Vacation Deal',
        'price' => 3000.00,
        'days' => 3,
        'nights' => 2,
        'min_pax' => 2,
        'is_active' => true,
    ]);

    // Store package in cart with 1 pax requested -> pax stays 1, min_pax does not inflate it
    $storeRes = $this->actingAs($this->user)->postJson(route('cart.add'), [
        'item_type' => 'package',
        'item_id' => $package->id,
        'quantity' => 1,
        'selected_pax' => 1,
    ]);

    $storeRes->assertOk()->assertJson(['success' => true]);

    $cartItem = CartItem::where('user_id', $this->user->id)->where('item_type', 'package')->first();
    expect($cartItem)->not->toBeNull()
        ->and($cartItem->selected_pax)->toBe(1)
        ->and($cartItem->subtotal)->toBe(3000.0);

    // Booking below min_pax is rejected at checkout (eligibility gate only)
    $processRes = $this->actingAs($this->user)->postJson(route('checkout.process'), [
        'contact_name' => 'Test User',
        'contact_email' => 'test@example.com',
        'contact_phone' => '09171234567',
    ]);
    $processRes->assertStatus(422)
        ->assertJson(['success' => false]);

    // Updating pax to 2 is allowed
    $updateRes = $this->actingAs($this->user)->patchJson(route('cart.update', $cartItem->id), [
        'selected_pax' => 2,
    ]);
    $updateRes->assertOk();
    $cartItem->refresh();
    expect($cartItem->selected_pax)->toBe(2);

    // Render Checkout Page -> one manifest container per pax
    $checkoutRes = $this->actingAs($this->user)->get(route('checkout.index'));
    $checkoutRes->assertOk()
        ->assertSee('Package 1')
        ->assertSee('Package 2')
        ->assertSee('Boracay Sulit Deal 3D2N');
});

test('cart data payload exposes min_pax for package items so checkout can be pre-validated', function () {
    $dest = DestinationModel::first();
    $package = Package::create([
        'destination_id' => $dest->id,
        'name' => 'Palawan Explorer',
        'type' => 'Tour Package',
        'price' => 4500.00,
        'days' => 4,
        'nights' => 3,
        'min_pax' => 3,
        'is_active' => true,
    ]);

    $this->actingAs($this->user)->postJson(route('cart.add'), [
        'item_type' => 'package',
        'item_id' => $package->id,
        'quantity' => 1,
        'selected_pax' => 1,
    ])->assertOk();

    $dataRes = $this->actingAs($this->user)->getJson(route('cart.data'));
    $dataRes->assertOk()->assertJson(['success' => true]);

    $packageItem = collect($dataRes->json('items'))->firstWhere('item_type', 'package');
    expect($packageItem)->not->toBeNull()
        ->and($packageItem['min_pax'])->toBe(3)
        ->and($packageItem['selected_pax'])->toBe(1);
});

it('rejects checkout when the phone number is not exactly 11 digits', function () {
    addRoomToCart($this->user, $this->room);

    foreach (['0917123456', '091712345678', '0917-123-456', 'abcdefghijk'] as $badPhone) {
        $this->actingAs($this->user)->post(route('checkout.process'), [
            'contact_name' => 'Juan Dela Cruz',
            'contact_email' => $this->user->email,
            'contact_phone' => $badPhone,
            'guest_manifest' => null,
        ])->assertSessionHasErrors('contact_phone');
    }

    expect(Booking::count())->toBe(0);

    $this->actingAs($this->user)->post(route('checkout.process'), [
        'contact_name' => 'Juan Dela Cruz',
        'contact_email' => $this->user->email,
        'contact_phone' => '09171234567',
        'guest_manifest' => null,
    ])->assertOk()->assertJson(['success' => true]);

    expect(Booking::count())->toBe(1);
});
