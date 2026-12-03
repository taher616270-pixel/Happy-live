<?php

namespace App\Support;

/**
 * __() for a LABEL built from data (a permission category slug, a group, a permission name). __('auth') or __('validation') is the
 * name of a lang FILE, so it answers that file's whole array, and printing an array in a view is a 500 (htmlspecialchars(): Argument #1
 * must be of type string, array given). This always answers a string: the translation when there is one, else the key made readable.
 */
final class PanelLabel
{
    public static function text(?string $key): string
    {
        $key = (string) $key;
        $translated = __($key);

        return is_string($translated) ? $translated : ucwords(str_replace(['-', '_'], ' ', $key));
    }
}
