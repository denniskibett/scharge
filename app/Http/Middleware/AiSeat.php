<?php

namespace App\Http\Middleware;

use App\Support\MonthlyExtras;
use Closure;
use Illuminate\Http\Request;

/** The AI assistant is for users with an AI seat (KES 2,000 per user per month, chosen on Billing). */
class AiSeat
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user() && ! MonthlyExtras::hasSeat($request->user())) {
            return redirect()->route('billing.index')->with('error', 'The AI assistant needs an AI seat (KES '.number_format(MonthlyExtras::seatPrice()).' per user per month). Your company admin or accountant can add you on Billing.');
        }

        return $next($request);
    }
}
