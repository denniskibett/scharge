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
    /*
     * Two ways to pay, both in KES per unit per month (bills stay in KES; the builder also shows the client's own
     * currency for clients outside Kenya):
     *   Jenga Yako (build your own): the base price for the property type and area (Msingi is included in it), plus a
     *     bundle or single modules, each a fixed KES per unit per month on top.
     *   Kila Kitu (all-in): one of the old plans (subscription_plans), everything in scharge included, at that plan's
     *     price per unit.
     * Each bundle is cheaper than adding its modules one by one, so the builder can say "Kukua would be cheaper".
     */
    'packages' => [
        'essentials' => [
            'label' => 'Msingi', 'en' => 'Essentials', 'per_unit' => 0,
            'blurb' => 'The basics, done right: bills by SMS on rent day, every M-Pesa Paybill or Till payment matched to the right unit, water bills from meter photos, reminders for late payers, listings for vacant units and the scharge app.',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings'],
        ],
        'growth' => [
            'label' => 'Kukua', 'en' => 'Growth', 'per_unit' => 30,
            'blurb' => 'For a growing portfolio: repairs and your fundis, expenses and payees, letting agents, and Airbnb or short-stay units on one calendar.',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings', 'maintenance', 'expenses', 'agents', 'bookings'],
        ],
        'complete' => [
            'label' => 'Kamili', 'en' => 'Complete', 'per_unit' => 50,
            'blurb' => 'The whole estate: gate passes and the guard\'s visitor log, and your accounting and bank statements synced, on top of Kukua. (The AI assistant is per user.)',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings', 'maintenance', 'expenses', 'agents', 'bookings', 'gate', 'integrations', 'assistant'],
        ],
        'white_label' => [
            'label' => 'Jina Lako', 'en' => 'White label', 'per_unit' => 90,
            'blurb' => 'Your name on everything: your own website, SMS sender name, receipts and payments through Sharet Pay, plus the API for your own systems.',
            'modules' => ['rent_automation', 'reports', 'water', 'sms', 'mobile_app', 'listings', 'maintenance', 'expenses', 'agents', 'bookings', 'gate', 'integrations', 'assistant', 'website', 'api_keys'],
        ],
    ],

    // Single modules on top of a bundle: KES per unit per month.
    'addons' => [
        'maintenance' => 10,
        'expenses' => 5,
        'agents' => 5,
        'bookings' => 20,
        'gate' => 15,
        'integrations' => 10,
        'website' => 25,
        'api_keys' => 25,
        'assistant' => 0,   // AI is billed per user now (ai_seat), not per unit
    ],

    // Kila Kitu: everything in scharge, the client's own area price + KES 60 per unit. Cheaper than Jina Lako (+90) or
    // Kamili with add-ons (+100), dearer than Kukua or Kamili, so the bundles look cheap and Kila Kitu is the best deal
    // for everything. The original plan names label the tier that matches the area price.
    'all_in' => [
        'label' => 'Kila Kitu', 'en' => 'All-in', 'per_unit' => 60,
        'blurb' => 'Everything in scharge, AI included, at your area price plus KES 60 a unit. The best deal if you want it all.',
    ],

    // Single modules (add-ons, AI included) cost KES per unit with a minimum per business per month; AI is shown per user.
    'addon_minimum' => 2000,
    // The AI assistant as a single module (on Msingi or Kukua): KES per unit with its own, lower minimum; shown per unit.
    'ai_minimum' => 0,

    // What each kind of client is offered first (companies.kind; hotels and commercial come from their CRM class).
    'recommended' => [
        'landlord' => 'essentials', 'manager' => 'growth', 'agency' => 'growth', 'bnb_host' => 'growth',
        'developer' => 'complete', 'hotel' => 'complete', 'commercial' => 'complete', 'company' => 'growth',
    ],

    // The public price list (KES per unit per month by property type and area band); the homepage calculator and the
    // package builder both read it, so there is one list. Vacant or unlisted units are half price; minimum per property.
    'price_list' => [
        'types' => [
            ['name' => 'Apartments', 'unit' => 'unit', 'rates' => [100, 80, 60, 40]],
            ['name' => 'Airbnb & serviced', 'unit' => 'listing', 'rates' => [1000, 700, 550, 400]],
            ['name' => 'Hotels', 'unit' => 'room', 'rates' => [600, 400, 320, 250]],
            ['name' => 'Offices', 'unit' => 'suite', 'rates' => [100, 80, 60, 40]],
            ['name' => 'Warehouses', 'unit' => 'bay', 'rates' => [100, 80, 60, 40]],
        ],
        'bands' => [
            ['name' => 'Prime', 'eg' => 'e.g. Westlands, Kilimani, Kileleshwa, Lavington, Karen, Nyali'],
            ['name' => 'Mid-market', 'eg' => 'e.g. South B, South C, Lang’ata, Syokimau, Ruaka, Kasarani'],
            ['name' => 'Value', 'eg' => 'e.g. Ruiru, Juja, Thika, Embakasi, Kahawa'],
            ['name' => 'Affordable', 'eg' => 'e.g. Kitengela, Rongai, Umoja, Kayole, Githurai'],
        ],
        'minimum' => 1000,
        'free_units' => 5,
        // Volume rates on the area price: [up to this many units, share of the price]. Last band has no limit.
        'volume' => [[100, 1.0], [500, 0.85], [1000, 0.75], [null, 0.6]],   // owner 7 Dec 2026: 15% off 101-500, 25% off 501-1,000, 40% off 1,001+
    ],

    // Room to negotiate (App\\Modules\\CRM\\Support\\NegotiatedPrice): once a deal is serious, account managers agree a
    // lower price per unit; up to max_discount % below list at once, deeper with a sysadmin's approval. Applied at Won.
    'negotiation' => ['max_discount' => 20, 'stages' => ['demo_booked', 'proposal', 'negotiation', 'won']],

    'default' => 'essentials',

    // Hotels and short stays pay by occupancy (App\Support\HotelPricing, owner 1 Dec 2026): every 2 nights a room is booked
    // = 1 billable day at the room rate ÷ 15, so a full month = the flat room rate and an empty room = nothing. Nights come
    // from bookings in scharge; a business with no bookings in scharge stays on the flat per-room fee.
    'hotel' => [
        'occupancy' => (bool) env('HOTEL_OCCUPANCY_PRICING', true),
        'nights_per_day' => 2,
        'days_per_month' => 15,
    ],

    // Monthly extras (App\Support\MonthlyExtras, owner 7 Dec 2026), billed on the 1st and taken from settlements:
    // SMS above 5 per unit per month at extra_price each; the AI assistant per user with a seat. Set on System › Money.
    'sms' => ['included_per_unit' => 5, 'extra_price' => (float) env('SMS_EXTRA_PRICE', 1)],
    'ai_seat' => ['enabled' => (bool) env('AI_SEAT_BILLING', true), 'price' => (float) env('AI_SEAT_PRICE', 2000)],
];
