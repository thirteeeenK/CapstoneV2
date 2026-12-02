<?php

use App\Models\Booking;
use App\Models\BookingPayment;
use App\Services\SystemSettingsService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::fake();
});

it('offers GoTyme QR transfer as the only payment method', function () {
    $user = onboardedUser();
    $booking = Booking::factory()->approved()->for($user)->create();

    $this->actingAs($user)->get(route('booking.show', $booking->booking_code))->assertOk()
        ->assertSee(route('booking.pay.gotyme', $booking->booking_code), false)
        ->assertSee('Pay with GoTyme QR')
        ->assertDontSee('name="gateway" value="card"', false)
        ->assertDontSee('PayMongo')->assertDontSee('QR Ph Sandbox')->assertDontSee('Stripe');

    $this->get(route('booking.pay', $booking->booking_code))->assertOk()
        ->assertSee('Pay to GoTyme QR')
        ->assertDontSee('PayMongo')->assertDontSee('Pay with Card');
});

it('creates and submits a manual GoTyme transfer without contacting any provider', function () {
    $user = onboardedUser();
    $booking = Booking::factory()->approved()->for($user)->create();

    $this->actingAs($user)->post(route('booking.pay.process', $booking->booking_code), ['gateway' => 'gotyme'])
        ->assertRedirect(route('booking.pay.gotyme.show', $booking->booking_code));
    $this->post(route('booking.pay.gotyme.submit', $booking->booking_code), ['sender_ref' => 'GOTYME-TEST-ISOLATION', 'claimed_amount' => '6000.00'])
        ->assertRedirect(route('booking.pay.gotyme.show', $booking->booking_code));

    expect($booking->fresh())->gateway->toBe('gotyme')->payment_status->toBe('unpaid');
    expect(BookingPayment::where('booking_id', $booking->id)->firstOrFail()->status)->toBe('submitted');
    Http::assertNothingSent();
});

it('rejects retired payment methods', function (string $gateway) {
    $user = onboardedUser();
    $booking = Booking::factory()->approved()->for($user)->create();

    $this->actingAs($user)->post(route('booking.pay.process', $booking->booking_code), ['gateway' => $gateway])
        ->assertRedirect(route('booking.show', $booking->booking_code))
        ->assertSessionHas('error');
    expect($booking->fresh()->gateway)->toBeNull();
    Http::assertNothingSent();
})->with(['card', 'paymongo', 'qrph', 'simulator']);

it('no longer exposes retired gateway endpoints', function (string $method, string $path) {
    $user = onboardedUser();
    $booking = Booking::factory()->approved()->for($user)->create();

    $this->actingAs($user)->call($method, str_replace('{code}', $booking->booking_code, $path))->assertNotFound();
})->with([
    ['POST', '/bookings/{code}/pay/paymongo'],
    ['GET', '/bookings/{code}/pay/qrph'],
    ['GET', '/bookings/{code}/pay/simulator'],
    ['GET', '/bookings/{code}/pay/return'],
    ['POST', '/webhook/payment/paymongo'],
    ['POST', '/webhook/payment/stripe'],
]);

it('hides GoTyme payment creation from another customer', function (string $route) {
    $booking = Booking::factory()->approved()->create();

    $this->actingAs(onboardedUser())->post(route($route, $booking->booking_code))->assertNotFound();
    expect($booking->fresh()->gateway)->toBeNull();
})->with(['booking.pay.gotyme', 'booking.pay.process']);

it('reports missing GoTyme details without displaying payment data', function () {
    config()->set('cache.default', 'database');
    app(SystemSettingsService::class)->save('gotyme', ['account_name' => 'SunnyTrips', 'account_number' => ''], 0, settingsAdmin());

    $this->artisan('payments:check-configuration')
        ->expectsOutput('PASS: GoTyme account name is set')
        ->expectsOutput('MISSING: GoTyme account number is set')
        ->assertFailed();
});
