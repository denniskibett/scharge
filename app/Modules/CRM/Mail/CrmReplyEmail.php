<?php

namespace App\Modules\CRM\Mail;

use App\Models\Company;
use App\Modules\CRM\Support\EmailBody;
use App\Modules\CRM\Support\Playbook;
use App\Modules\CRM\Support\Unsubscribe;
use App\Modules\Users\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/** An account manager's answer to a prospect's reply: plain conversational email in the same thread. */
class CrmReplyEmail extends Mailable
{
    /**
     * @param string[] $thread message-ids this answers (without <>)
     * @param ?string $copyOf set for the scharge team's own copy: the prospect's address it went to. A team copy has no
     *                       Unsubscribe link or header, so nobody on the team can unsubscribe the prospect by mistake.
     */
    public function __construct(public string $subjectLine, public string $body, public User $manager, public Company $company, public array $thread = [], public ?string $copyOf = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(Playbook::fromFor($this->company), $this->manager->name.' · scharge'),
            replyTo: Playbook::replyTo($this->manager, Playbook::onboarding($this->company)),
            subject: $this->subjectLine,
        );
    }

    public function headers(): Headers
    {
        $last = end($this->thread);

        return new Headers(references: $this->thread, text: ($last ? ['In-Reply-To' => '<'.$last.'>'] : []) + ($this->copyOf ? [] : Unsubscribe::headers($this->company, $this->recipient())));
    }

    /** The address this answer goes to (its unsubscribe link is theirs). */
    public function recipient(): ?string
    {
        return $this->to[0]['address'] ?? $this->company->email;
    }

    public function content(): Content
    {
        $signature = '<p style="margin:16px 0 0">'.e($this->manager->name).'<br>scharge · <a href="https://scharge.sharet.africa">scharge.sharet.africa</a></p>';
        $unsubscribe = $this->copyOf ? null : Unsubscribe::url($this->company, $this->recipient());
        $note = $this->copyOf ? '<p style="margin:0 0 12px;padding:8px 10px;background:#f3f4f6;border-radius:6px;font-size:12px;color:#6b7280">Team copy: sent to '.e($this->copyOf).'</p>' : '';
        $footer = $unsubscribe ? '<p style="margin:24px 0 0;padding-top:12px;border-top:1px solid #e5e7eb;font-size:12px;color:#6b7280">Don\'t want these emails? '
            .'<a href="'.e($unsubscribe).'" style="color:#b91c1c;font-weight:600">Unsubscribe</a></p>' : '';

        return new Content(htmlString: '<div style="font-family:Arial,Helvetica,sans-serif;font-size:14px;line-height:1.5;color:#1f2937">'
            .$note.EmailBody::forEmail($this->body).$signature.$footer.'</div>', text: 'emails.crm-reply-text', with: ['unsubscribeUrl' => $unsubscribe]);
    }
}
