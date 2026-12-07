<?php

namespace App\Modules\CRM\Mail;

use App\Models\Company;
use App\Modules\Users\Models\User;
use App\Modules\CRM\Support\Playbook;
use App\Modules\CRM\Support\Unsubscribe;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * An account manager's email in the scharge "Ink" design: from sales@sharet.africa (onboarding@ once the prospect is onboarding), replies go to the manager.
 * To an existing client (not a prospect) it is the client version (owner, 7 Dec 2026): no offers list, no demo button, no unsubscribe, and
 * a footer that says they have a scharge account. $fromLabel (e.g. "scharge accounts") replaces the manager's name in the header and sender.
 */
class CrmOutreachEmail extends Mailable
{
    /** @param string[] $thread message-ids this email follows (without <>): a follow-up lands in the same thread as the first email */
    public function __construct(public string $subjectLine, public string $body, public User $manager, public ?Company $company = null, public ?string $track = null, public array $thread = [], public ?string $fromLabel = null)
    {
    }

    /** An existing client (customer), not a prospect: their emails are about their account, never sales. */
    public function client(): bool
    {
        return $this->company !== null && ($this->company->lifecycle ?? 'prospect') !== 'prospect';
    }

    public function headers(): Headers
    {
        $last = end($this->thread);

        return new Headers(references: $this->thread, text: ($last ? ['In-Reply-To' => '<'.$last.'>'] : []) + ($this->client() ? [] : Unsubscribe::headers($this->company, $this->recipient())));
    }

    /** The address this copy goes to (its unsubscribe link is theirs); the company's email for a preview. */
    public function recipient(): ?string
    {
        return $this->to[0]['address'] ?? $this->company?->email;
    }

    public function envelope(): Envelope
    {
        // Replies reach the manager's login inbox and work copy (and onboarding@ once the prospect is onboarding).
        $replyTo = Playbook::replyTo($this->manager, Playbook::onboarding($this->company));

        return new Envelope(
            from: new Address(Playbook::fromFor($this->company), $this->fromLabel ?: $this->manager->name.' · scharge'),
            replyTo: $replyTo,
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.crm-outreach',
            text: 'emails.crm-outreach-text',
            with: [
                'client' => $this->client(),
                'fromLine' => $this->fromLabel ?: $this->manager->name.', account manager at scharge',
                'optOut' => $this->client() ? '' : Playbook::OPT_OUT,
                'unsubscribeUrl' => $this->client() ? null : Unsubscribe::url($this->company, $this->recipient()),
                'book' => $this->company && ! $this->client() ? Playbook::for($this->company) : [],
                'companyName' => $this->company ? preg_replace('/\s*\([^()]*\)\s*$/', '', $this->company->name) : 'your company',
            ],
        );
    }
}
