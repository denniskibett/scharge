<?php

/*
 * How collected rent reaches the landlord (App\Services\Settlement, App\Services\Sharet\SharetPayouts).
 *
 * Every client except white label collects through scharge's payment rails (Sharet Pay). scharge settles the money to
 * the landlord's own Paybill, Till, bank or M-Pesa number every few hours (or at once when they press Settle now),
 * after taking, from the landlord's collections:
 *   1. the scharge subscription (from the month's first collections until the bill is covered), and
 *   2. a transaction charge per payment: Sharet Pay's network cost for that amount plus our markup.
 * Tenants pay exactly their rent; the landlord handles all charges. White-label clients collect on their own Paybill
 * and are billed for the subscription instead.
 */
return [
    // Settlement hours, Nairobi (routes/console.php sweeps every 2 hours inside them; Settle now works only inside them):
    // Monday to Friday 08:00-16:00, Saturday 08:00-12:00, no Sunday (it goes out on Monday 08:00). ISO day => [from, to].
    'sweep_every_hours' => (int) env('SETTLEMENT_SWEEP_HOURS', 2),
    'hours' => [1 => [8, 16], 2 => [8, 16], 3 => [8, 16], 4 => [8, 16], 5 => [8, 16], 6 => [8, 12]],

    // Move clients who collect on their own Paybill (not white label) onto scharge's rails. Off until they have been told.
    'rails_for_all' => (bool) env('SETTLEMENT_RAILS_FOR_ALL', false),

    'charges' => [
        // A transaction charge on each settlement payout: Sharet's real cost to send it (live from Sharet's quote API,
        // POST /v1/quotes: fee + excise + rounding) plus our markup. Settling to the client's own Sharet business account
        // (Sharet to Sharet, free to move) is charged half, priced off the M-Pesa equivalent. Off = the old flat fee %.
        'enabled' => (bool) env('SETTLEMENT_TRANSACTION_CHARGES', true),
        'markup_percent' => (float) env('SETTLEMENT_MARKUP_PERCENT', 50),
        'sharet_business_share' => 0.5,
    ],

    // Collection pricing: a client whose rent scharge collects and settles (on our rails, not on cash, not their own
    // Paybill, with a payout destination) pays no per-unit subscription. Instead each settlement takes a processing fee
    // of this % of the rent collected, plus the transaction charge above. Expense management and payroll are included.
    // Staff change these on System › Money.
    // Subscription clients on our rails instead pay the per-unit monthly fee, taken from collections once per unit per
    // month and only for units that paid that month (unit_fee_charges), plus the transaction charge.
    // default_pricing: what a client on our rails gets unless staff choose otherwise for them (collection | subscription).
    'processing' => [
        'enabled' => (bool) env('SETTLEMENT_PROCESSING', true),
        'default_pricing' => env('SETTLEMENT_DEFAULT_PRICING', 'collection'),
        'percent' => (float) env('SETTLEMENT_PROCESSING_PERCENT', 0.75),
        'included_modules' => ['expenses'],
        // Rent collection: the processing fee covers everything collected (rent, water, service charge and other bills),
        // and each settlement also carries the transaction charge (owner, 30 Nov 2026). False = processing fee only.
        'add_transaction_charge' => (bool) env('SETTLEMENT_PROCESSING_ADD_CHARGE', true),
    ],

    // Take unpaid scharge bills from collections at each sweep (oldest first, part payments allowed).
    'deduct_subscription' => (bool) env('SETTLEMENT_DEDUCT_SUBSCRIPTION', true),

    // Email the company's admins after each settlement is paid out.
    'notify' => (bool) env('SETTLEMENT_NOTIFY', true),
];
