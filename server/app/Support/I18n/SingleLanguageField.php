<?php

declare(strict_types=1);

namespace App\Support\I18n;

use Encore\Admin\Form;
use Encore\Admin\Form\Field;

/**
 * The one way an admin form takes a text that the app shows in several languages: ONE box with no language in its label, saved as the
 * DEFAULT language's text (the column itself), plus a link to the translation page for the other languages. A feature never adds a
 * name_en / name_ar pair: tests/Unit/I18n/NoPerLanguageFieldsTest holds that line.
 *
 * The model carries App\Models\Concerns\TranslatableContent, so the key the other languages are translated against is written in the same
 * save; this class only draws the box and builds the link.
 */
final class SingleLanguageField
{
    /**
     * The rules of the box: it is the default language's text, so it is required, and $more apply (string, max:191...).
     *
     * @param  list<mixed>  $more
     * @return list<mixed>
     */
    public static function rules(array $more = ['string', 'max:191']): array
    {
        return DefaultLanguageText::rules(DefaultLanguageText::code(), $more);
    }

    /**
     * The translation page, on the content tab, filtered to this field of this row (a new row has no key yet: the page opens on the field's table).
     */
    public static function translationsUrl(string $table, int|string|null $id, string $field): string
    {
        $search = $id === null ? 'content.' . $table . '.' : ContentKeys::keyText($table, $id, $field);

        return admin_url('translations?' . http_build_query(['scope' => 'content', 'q' => $search]));
    }

    /** the line under the box: written once, the other languages are on the translation page (a link once the row exists) */
    public static function help(string $table, int|string|null $id, string $field): string
    {
        if ($id === null) {
            return e(__('Written once, in the default language. After saving, the other languages are added from the translations page.'));
        }

        return e(__('Written once, in the default language.')) . ' <a href="' . e(self::translationsUrl($table, $id, $field)) . '">' . e(__('Translate to the other languages')) . '</a>';
    }

    /**
     * $form->text($column, $label) as the one box: default-language rules and the translation link. $id is the row being edited (null when creating).
     *
     * @param  list<mixed>  $more
     */
    public static function text(Form $form, string $table, string $column, string $label, int|string|null $id = null, array $more = ['string', 'max:191']): Field
    {
        return $form->text($column, $label)->rules(self::rules($more))->help(self::help($table, $id, $column));
    }
}
