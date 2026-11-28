<?php

namespace Tests\Feature;

use App\Modules\CRM\Support\InboundEmail;
use Tests\TestCase;

/** Our emails say: reply "stop" and we won't email you again. A bare STOP must count. */
class InboundOptOutTest extends TestCase
{
    private function mail(string $body): InboundEmail
    {
        return InboundEmail::parse("From: Sammy <sales@after40.test>\nTo: sales@sharet.africa\nSubject: Re: After 40 Hotel: long-stay guests?\nContent-Type: text/plain\n\n".$body);
    }

    public function test_a_bare_stop_is_an_opt_out(): void
    {
        $this->assertTrue($this->mail("STOP\n\nKind regards,\nSammy Mwenga\n\nOn Fri, 27 Nov 2026, Annete wrote:\n> Hello")->optOut());
        $this->assertTrue($this->mail("Stop sending these please")->optOut());
        $this->assertTrue($this->mail("Please remove us from your list")->optOut());
    }

    public function test_an_ordinary_reply_is_not(): void
    {
        $this->assertFalse($this->mail("Thanks, we will review and revert. Our bus stop office is in Ruiru.")->optOut());
        $this->assertFalse($this->mail("No thank you")->optOut());
    }
}
