<?php

namespace App\Mail;

use App\Support\Greeting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** A day on the greetings calendar (emails:greeting). Built by App\Support\Greeting::mail; $words has subject, heading, body1 and body2. */
class GreetingEmail extends Mailable
{
    use Queueable;

    public function __construct(public string $key, public string $alt, public array $words, public string $unsubscribeUrl, public ?string $seenUrl = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->words['subject']);
    }

    public function headers(): Headers
    {
        return new Headers(text: Greeting::headers($this->unsubscribeUrl));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.greeting', text: 'emails.greeting-text', with: $this->words);
    }
}
