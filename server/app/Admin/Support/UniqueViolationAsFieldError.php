<?php

declare(strict_types=1);

namespace App\Admin\Support;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

/**
 * A panel form checks its `unique` rules against what the administrator typed, and what is stored is not always what was typed: a value is
 * written in its normal form by the model (a number without its spaces and dashes, an address in lower case), so a second account typed the other way
 * passes the rule and meets the database's own unique index, which used to end the request in a 500 page (or, out of debug, "something went wrong")
 * where the rule itself would have said the value is taken.
 *
 * The exception handler asks this class about every unique violation a panel write raises: when the violated index is a single-column unique index
 * (not the primary key) of a column the request carried, the answer is the field's own error, worded by the framework's `unique` text in the panel's
 * language - the one a failed rule gives. Whose column it is does not matter and is not asked: any feature's field gets it. A violation of anything else
 * (an index of columns the form did not send, a primary key, a read request) is not the administrator's typing and keeps its ordinary answer.
 * The same question, without the words, is typedDuplicate(): which table and column, for the one line the log keeps of such a duplicate.
 */
final class UniqueViolationAsFieldError
{
    /** @return array<string, list<string>>|null field => messages, or null when this is not a typed duplicate */
    public static function messages(\Throwable $e, Request $request): ?array
    {
        $typed = self::typedDuplicate($e, $request);

        return $typed === null ? null : [$typed['column'] => [trans('validation.unique', ['attribute' => self::attribute($typed['column'])])]];
    }

    /** @return array{table: string, column: string}|null the table the statement wrote and the one column of the unique index it violated, or null when this is not a typed duplicate */
    public static function typedDuplicate(\Throwable $e, Request $request): ?array
    {
        if (! $e instanceof UniqueConstraintViolationException || in_array($request->getRealMethod(), ['GET', 'HEAD'], true)) {
            return null;
        }

        // "Duplicate entry 'x' for key 'users_phone_unique'" (MariaDB) or for key 'users.users_phone_unique' (MySQL 8): the index, and the table the statement writes
        if (! preg_match("/for key '(?:[^']*\\.)?([^'.]+)'/", $e->getMessage(), $index)
            || ! preg_match('/^\s*(?:insert\s+(?:ignore\s+)?into|update(?:\s+ignore)?)\s+[`"]?([A-Za-z0-9_$]+)[`"]?/i', $e->getSql(), $table)) {
            return null;
        }

        try {
            $violated = collect(Schema::getIndexes($table[1]))
                ->first(fn (array $i) => strcasecmp((string) $i['name'], $index[1]) === 0 && $i['unique'] && ! $i['primary']);
        } catch (\Throwable) {
            return null; // the schema cannot be read: the failure keeps its ordinary answer
        }

        $columns = $violated['columns'] ?? [];
        if (count($columns) !== 1 || ! $request->exists($columns[0])) {
            return null;
        }

        return ['table' => $table[1], 'column' => $columns[0]];
    }

    /**
     * The name a validation message gives the field: the language's word for it in validation.attributes, else the text the panel's forms label it with
     * (the translation whose key is the column: `uid` is "Unique ID"), else the column read as words.
     */
    private static function attribute(string $column): string
    {
        foreach (["validation.attributes.{$column}", $column] as $key) {
            $word = trans($key);
            if (is_string($word) && $word !== $key) {
                return $word;
            }
        }

        return str_replace('_', ' ', $column);
    }
}
