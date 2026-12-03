<?php

declare(strict_types=1);

namespace App\Support\I18n;

use Illuminate\Support\Facades\Lang;

/**
 * A feature names a row it plants (an app_features card, a panel permission) with ONE name: a translation key ("agencies::feature.name") whose text
 * each language comes from the translation files. The two columns the base tables still have (name = English, name_ar = Arabic) are filled from that
 * key, so the feature never writes a name_ar of its own.
 *
 * The old shape (a plain `name` plus a `name_ar`) keeps working until its feature drops the name_ar: a name that is not a key is taken as it is.
 */
final class OneTranslatedName
{
    /** a translation key looks like "module::group.key" or "group.key"; a sentence ("Pk Live Battle Feature") does not */
    public static function isKey(string $name): bool
    {
        return (bool) preg_match('/^(?:[A-Za-z0-9_-]+::)?[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)+$/', $name);
    }

    /**
     * @return array{0: string, 1: ?string} [the English text, the Arabic text]: from the key when $name is one that resolves, otherwise $name and $nameAr as given
     */
    public static function pair(string $name, ?string $nameAr = null): array
    {
        if ($nameAr === null && self::isKey($name)) {
            $en = self::text($name, 'en');
            $ar = self::text($name, 'ar');
            if ($en !== null || $ar !== null) {
                return [$en ?? $ar, $ar ?? $en];
            }
        }

        return [$name, $nameAr];
    }

    private static function text(string $key, string $locale): ?string
    {
        if (! Lang::hasForLocale($key, $locale)) {
            return null;
        }
        $text = Lang::get($key, [], $locale);

        return is_string($text) && $text !== '' && $text !== $key ? $text : null;
    }
}
