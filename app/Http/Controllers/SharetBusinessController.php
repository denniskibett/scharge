<?php

namespace App\Http\Controllers;

use App\Services\Sharet\SharetBusiness;
use App\Support\Modules;

/** Dashboard: set up the client's Sharet Pay business account (for sending money abroad). */
class SharetBusinessController extends Controller
{
    public function start()
    {
        $user = auth()->user();
        abort_unless($user->hasAnyRole(['admin', 'accountant', 'bnb_host']), 403, 'Ask your company admin to set up the Sharet Pay business account.');
        $companyId = Modules::companyOf($user);
        abort_unless($companyId, 403);
        $url = SharetBusiness::link((int) $companyId, $user->id);

        return $url ? redirect()->away($url) : back()->with('error', 'Sharet Pay is not available right now. Try again in a few minutes or ask your account manager.');
    }
}
