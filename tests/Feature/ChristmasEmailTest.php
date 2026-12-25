<?php

namespace Tests\Feature;

use App\Mail\ChristmasEmail;
use Tests\TestCase;

class ChristmasEmailTest extends TestCase
{
    public function test_greeting_has_the_first_name_the_unsubscribe_link_and_no_leftover_placeholders(): void
    {
        $mail = new ChristmasEmail('Amina Wanjiru', 'https://example.com/u/1');
        $mail->assertSeeInHtml('Merry Christmas, Amina<', false);
        $mail->assertSeeInHtml('https://example.com/u/1');
        $mail->assertSeeInHtml('A row of homes at night');
        $mail->assertDontSeeInHtml('{{', false);
        $mail->assertSeeInText('Merry Christmas, Amina');
        $mail->assertSeeInText('https://example.com/u/1');
        $mail->assertDontSeeInText('{{');
    }

    public function test_someone_without_a_name_is_greeted_politely(): void
    {
        (new ChristmasEmail(null, 'https://example.com/u/1'))->assertSeeInHtml('Merry Christmas, there<', false);
    }
}
