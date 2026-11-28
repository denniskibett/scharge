<?php

/*
 * Rent advances (App\Services\RentAdvance). Offered to landlords who collect through scharge's rails, from our licensed
 * lending partner through Sharet Pay (clients never see the lender's or funder's name). Instalments come off settlements.
 */
return [
    'enabled' => (bool) env('RENT_ADVANCE_ENABLED', true),
    // 9% a month, simple, on the principal: KES 100,000 over 3 months = 127,000, a third each month.
    'rate_monthly' => (float) env('RENT_ADVANCE_RATE', 9),
    'term_months' => (int) env('RENT_ADVANCE_TERM', 3),
    // Terms the landlord can pick from (months). Staff change these on System › Money.
    'terms' => [3, 4, 5],
    // Months of collections through scharge => share of average monthly collections that can be advanced.
    'limits' => [3 => 30, 4 => 45, 5 => 60],
    'minimum' => 5000,
    'partner_label' => 'our licensed lending partner, through Sharet Pay',
];
