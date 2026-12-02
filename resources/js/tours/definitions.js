/**
 * Guided tour content. Each step targets a [data-tour] anchor or an existing id;
 * steps whose target is missing or hidden are skipped at runtime (see core.js).
 * Bump a tour's version after changing its steps so returning users see it again.
 */

const step = (element, title, description, side) => ({
    ...(element ? { element } : {}),
    popover: { title, description, ...(side ? { side } : {}) },
});

const replay = step('[data-tour-trigger]', 'Need this again?', 'Tap “Take a tour” any time to replay these tips on this page.', 'top');

export const tours = [
    {
        id: 'traveler.dashboard',
        version: 1,
        steps: [
            step(null, 'Welcome to SunnyTrips 🌴', 'Here is a quick look at how to plan and book your island trip. It takes less than a minute.'),
            step('#recommendations', 'Picks made for you', 'Stays and experiences ranked from your travel quiz. Each section explains why these were picked. Open any card to see details or add it to your trip.'),
            step('#suggested-itinerary', 'A ready-made itinerary', 'A suggested day-by-day plan based on your preferences. Use it as a starting point or open it in the Trip Planner.'),
            step('#dashboard-map', 'See it on the map', 'Every recommended place is pinned here so you can compare locations at a glance.'),
            step('[data-tour="nav-planner"]', 'Trip Planner', 'Build your own day-by-day schedule, check travel times, and save several plans.', 'right'),
            step('[data-tour="nav-basket"]', 'Your Trip Basket', 'Rooms, activities, and packages you add are collected here until you send a booking request.', 'right'),
            step('[data-tour="nav-bookings"]', 'My Bookings', 'Track each request: pending review, approved for payment, confirmed, and completed.', 'right'),
            step('[data-tour="chat-bubble"]', 'Ask SunnyBot', 'Questions about rooms, availability, weather, or your booking? Chat with SunnyBot, or ask for a human agent.', 'left'),
            replay,
        ],
    },
    {
        id: 'traveler.hotel',
        version: 1,
        steps: [
            step(null, 'Choosing a room', 'Browse the rooms below, pick your dates, then add the stay to your Trip Basket.'),
            step('#room-gallery', 'Available rooms', 'Compare room types, prices, capacity, and amenities.'),
            step('[id^="preview-btn-"]', 'Preview a room', 'Open photos and full details before you decide.'),
            step('[data-tour="hotel-dates"]', 'Pick your dates', 'Choose check-in and check-out. Availability and the total price update right away.', 'left'),
            step('[data-tour="hotel-add-to-trip"]', 'Add to your trip', 'Saves this stay to your Trip Basket. You can add activities and packages too, then book everything together.', 'left'),
            step('#hotel-location-map', 'Where it is', 'See the hotel location and what is nearby.'),
            replay,
        ],
    },
    {
        id: 'traveler.basket',
        version: 1,
        steps: [
            step(null, 'Your Trip Basket', 'Everything you plan to book is here. Nothing is charged yet.'),
            step('[data-tour="basket-select"]', 'Choose what to book', 'Tick the items to include in this booking request. Unticked items stay saved for later.'),
            step('[data-tour="basket-summary"]', 'Estimated total', 'See the running total for the items you selected, including any Lucky discount.', 'left'),
            step('[data-tour="basket-checkout"]', 'Continue to checkout', 'Next you will add guest details and send your booking request for review.', 'left'),
            replay,
        ],
    },
    {
        id: 'traveler.checkout',
        version: 1,
        steps: [
            step(null, 'Almost there', 'Fill in your guest details and send your request. Our team reviews it before you pay.'),
            step('[data-tour="checkout-guests"]', 'Guest details', 'Enter the lead traveler and everyone joining. Names should match valid IDs.'),
            step('[data-tour="checkout-how-it-works"]', 'How booking works', 'Step 1: we confirm availability. Step 2: once approved, you pay through GoTyme QR. Step 3: staff verify your transfer and confirm the booking.'),
            step('[data-tour="checkout-promo"]', 'Promo code', 'Have a code? Apply it here. One discount applies per booking.', 'left'),
            step('[data-tour="checkout-submit"]', 'Send your request', 'Submit when everything looks right. You will get an email when it is reviewed.', 'left'),
            replay,
        ],
    },
    {
        id: 'traveler.booking',
        version: 1,
        steps: [
            step('[data-tour="booking-status"]', 'Booking status', 'This banner always shows where your booking stands and what to do next.'),
            step('[data-tour="booking-payment"]', 'Pay with GoTyme QR', 'After approval, pay the full amount or a 50% deposit (when available) before the deadline shown here.'),
            step('[data-tour="booking-voucher"]', 'Your confirmation', 'Download or print your booking summary or confirmation for check-in.'),
            step('#booking-reviews', 'Share your experience', 'After your trip, rate the places you stayed and visited. Reviews help other travelers.'),
            step('[data-tour="booking-cancel"]', 'Need to cancel?', 'Request a cancellation here with a reason. Staff review it and let you know the outcome.'),
            replay,
        ],
    },
    {
        id: 'traveler.gotyme',
        version: 1,
        steps: [
            step('[data-tour="gotyme-qr"]', '1. Scan the QR', 'Open your banking or GoTyme app and scan this QR. Check that the account name matches.'),
            step('[data-tour="gotyme-amount"]', '2. Send the exact amount', 'Type this amount yourself in your app. Keep your booking reference handy.'),
            step('section[aria-labelledby="submit-heading"]', '3. Submit your reference', 'Enter the transaction reference from your receipt and the amount you sent.', 'left'),
            step('section[aria-labelledby="balance-heading"]', '4. Wait for verification', 'Staff verify your transfer. Your balance updates only after it is verified.', 'left'),
            step('section[aria-labelledby="transfers-heading"]', 'Your transfers', 'Every reference you submitted appears here with its status.', 'left'),
            replay,
        ],
    },
    {
        id: 'traveler.planner',
        version: 1,
        steps: [
            step(null, 'Trip Planner', 'Build a day-by-day itinerary and save it. Planning is free; you book from your basket later.'),
            step('#planner-destination', 'Pick a destination', 'Start with the island or city you are visiting.'),
            step('#trip-start', 'Set your dates', 'Choose your arrival date and how many days you will stay.'),
            step('#trip-mode', 'Travel style', 'Pick how you will get around so travel times are estimated correctly.'),
            step('#listing-search', 'Add places', 'Search hotels and activities and add them to each day of your trip.'),
            step('#planner-map', 'Map and routes', 'See your stops and the route between them for each day.', 'left'),
            step('#saved-plan', 'Saved plans', 'Reopen any plan you saved earlier.'),
            replay,
        ],
    },
    {
        id: 'admin.dashboard',
        version: 1,
        steps: [
            step(null, 'Admin dashboard', 'A quick tour of where to find what needs your attention.'),
            step('[data-tour="admin-attention"]', 'Needs attention', 'Pending requests, payments to verify, and cancellations waiting on you. Click a card to open the filtered list.'),
            step('[data-tour="admin-kpis"]', 'Business performance', 'Revenue, bookings, and conversion at a glance.'),
            step('#chart-trend', 'Trends', 'Booking and revenue trends over time.'),
            step('[data-tour="admin-activity"]', 'Recent activity', 'The latest bookings and actions across the system.'),
            step('[data-tour="admin-sidebar"]', 'All admin tools', 'Bookings, catalog, reviews, reports, support inbox, and Settings are grouped here.', 'right'),
            replay,
        ],
    },
    {
        id: 'admin.bookings',
        version: 1,
        steps: [
            step('[data-tour="admin-bookings-filters"]', 'Find a booking', 'Search by booking code, guest name, or email, and filter by status. Results update as you type.'),
            step('[data-tour="admin-bookings-create"]', 'Walk-in bookings', 'Create a booking for a customer who called or visited in person.', 'left'),
            step('[data-tour="admin-bookings-results"]', 'Open a booking', 'Click a booking to review it, approve or reject it, and verify payments.'),
            replay,
        ],
    },
    {
        id: 'admin.booking',
        version: 1,
        steps: [
            step('[data-tour="admin-booking-approve"]', 'Approve with payment terms', 'Choose the items to confirm, add a discount or adjustment if needed, then approve. The customer is emailed to pay.'),
            step('#admin-discount', 'Discounts and adjustments', 'Add a discount or extra charge with a reason. The customer sees the reason on their booking.'),
            step('[data-tour="admin-booking-reject"]', 'Reject a request', 'Reject with a clear reason when items are unavailable.'),
            step('#gotyme-transfers', 'Verify GoTyme payments', 'Check each submitted reference against the GoTyme account, then enter the amount actually received.'),
            step('[data-tour="admin-booking-payment-admin"]', 'Deadlines and offline payments', 'Extend a payment deadline or record money received outside the system.'),
            replay,
        ],
    },
    {
        id: 'admin.reviews',
        version: 1,
        steps: [
            step('#reviews-charts', 'Sentiment analytics', 'AI sentiment and rating trends across all guest reviews.'),
            step('[data-tour="admin-reviews-filters"]', 'Filter reviews', 'Narrow by stars, sentiment, featured status, or a specific hotel, room, or activity.'),
            step('[data-tour="admin-reviews-select"]', 'Select several reviews', 'Tick reviews (or select all on this page) to publish, hide, feature, or delete them together.'),
            step('[data-tour="admin-reviews-bulk"]', 'Bulk actions', 'Apply one action to every selected review.'),
            step('[data-tour="admin-reviews-row-actions"]', 'One review at a time', 'Publish or hide, feature on the landing page, or delete a single review.', 'left'),
            replay,
        ],
    },
    {
        id: 'admin.settings',
        version: 1,
        steps: [
            step(null, 'Settings', 'Each section saves separately. Here are the ones you will use most.'),
            step('#gotyme', 'GoTyme payment details', 'Upload the QR code and set the account name and number customers pay to.'),
            step('#payments', 'Payment windows', 'How long customers have to pay, and when deposits are allowed.'),
            step('#account', 'My account', 'Change your name, sign-in email, or password. Confirm with your current password.'),
            step('#security', 'Security & 2FA', 'Turn on two-factor authentication and manage recovery codes.'),
            replay,
        ],
    },
];

export function findTour(id) {
    return tours.find((tour) => tour.id === id) ?? null;
}
