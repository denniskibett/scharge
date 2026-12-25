<?php

namespace App\Mail;

use App\Support\Greeting;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Christmas greeting to a scharge user (emails:christmas): a tenant version and a company version, each with what scharge built for them.
 * The unsubscribe link is required because it is not a service email.
 */
class ChristmasEmail extends Mailable
{
    use Queueable;

    public string $firstName;

    public function __construct(?string $name, public string $unsubscribeUrl, public bool $tenant = false, public ?string $seenUrl = null)
    {
        $this->firstName = strtok(trim((string) $name), ' ') ?: 'there';
    }

    /** What to thank them for, and what is new. Only things that are live: channel sync is built but switched off, so it is not here. */
    public function copy(): array
    {
        return $this->tenant ? [
            'thanks' => 'Thank you for making your home on scharge this year.',
            'intro' => 'In a short time we have worked to make renting simpler for you:',
            'points' => ['Pay your rent by M-Pesa, card or bank', 'See your bills and receipts in one place', 'Get a text when a new home matches what you are looking for'],
            'close' => 'We wish you and your household a home full of warmth, rest and good company this season, and a happy New Year.',
        ] : [
            'thanks' => 'Thank you for running your properties on scharge this year.',
            'intro' => 'In a short time, with your feedback, we have built:',
            'points' => ['Monthly bills and rent reminders that go out on their own', 'Rent payments matched to the right unit', 'One calendar for your short stays, so no night is booked twice', 'A map of where renters are searching, and at what budget'],
            'close' => 'We wish you, your team and your tenants a restful season, full homes and a happy New Year.',
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Merry Christmas from scharge');
    }

    public function headers(): Headers
    {
        return new Headers(text: Greeting::headers($this->unsubscribeUrl));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.christmas', text: 'emails.christmas-text', with: $this->copy());
    }
}
