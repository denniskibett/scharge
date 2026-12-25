<?php

namespace Tests\Feature;

use App\Mail\ChristmasEmail;
use Tests\TestCase;

class ChristmasEmailTest extends TestCase
{
    public function test_greeting_has_the_first_name_the_unsubscribe_link_and_no_leftover_placeholders(): void
    {
        $mail = new ChristmasEmail('Amina Wanjiru', 'https://example.com/u/1');
        $mail->assertSeeInHtml('alt="Merry Christmas, Amina"', false);
        $mail->assertSeeInHtml('https://example.com/u/1');
        $mail->assertSeeInHtml('A row of homes at night');
        $mail->assertDontSeeInHtml('{{', false);
        $mail->assertSeeInText('Merry Christmas, Amina');
        $mail->assertSeeInText('https://example.com/u/1');
        $mail->assertDontSeeInText('{{');
    }

    public function test_tenants_and_companies_each_get_their_own_version(): void
    {
        $tenant = new ChristmasEmail('Amina', 'https://example.com/u/1', true);
        $company = new ChristmasEmail('Amina', 'https://example.com/u/1', false);
        foreach ([[$tenant, 'making your home on scharge', 'running your properties'], [$company, 'running your properties', 'making your home on scharge']] as [$mail, $has, $not]) {
            $mail->assertSeeInHtml($has);
            $mail->assertDontSeeInHtml($not);
            $mail->assertSeeInText($has);
        }
    }

    public function test_someone_without_a_name_is_greeted_politely(): void
    {
        (new ChristmasEmail(null, 'https://example.com/u/1'))->assertSeeInHtml('alt="Merry Christmas, there"', false);
    }
}
