<?php

// Public business details shown on the customer site. Not policy values (those live in Business rules).
return [
    'name' => 'Coastal Ride Rentals',
    'phone' => env('SITE_PHONE', '(850) 428-4206'),
    'phone_e164' => env('SITE_PHONE_E164', '+18504284206'),
    // Where contact-form messages are sent (through our own SMTP server).
    'contact_email' => env('SITE_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'hello@example.com')),
    'address_line1' => '43 Beal Pkwy SE',
    'address_city' => 'Fort Walton Beach',
    'address_region' => 'FL',
    'address_zip' => '32548',
    'service_area' => ['Fort Walton Beach', 'Destin', 'Okaloosa Island'],

    // Only link social accounts the client has confirmed (Figma footer note).
    'social' => array_filter([
        'facebook' => env('SITE_FACEBOOK_URL'),
        'instagram' => env('SITE_INSTAGRAM_URL'),
    ]),

    // Sample content (testimonials, FAQ answers, stock photos) shows a "Sample" badge until the client replaces it.
    'show_sample_badges' => (bool) env('SITE_SHOW_SAMPLE_BADGES', true),
];
