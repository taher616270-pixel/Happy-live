<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\User;

/**
 * The numbers a FEATURE adds to the panel's user statistics screen and to UserCommon::userMoreStatistics without either naming the
 * feature: the empty places PanelSlots 'user.statistic.row' and 'user.statistic.card'. A feature registers entries from its provider; a
 * feature that is not installed registers nothing, so the screen has exactly the base's numbers.
 *
 *   PanelSlots::register(UserStatisticParts::ROW, 'example.earned', 'example', [
 *       'side' => 'earned', 'key' => 'example', 'label' => 'example', 'value' => fn (User $u) => $u->exampleRows?->sum('amount') ?? 0,
 *   ]);
 *   PanelSlots::register(UserStatisticParts::CARD, 'example_total', 'example', [
 *       'label' => 'Example Total', 'icon' => 'fa-star', 'tone' => 'success', 'value' => fn (User $u) => ..., 'sub' => fn (User $u) => '3 rounds',
 *   ]);
 *
 * Row data: side ('earned' | 'losed': which total it joins), key (the key in the statistics array), label (a translation key, shown with
 * trans()), value(User): int|float, quiet? (counts in the totals, not listed in the breakdown). Card data: label (translation key), value(User), icon, tone, sub?(User): string, order? (default 100).
 * A row is added to the statistics array BEFORE the totals are summed, so it counts in `total.earned` / `total.losed`.
 *
 *   PanelSlots::register(UserStatisticParts::SECTION, 'example.earned', 'example', [
 *       'side' => 'earned', 'title' => 'Example breakdown', 'icon' => 'fa fa-line-chart', 'total_label' => 'Example total', 'order' => 10,
 *   ]);
 *
 * Section data: a table the screen draws under the cards, listing the rows of one side (title and total_label are translation keys). The screen has
 * no table of its own: with no section registered it shows the cards alone.
 */
final class UserStatisticParts
{
    public const ROW = 'user.statistic.row';
    public const CARD = 'user.statistic.card';
    public const SECTION = 'user.statistic.section';

    /** @return list<array{side:string,key:string,label:string,value:\Closure}> */
    public static function rows(): array
    {
        return array_values(PanelSlots::all(self::ROW));
    }

    /** the features' rows of one side as label => number, for the screen's breakdown lists */
    public static function breakdown(string $side, array $statistics): array
    {
        $out = [];
        foreach (self::rows() as $row) {
            if ($row['side'] === $side && empty($row['quiet'])) {
                $out[trans($row['label'])] = (float) ($statistics[$side][$row['key']] ?? 0);
            }
        }

        return $out;
    }

    /**
     * the tables the features ask for, ready for the screen: title, icon, the rows of the side and its total
     *
     * @param  array<string,mixed>  $statistics  what UserCommon::userMoreStatistics returned for the user
     * @return list<array{title:string,icon:string,rows:array<string,float>,total_label:string,total:float}>
     */
    public static function sections(array $statistics): array
    {
        $entries = array_values(PanelSlots::all(self::SECTION));
        usort($entries, fn (array $a, array $b) => ((int) ($a['order'] ?? 100)) <=> ((int) ($b['order'] ?? 100)));

        return array_map(fn (array $e): array => [
            'title' => trans($e['title']),
            'icon' => $e['icon'] ?? 'fa fa-table',
            'rows' => self::breakdown($e['side'], $statistics),
            'total_label' => trans($e['total_label']),
            'total' => (float) ($statistics['total'][$e['side']] ?? 0),
        ], $entries);
    }

    /** @return list<array<string,mixed>> the features' cards for this user, ready for the screen */
    public static function cards(User $user): array
    {
        $entries = array_values(PanelSlots::all(self::CARD));
        usort($entries, fn (array $a, array $b) => ((int) ($a['order'] ?? 100)) <=> ((int) ($b['order'] ?? 100)));

        return array_map(function (array $e) use ($user): array {
            $card = [
                'label' => trans($e['label']),
                'value' => ($e['value'])($user),
                'icon' => $e['icon'] ?? 'fa-circle',
                'tone' => $e['tone'] ?? 'neutral',
                'order' => (int) ($e['order'] ?? 100),
            ];
            if (isset($e['sub'])) {
                $card['sub'] = ($e['sub'])($user);
            }

            return $card;
        }, $entries);
    }
}
