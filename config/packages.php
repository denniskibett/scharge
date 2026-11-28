<?php

/*
 * scharge packages (App\Support\Packages). A client's monthly fee is:
 *   their per-unit price (property type and area band, or the price their account manager set)
 *   x units (vacant units at the vacant rate)
 *   + the package uplift, a % of that, plus a % for each extra module they add on top of their package.
 * Core (properties, tenants, invoices and payments, team) is always included. Changes apply from the next bill.
 * Each package is cheaper than picking its modules one by one, so the builder can say "Growth would be cheaper".
 */
return [
    'packages' => [
        'essentials' => [
            'label' => 'Essentials',
            'uplift' => 0,
            'blurb' => 'Collect rent on autopilot: bills, M-Pesa matching, reminders, water bills, SMS, the app and listings.',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings'],
            'for' => ['landlord'],
        ],
        'growth' => [
            'label' => 'Growth',
            'uplift' => 25,
            'blurb' => 'Run the buildings too: repairs and work orders, expenses and payees, letting agents and short stays.',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings', 'maintenance', 'expenses', 'agents', 'bookings'],
            'for' => ['manager', 'agency', 'bnb_host'],
        ],
        'complete' => [
            'label' => 'Complete',
            'uplift' => 50,
            'blurb' => 'Everything for a managed estate: gate and visitors, accounting and bank integrations on top of Growth.',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings', 'maintenance', 'expenses', 'agents', 'bookings', 'gate', 'integrations'],
            'for' => ['developer', 'hotel', 'commercial'],
        ],
        'white_label' => [
            'label' => 'White label',
            'uplift' => 100,
            'blurb' => 'scharge under your own name: your website, brand, SMS name and payments, plus the API for your own systems.',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings', 'maintenance', 'expenses', 'agents', 'bookings', 'gate', 'integrations', 'website', 'api_keys'],
            'for' => [],
        ],
    ],

    // Add-ons: % of the base fee for a module that is not in the chosen package.
    'addons' => [
        'maintenance' => 8,
        'expenses' => 5,
        'agents' => 5,
        'bookings' => 10,
        'gate' => 15,
        'integrations' => 12,
        'website' => 30,
        'api_keys' => 30,
    ],

    // What each kind of client is offered first (companies.kind; hotels and commercial come from their CRM class).
    'recommended' => [
        'landlord' => 'essentials', 'manager' => 'growth', 'agency' => 'growth', 'bnb_host' => 'growth',
        'developer' => 'complete', 'hotel' => 'complete', 'commercial' => 'complete', 'company' => 'growth',
    ],

    // The public price list (KES per unit per month by property type and area band); the homepage calculator and the
    // package builder both read it, so there is one list. Vacant or unlisted units are half price; minimum per property.
    'price_list' => [
        'types' => [
            ['name' => 'Apartments', 'unit' => 'unit', 'rates' => [500, 300, 150, 40]],
            ['name' => 'Airbnb & serviced', 'unit' => 'listing', 'rates' => [1500, 1000, 700, 400]],
            ['name' => 'Hotels', 'unit' => 'room', 'rates' => [800, 600, 400, 250]],
            ['name' => 'Offices', 'unit' => 'suite', 'rates' => [2000, 1500, 1000, 600]],
            ['name' => 'Warehouses', 'unit' => 'bay', 'rates' => [2000, 1600, 1200, 800]],
        ],
        'bands' => [
            ['name' => 'Prime', 'eg' => 'e.g. Westlands, Kilimani, Karen, Upper Hill'],
            ['name' => 'Upmarket', 'eg' => 'e.g. Kileleshwa, Lang’ata, Syokimau, Nyali'],
            ['name' => 'Mid-market', 'eg' => 'e.g. Ruaka, Kasarani, South B, Thindigua'],
            ['name' => 'Affordable', 'eg' => 'e.g. Kitengela, Ruiru, Rongai, Umoja'],
        ],
        'minimum' => 1500,
    ],

    'default' => 'essentials',
];
