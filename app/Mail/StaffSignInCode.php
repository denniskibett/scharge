<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A one-time staff sign-in code (App\Support\TwoFactor), when the authenticator app is not to hand. Sent straight away. */
class StaffSignInCode extends Mailable
{
    use Queueable;

    public function __construct(public $user, public string $code, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "{$this->code} is your scharge staff sign-in code");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.otp', text: 'emails.otp-text', with: [
            'pill' => 'Staff sign-in',
            'intro' => 'enter this code on scharge to finish signing in to staff pages. Use it if your authenticator app is not to hand.',
            'warning' => 'Didn\'t try to sign in? Someone may have your password: change it now and tell your sysadmin.',
        ]);
    }
}
