<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * The extra columns a FEATURE adds to the tables of "the other accounts on this phone" in the user grids, without the grid naming the
 * feature: the empty place PanelSlots 'users.peer_cell'. A feature registers an entry from its provider; a feature that is not
 * installed registers nothing, so the table is the base's (name, uid / created at).
 *
 *   PanelSlots::register('users.peer_cell', 'phone', 'owner', ['label' => 'phone', 'column' => 'phone', 'order' => 10]);
 *
 * Entry data: label is a translation key (the table header), column is the users column printed (escaped by the table), order places
 * the column among the features' (default 100); icon (a font-awesome class), glyph and image (a public asset) are how the same value is
 * drawn as a line on a user's profile card (lines()).
 */
final class UserPeerCells
{
    public const PLACE = 'users.peer_cell';

    /** @return list<array{label:string,column:string}> the entries, in order */
    private static function entries(): array
    {
        $entries = array_values(PanelSlots::all(self::PLACE));
        usort($entries, fn (array $a, array $b) => ((int) ($a['order'] ?? 100)) <=> ((int) ($b['order'] ?? 100)));

        return $entries;
    }

    /** @return list<string> the users columns a query loading the peers must select */
    public static function columns(): array
    {
        return array_map(fn (array $e) => (string) $e['column'], self::entries());
    }

    /** @return list<string> the translated headers */
    public static function headers(): array
    {
        return array_map(fn (array $e) => __((string) $e['label']), self::entries());
    }

    /**
     * The same values as lines of a profile card: label, the raw value (the view escapes), and the icon / emoji / image each entry names.
     *
     * @return list<array{label:string,value:string,icon:string,emoji:string,image:string}>
     */
    public static function lines(object $user): array
    {
        return array_map(fn (array $e) => [
            'label' => __((string) $e['label']),
            'value' => (string) ($user->{$e['column']} ?? ''),
            'icon' => (string) ($e['icon'] ?? 'fa fa-info-circle'),
            'emoji' => (string) ($e['emoji'] ?? ''),
            'image' => (string) ($e['image'] ?? ''),
        ], self::entries());
    }

    /** @return array<string,string> column => the escaped value of this user */
    public static function cells(object $user): array
    {
        $out = [];
        foreach (self::columns() as $column) {
            $out[$column] = e((string) ($user->{$column} ?? ''));
        }

        return $out;
    }
}
