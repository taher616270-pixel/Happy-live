<?php

declare(strict_types=1);

namespace App\Admin\Form;

use Illuminate\Support\Arr;
use Illuminate\Support\ViewErrorBag;

/**
 * The form engine (design: the panel kit, form-engine/SPEC.md): every laravel-admin field view in
 * resources/views/vendor/admin/form draws its label, hint, error and required mark through <x-panel.field>, and reads them from
 * the variables laravel-admin hands its views through this one class, so no field view repeats how.
 */
final class KitField
{
    /**
     * @param  array<string, mixed>  $vars  the variables of a laravel-admin field view (Field::variables())
     * @return array{label: string, for: ?string, hint: ?string, error: ?string, required: bool, hideLabel: bool}
     */
    public static function props(array $vars, ?ViewErrorBag $errors = null): array
    {
        $labelClass = (string) Arr::get($vars, 'viewClass.label', '');

        return [
            'label' => (string) ($vars['label'] ?? ''),
            'for' => isset($vars['id']) && is_string($vars['id']) ? $vars['id'] : null,
            'hint' => self::hint($vars['help'] ?? null),
            'error' => self::error($errors, $vars['errorKey'] ?? ($vars['column'] ?? null)),
            'required' => str_contains($labelClass, 'asterisk') || (bool) preg_match('/(^|\s)required(=|\s|$)/', (string) ($vars['attributes'] ?? '')),
            'hideLabel' => (bool) preg_match('/(^|\s)hidden(\s|$)/', $labelClass),
        ];
    }

    /** The help line of a field: laravel-admin keeps it as ['text' => .., 'icon' => ..]; the kit shows the text only. */
    public static function hint(mixed $help): ?string
    {
        $text = is_array($help) ? ($help['text'] ?? null) : $help;

        return is_string($text) && trim(strip_tags($text)) !== '' ? trim(strip_tags($text)) : null;
    }

    /** The first message of a field; a range field (date range, lat/lng) keys its errors per part. */
    public static function error(?ViewErrorBag $errors, mixed $errorKey): ?string
    {
        if (! $errors || $errorKey === null) {
            return null;
        }
        $keys = is_array($errorKey) ? array_map(fn ($col, $key) => $col . $key, $errorKey, array_keys($errorKey)) : [(string) $errorKey];
        foreach ($keys as $key) {
            if ($errors->has($key)) {
                return (string) $errors->first($key);
            }
        }

        return null;
    }

    /**
     * Every message of the form, each with the id of its field, for the summary above a form that failed to save (pnl-errsum).
     *
     * @return list<array{message: string, target: string}>
     */
    public static function summary(?ViewErrorBag $errors): array
    {
        if (! $errors || $errors->isEmpty()) {
            return [];
        }
        $out = [];
        foreach ($errors->getBag('default')->messages() as $key => $messages) {
            $out[] = ['message' => (string) $messages[0], 'target' => self::idOf((string) $key)];
        }

        return $out;
    }

    /** The id laravel-admin gives the input of a column ("profile.gender" => "profile_gender"). */
    public static function idOf(string $column): string
    {
        return str_replace(['.', '[', ']'], ['_', '_', ''], $column);
    }

    /**
     * Whether the prepend of a text field says something (a currency sign, a unit) or is only the decorative icon laravel-admin puts
     * before every input (fa-pencil, fa-envelope ...), which the kit leaves out.
     */
    public static function meaningfulAddon(mixed $addon): bool
    {
        $text = trim((string) $addon);

        return $text !== '' && ! preg_match('#^<i\s+class="[^"]*"\s*>\s*</i>$#', $text);
    }

    /**
     * The attribute string laravel-admin prints on a control, with the kit's class in place of Bootstrap's form-control and without the fixed
     * widths some fields write inline (number 100px, date 110px): a kit control fills its cell. Given the label, the automatic placeholder goes.
     */
    public static function attrs(mixed $attributes, string $class = 'pnl-input', ?string $label = null): string
    {
        $attributes = preg_replace('/\bclass="form-control\b/', 'class="' . $class, (string) $attributes);
        if ($label !== null && $label !== '') {
            // laravel-admin's automatic placeholder ("Input Name") repeats the label; a placeholder a screen wrote itself stays
            $attributes = str_replace(' placeholder="' . e(trans('admin.input') . ' ' . $label) . '"', '', $attributes);
        }

        return (string) preg_replace('/\s*style="width:\s*\d+px;?"/', '', $attributes);
    }
}
