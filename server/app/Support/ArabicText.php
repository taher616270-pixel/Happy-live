<?php

declare(strict_types=1);

namespace App\Support;

/**
 * One spelling for text that is searched: the same name typed with a different hamza, a ta marbuta for a ha, an alef maqsura for a ya,
 * with marks or a tatweel, in another case, or with extra spaces is the same text after normalize().
 */
final class ArabicText
{
    public static function normalize(mixed $text): string
    {
        if (! is_scalar($text)) {
            return '';
        }
        $text = (string) $text;
        // the marks (fathatan..sukun, the dagger alef) and the tatweel are not part of a spelling
        $text = (string) preg_replace('/[\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{06D6}-\x{06ED}\x{0640}]/u', '', $text);
        $text = strtr($text, [
            'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ٱ' => 'ا',
            'ؤ' => 'و',
            'ئ' => 'ي', 'ى' => 'ي', 'ی' => 'ي',
            'ة' => 'ه',
            'ک' => 'ك',
        ]);

        return trim((string) preg_replace('/\s+/u', ' ', mb_strtolower($text)));
    }
}
