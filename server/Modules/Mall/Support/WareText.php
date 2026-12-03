<?php

namespace Modules\Mall\Support;

use App\Support\I18n\Translated;
use Illuminate\Database\Eloquent\Model;

/**
 * A product's name or title in the reader's language: the translation system (Translated::of: the reader's language, the default
 * language, English).
 */
final class WareText
{
    public static function of(Model $ware, string $field, ?string $locale = null): string
    {
        return Translated::of($ware, $field, $locale);
    }
}
