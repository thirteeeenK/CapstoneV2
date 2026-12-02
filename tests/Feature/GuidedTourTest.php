<?php

use App\Models\Booking;
use App\Models\DestinationModel;
use Illuminate\Testing\TestResponse;

/** The tour marker the JS runner reads, plus the replay button. */
function assertTourPage(TestResponse $response, string $tour): void
{
    $response->assertOk()
        ->assertSee('data-tour-page="'.$tour.'"', false)
        ->assertSee('data-tour-trigger', false)
        ->assertSee('Take a tour');
}

test('traveler pages render their guided tour and its anchors', function () {
    $user = onboardedUser();
    DestinationModel::factory()->create(['latitude' => '12', 'longitude' => '122']);
    $booking = Booking::factory()->approved()->for($user)->create();

    $dashboard = $this->actingAs($user)->get(route('dashboard'));
    assertTourPage($dashboard, 'traveler.dashboard');
    $dashboard->assertSee('data-tour="nav-planner"', false)
        ->assertSee('data-tour="nav-basket"', false)
        ->assertSee('data-tour="chat-bubble"', false)
        ->assertSee('Take a tour of this page');

    assertTourPage($this->get(route('booking.show', $booking->booking_code)), 'traveler.booking');
    $this->post(route('booking.pay.gotyme', $booking->booking_code));
    assertTourPage($this->get(route('booking.pay.gotyme.show', $booking->booking_code)), 'traveler.gotyme');
    assertTourPage($this->get(route('trip-planner.index')), 'traveler.planner');
});

test('admin pages render their guided tour', function (string $route, string $tour) {
    $response = $this->actingAs(settingsAdmin(), 'admin')->get(route($route));

    assertTourPage($response, $tour);
    $response->assertSee('data-tour="admin-sidebar"', false);
})->with([
    ['admin.dashboard', 'admin.dashboard'],
    ['admin.bookings.index', 'admin.bookings'],
    ['admin.reviews.index', 'admin.reviews'],
    ['admin.settings.index', 'admin.settings'],
]);

test('pages without a tour do not show the tour button', function () {
    $this->actingAs(onboardedUser())->get(route('profile.edit'))
        ->assertOk()
        ->assertDontSee('data-tour-page=', false)
        ->assertDontSee('data-tour-trigger', false);
});
