<?php

namespace App\Http\Controllers;

use App\Modules\Users\Models\User;
use App\Support\Greeting;
use Illuminate\Http\Request;

/**
 * Signed /unsubscribe/user/{user} from a greeting email. GET only asks, so mail scanners that open links never
 * unsubscribe anyone; the button POSTs, and so do mail apps' own Unsubscribe buttons (RFC 8058, no session).
 */
class EmailUnsubscribeController extends Controller
{
    public function show(int $user)
    {
        $person = $this->person($user);

        return $this->page($person !== null && Greeting::optedOut((string) $person->email));
    }

    public function store(Request $request, int $user)
    {
        $oneClick = $request->input('List-Unsubscribe') === 'One-Click';
        if ($person = $this->person($user)) {
            Greeting::optOut($person, $oneClick ? 'one-click' : 'link');
        }

        return $oneClick ? response('Unsubscribed.')->header('Content-Type', 'text/plain') : $this->page(true);
    }

    /** Null for the sample link in a test email (user 0). */
    private function person(int $user): ?User
    {
        return $user === 0 ? null : User::findOrFail($user);
    }

    private function page(bool $done)
    {
        return response()->view('home.unsubscribe-user', ['done' => $done, 'action' => request()->fullUrl()])->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
