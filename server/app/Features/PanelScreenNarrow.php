<?php

declare(strict_types=1);

namespace App\Features;

/**
 * U1: how a panel screen says which rows a region / country account sees.
 *
 * A `panel_screens` item may carry `narrow` ("scope" is taken: it names the portal):
 *
 *   "narrow": "none"                                           the screen shows no per-country data (settings, a tool, a page of the
 *                                                              account's own); a restricted account may open it
 *   "narrow": {"model": "Modules\\X\\Models\\Y", "column": "country_id"}
 *                                                              the screen lists rows of `model`, and `column` of that model's table
 *                                                              holds the country id the account is narrowed by
 *
 * Nothing else is accepted. A screen with no `narrow` is NOT an error yet (feature:contract warns, item panel_scope); the one-panel
 * phase will hide such a screen from a restricted account. The base only reads the declaration - it names no feature.
 */
final class PanelScreenNarrow
{
    private const CLASS_PATTERN = '/^\\\\?[A-Za-z_][A-Za-z0-9_]*(\\\\[A-Za-z_][A-Za-z0-9_]*)*$/D';

    private const COLUMN_PATTERN = '/^[a-z][a-z0-9_]{0,63}$/D';

    /** @return list<string> why the value is not a declaration (empty: it is one) */
    public static function problems(mixed $value): array
    {
        if ($value === 'none') {
            return [];
        }
        if (! is_array($value) || array_is_list($value)) {
            return ["must be \"none\" or {\"model\": <class>, \"column\": <column>}"];
        }
        $p = [];
        foreach (array_diff(array_keys($value), ['model', 'column']) as $extra) {
            $p[] = "unknown key '{$extra}' (only model and column)";
        }
        if (! is_string($value['model'] ?? null) || preg_match(self::CLASS_PATTERN, $value['model']) !== 1) {
            $p[] = 'model: a class name';
        }
        if (! is_string($value['column'] ?? null) || preg_match(self::COLUMN_PATTERN, $value['column']) !== 1) {
            $p[] = 'column: lowercase letters, digits and _ (the column of the model\'s table that holds the country id)';
        }

        return $p;
    }

    /** @return array{model:string,column:string}|'none'|null null: the screen declared nothing (or something invalid) */
    public static function read(mixed $value): array|string|null
    {
        if ($value === 'none') {
            return 'none';
        }
        if (self::problems($value) !== []) {
            return null;
        }

        return ['model' => '\\' . ltrim($value['model'], '\\'), 'column' => $value['column']];
    }
}
