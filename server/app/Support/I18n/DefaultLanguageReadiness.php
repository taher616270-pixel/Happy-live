<?php

namespace App\Support\I18n;

/**
 * A language becomes the default only when every one of its keys is translated (the app texts, the panel texts and the admin
 * content). The default is the language an empty text falls back to, so it cannot itself have holes. The language the keys are written in
 * (English) has nothing to translate.
 */
final class DefaultLanguageReadiness
{
    /** how many texts of the language are still empty or missing, counted fresh from the rows */
    public static function missing(string $code): int
    {
        if ($code === TranslationText::SOURCE_LANGUAGE) {
            return 0;
        }
        $missing = 0;
        foreach (TranslationStats::recompute() as $row) {
            if ($row['language_code'] === $code) {
                $missing += max(0, (int) $row['total'] - (int) $row['translated']);
            }
        }

        return $missing;
    }

    /** @throws LanguageDefaultRefused */
    public static function assertReady(string $code): void
    {
        $missing = self::missing($code);
        if ($missing > 0) {
            throw new LanguageDefaultRefused($code, $missing);
        }
    }
}
