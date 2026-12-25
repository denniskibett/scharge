<?php

namespace App\Http\Controllers;

use App\Support\Greeting;

/** Signed /email/seen/{send}.gif: the 1x1 picture in a greeting email. Loading it records the view (greeting_sends). */
class EmailSeenController extends Controller
{
    public function __invoke(int $send)
    {
        Greeting::seen($send);

        return response(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'))
            ->withHeaders(['Content-Type' => 'image/gif', 'Cache-Control' => 'no-store, private', 'X-Robots-Tag' => 'noindex']);
    }
}
