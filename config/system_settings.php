<?php

return [
    'payments' => [
        'installments_enabled' => false,
        'initial_window_hours' => 48,
        'deposit_min_advance_days' => 7,
        'balance_lead_days' => 2,
        'undated_balance_days' => 7,
        'service_cutoff_hours' => 24,
    ],
    // Manual GoTyme transfer details shown to travelers. An empty qr_image_path
    // falls back to the bundled public/images/qr_gotyme.jpg.
    'gotyme' => [
        'account_name' => env('GOTYME_ACCOUNT_NAME', 'SunnyTrips Travel Services'),
        'account_number' => env('GOTYME_ACCOUNT_NUMBER', ''),
        'qr_image_path' => '',
    ],
    'business' => [
        'display_name' => env('APP_NAME', 'SunnyTrips'),
        'support_email' => 'sunnytrips01@gmail.com',
        'phone' => '09682447153',
        'address' => "Brgy. San Agustin,\nPili, Camarines Sur,\nPhilippines, 4418",
        'facebook_url' => '',
        'instagram_url' => '',
        'website_url' => '',
    ],
    'support' => [
        'accept_requests' => true,
        'enforce_hours' => false,
        'unavailable_message' => 'Our support team is unavailable right now. Please try during our office hours. SunnyBot can still help you.',
        'schedule' => array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'], [
            'enabled' => true, 'all_day' => false, 'opens' => '08:00', 'closes' => '20:00',
        ]),
    ],
    'chatbot' => ['daily_limit' => 15, 'minute_limit' => 5],
    'lucky' => ['daily_attempts' => 5],
    // Promotional email limits. 100 a day matches Resend's free plan.
    'marketing' => ['daily_cap' => 100, 'frequency_days' => 3],
    'notifications' => [
        'recipient_mode' => 'all',
        'admin_ids' => [],
        'booking_requested' => false,
        'payment_submitted' => false,
        'cancellation_requested' => true,
        'support_requested' => false,
    ],
];
