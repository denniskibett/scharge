<?php

namespace Tests\Feature;

use App\Mail\ChristmasEmail;
use App\Support\EmailHeadline;
use Tests\TestCase;

class EmailHeadlineTest extends TestCase
{
    public function test_it_draws_names_within_the_line(): void
    {
        foreach (['Merry Christmas, Amina', 'Merry Christmas, Wanjikũ', 'Merry Christmas, Bartholomew-Christopherson-Kipchirchir', "Merry Christmas, Ng'ang'a"] as $text) {
            $drawn = EmailHeadline::draw($text);
            $this->assertSame("\x89PNG", substr($drawn['png'], 0, 4), $text);
            $this->assertLessThanOrEqual(304, $drawn['width'], $text);
            $image = imagecreatefromstring($drawn['png']);
            $corner = imagecolorsforindex($image, imagecolorat($image, imagesx($image) - 1, imagesy($image) - 1));
            $this->assertSame([255, 255, 255], [$corner['red'], $corner['green'], $corner['blue']], 'pure white behind the words');
            $this->assertLessThan(20000, strlen($drawn['png']), $text);
        }
    }

    public function test_letters_the_font_lacks_stay_as_text(): void
    {
        $this->assertNull(EmailHeadline::draw('Merry Christmas, 王芳'));
        $html = (new ChristmasEmail('王芳', 'https://example.com/u/1'))->render();
        $this->assertStringContainsString('Merry Christmas, 王芳</h1>', $html);
        $this->assertStringNotContainsString('headline.png', $html);
    }
}
