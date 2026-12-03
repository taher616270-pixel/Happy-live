<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Finding a user by a part of his name, in one place: the typed text and the stored name are both put through ArabicText::normalize()
 * (the stored side lives in users.search_name, kept by the User model and filled for old rows by backfill()), so the spelling does
 * not matter, and the column is compared with a plain LIKE ('x%' can use the index on it).
 */
final class UserNameSearch
{
    public const COLUMN = 'users.search_name';

    /** the stored side of a name */
    public static function stored(?string $name): string
    {
        return mb_substr(ArabicText::normalize($name), 0, 200);
    }

    /** the typed side; '' means the text has nothing to match a name by */
    public static function typed(mixed $text): string
    {
        return ArabicText::normalize($text);
    }

    /** "x%" or "%x%" as a LIKE operand matching only the text itself (wildcards typed are plain characters) */
    public static function like(string $typed, bool $prefixOnly = false): string
    {
        return ($prefixOnly ? '' : '%') . IdSearch::escapeLike($typed) . '%';
    }

    /** a condition for a where group: the name contains the typed text (nothing typed matches nobody) */
    public static function matches($query, mixed $text, string $boolean = 'or'): void
    {
        $typed = self::typed($text);
        $query->{$boolean === 'or' ? 'orWhere' : 'where'}(self::COLUMN, 'like', $typed === '' ? '' : self::like($typed));
    }

    /** a score for ordering: the name begins with the text, then contains it (SQL fragment + its bindings) */
    public static function score(mixed $text, int $prefix = 200, int $contains = 100): array
    {
        $typed = self::typed($text);
        if ($typed === '') {
            return ['0', []];
        }

        return ["CASE WHEN " . self::COLUMN . " LIKE ? THEN {$prefix} WHEN " . self::COLUMN . " LIKE ? THEN {$contains} ELSE 0 END", [self::like($typed, true), self::like($typed)]];
    }

    /** the rows that have no search_name yet, in steps by id, safe to run again; returns how many were filled */
    public static function backfill(int $step = 1000): int
    {
        $filled = 0;
        $lastId = 0;
        do {
            $rows = \Illuminate\Support\Facades\DB::table('users')->where('id', '>', $lastId)->whereNull('search_name')
                ->orderBy('id')->limit($step)->get(['id', 'name']);
            foreach ($rows as $row) {
                \Illuminate\Support\Facades\DB::table('users')->where('id', $row->id)->whereNull('search_name')
                    ->update(['search_name' => self::stored($row->name)]);
                $lastId = (int) $row->id;
                $filled++;
            }
        } while ($rows->count() === $step);

        return $filled;
    }
}
