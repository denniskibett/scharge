<?php

namespace App\Modules\CRM\Mail;

use App\Models\Company;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** For the team (account manager and sysadmins): a prospect pressed Unsubscribe in one of our emails. */
class CrmUnsubscribeNotice extends Mailable
{
    public function __construct(public Company $company, public ?string $email = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), 'scharge CRM'),
            subject: $this->company->name.($this->email ? ' ('.$this->email.')' : '').' unsubscribed from scharge emails',
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.crm-unsubscribe-notice-text');
    }
}
