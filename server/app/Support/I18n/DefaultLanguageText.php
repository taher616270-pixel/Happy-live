<?php

declare(strict_types=1);

namespace App\Support\I18n;

use App\Models\Language;
use Illuminate\Support\Facades\Schema;

/**
 * The rule for every admin text field: ONE field, with no language in its label. What the admin types is stored
 * as the text of the panel's DEFAULT language at save time - default Arabic: the Arabic copy, default English: the English one - and the
 * other languages come from the translation system. A store that keeps one copy per language names them <base>_<code> (settings
 * app_title_ar, a column desc_en): key() / column() say which one is the default language's.
 */
final class DefaultLanguageText
{
    public static function code(): string
    {
        return Language::defaultCode();
    }

    /** the settings key of the default language's copy: app_title -> app_title_ar */
    public static function key(string $base): string
    {
        return $base . '_' . self::code();
    }

    /** the column of $table that holds the default language's copy of $base; a table with no column for that language keeps it in the source language's */
    public static function column(string $table, string $base): string
    {
        $own = $base . '_' . self::code();

        return Schema::hasColumn($table, $own) ? $own : $base . '_' . TranslationText::SOURCE_LANGUAGE;
    }

    public static function isDefault(string $code): bool
    {
        return strtolower($code) === self::code();
    }

    /**
     * The rules of a form field that holds ONE language's copy of a text (name_en, name_ar, a "ru" tab): the owner's rule is that a form
     * may refuse to save only when the DEFAULT language is the one left empty, so this field is "required" when its language is the
     * default one and "nullable" in every other case. $more are the rules that apply when something is typed (string, max:191...).
     * Never write a fixed language field as ->rules('required'): tests/Unit/I18n/NoFixedLanguageRequiredTest holds that line.
     *
     * @param  list<mixed>  $more
     * @return list<mixed>
     */
    public static function rules(string $code, array $more = []): array
    {
        return [self::isDefault($code) ? 'required' : 'nullable', ...$more];
    }
}
