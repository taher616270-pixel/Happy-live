<?php

declare(strict_types=1);

namespace App\Support\Panel;

/**
 * The save side of <x-panel.repeater>: the rows come back in the order they were on screen (the browser posts them in that order, and the
 * script renumbers them to match), a row the admin left empty is dropped, and only the keys the screen declared are kept.
 */
final class RepeaterRows
{
    /**
     * @param  mixed  $input  what the request holds under the repeater's name
     * @param  list<string>  $keys  the keys of the row's fields, in the order the controller wants them
     * @param  string|null  $decides  the key that must have a value for the row to count (a select never does: it is never empty). By default the first
     *                                key that is not `id`: a new row has no id yet, so an id can never decide.
     * @return list<array<string, string>>
     */
    public static function from(mixed $input, array $keys, ?string $decides = null): array
    {
        if (! is_array($input) || $keys === []) {
            return [];
        }
        $decides ??= self::firstNonId($keys);
        if ($decides === 'id') {
            throw new \InvalidArgumentException('The id cannot decide whether a row counts: a new row has no id. Name another key.');
        }
        $out = [];
        foreach ($input as $row) {
            if (! is_array($row)) {
                continue;
            }
            $kept = [];
            foreach ($keys as $key) {
                $value = $row[$key] ?? '';
                $kept[$key] = is_scalar($value) ? trim((string) $value) : '';
            }
            if (($kept[$decides] ?? '') !== '') {
                $out[] = $kept;
            }
        }

        return $out;
    }

    /**
     * The id of a row comes from the browser: anyone can post the id of ANOTHER entity's row and have it updated. Pass the ids that belong to the entity
     * being saved (its own rows, read from the database); any other id is blanked, so the row is saved as a new one of this entity.
     *
     * @param  list<array<string, string>>  $rows  the result of from()
     * @param  iterable<int|string>  $ownedIds
     * @return list<array<string, string>>
     */
    public static function own(array $rows, iterable $ownedIds, string $idKey = 'id'): array
    {
        $owned = [];
        foreach ($ownedIds as $id) {
            $owned[(string) $id] = true;
        }
        foreach ($rows as &$row) {
            if (isset($row[$idKey]) && $row[$idKey] !== '' && ! isset($owned[(string) $row[$idKey]])) {
                $row[$idKey] = '';
            }
        }

        return $rows;
    }

    private static function firstNonId(array $keys): string
    {
        foreach ($keys as $key) {
            if ($key !== 'id') {
                return $key;
            }
        }
        throw new \InvalidArgumentException('A repeater needs a key besides id.');
    }
}
