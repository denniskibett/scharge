<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Christmas greeting to a scharge user. Nothing sends it yet; the unsubscribe link is required because it is not a service email. */
class ChristmasEmail extends Mailable
{
    use Queueable;

    public string $firstName;

    public function __construct(?string $name, public string $unsubscribeUrl)
    {
        $this->firstName = strtok(trim((string) $name), ' ') ?: 'there';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Merry Christmas from scharge');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.christmas', text: 'emails.christmas-text');
    }
}
