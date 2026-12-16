<?php

return [
    // Staff two-step sign-in (App\Support\TwoFactor, App\Http\Middleware\StaffTwoFactor). Staff = anyone with a role
    // other than tenant / guest. Web only: the mobile and meter-reader apps keep password sign-in for now.
    'staff_two_factor' => (bool) env('STAFF_TWO_FACTOR', true),
];
