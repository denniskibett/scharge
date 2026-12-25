<?php

namespace App\Support;

/**
 * A headline drawn in Unbounded, the company font, as a PNG to embed in an email: Gmail and Outlook ignore web fonts.
 * Null when it cannot be drawn (no FreeType, or letters the font lacks): the template then shows the same words as text.
 */
class EmailHeadline
{
    private const SIZE = 25;   // px, as seen in the email

    private const WIDTH = 300; // fits a small phone without shrinking

    private const SCALE = 3;   // drawn larger so it stays sharp

    /** @return array{png: string, width: int, height: int}|null */
    public static function draw(string $text): ?array
    {
        $font = resource_path('fonts/unbounded/Unbounded-Bold.ttf');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));
        if ($text === '' || ! function_exists('imagettftext') || ! is_file($font) || ! preg_match('/^[\x{20}-\x{7E}\x{A0}-\x{17F}\x{2013}\x{2014}\x{2018}-\x{201D}\x{2026}]+$/u', $text)) {
            return null;
        }

        $measure = fn (string $s, float $pt): int => ($b = imagettfbbox($pt, 0, $font, $s))[2] - $b[0];
        $max = self::WIDTH * self::SCALE;
        $pt = self::SIZE * self::SCALE * 0.75; // GD sizes are in points at 96 dpi

        // One word wider than the line (a long name): make the whole headline smaller
        $widest = max(array_map(fn ($word) => $measure($word, $pt), explode(' ', $text)));
        if ($widest > $max) {
            $pt *= $max / $widest * 0.98;
        }

        $lines = [''];
        foreach (explode(' ', $text) as $word) {
            $try = trim(end($lines).' '.$word);
            if (end($lines) !== '' && $measure($try, $pt) > $max) {
                $lines[] = $word;
            } else {
                $lines[array_key_last($lines)] = $try;
            }
        }

        $px = $pt / 0.75;
        $step = (int) round($px * 1.32);
        $width = min($max, max(array_map(fn ($line) => $measure($line, $pt), $lines))) + 4 * self::SCALE;
        $height = $step * count($lines);
        $image = imagecreate($width, $height); // few colours, small file
        imagecolorallocate($image, 255, 255, 255); // the first colour is the background
        $ink = imagecolorallocate($image, 0x1A, 0x12, 0x14);
        foreach ($lines as $i => $line) {
            imagettftext($image, $pt, 0, -imagettfbbox($pt, 0, $font, $line)[0], (int) round($i * $step + $px * 0.98), $ink, $font, $line);
        }
        ob_start();
        imagepng($image, null, 9);

        return ['png' => (string) ob_get_clean(), 'width' => intdiv($width, self::SCALE), 'height' => intdiv($height, self::SCALE)];
    }
}
