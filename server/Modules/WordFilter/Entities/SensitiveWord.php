<?php

declare(strict_types=1);

namespace Modules\WordFilter\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\WordFilter\Support\BadWordsList;

/**
 * One word of one language's list: `lang` + `term` (owner 11-21: a list per language, each on its own). Any active word refuses the
 * text (the word filter's gate); `replacement` is what clean() writes over a match. `word` is the {code: word} JSON: a row of the
 * old shape keeps what it held, a row written since holds its own word ({lang: term}, kept with it on every save); it is not read.
 * `severity` and `action` are not read either.
 */
class SensitiveWord extends Model
{
    public const MAX_LENGTH = 191;

    protected $table = 'sensitive_words';

    protected $guarded = [];

    protected $casts = [
        'word' => 'array',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // the column the table was created with requires a value: a row of a list holds its own word there
        static::saving(function (self $row): void {
            if (is_string($row->lang) && $row->lang !== '' && is_string($row->term) && $row->term !== '') {
                $row->word = [$row->lang => $row->term];
            }
        });
    }

    /**
     * Adds the words of $lines (one per line) to the list of $lang: each trimmed, an empty line or one over the length skipped, a word
     * already in that list (case aside) skipped. Returns how many were added.
     *
     * @param iterable<string> $lines
     */
    public static function addTerms(string $lang, iterable $lines): int
    {
        $have = [];
        foreach (self::query()->where('lang', $lang)->pluck('term') as $term) {
            $have[mb_strtolower((string) $term)] = true;
        }

        $now = now();
        $rows = [];
        foreach ($lines as $line) {
            $term = trim((string) $line);
            $key = mb_strtolower($term);
            if (BadWordsList::normalize($term) === '' || mb_strlen($term) > self::MAX_LENGTH || isset($have[$key])) {
                continue;
            }
            $have[$key] = true;
            $rows[] = [
                'lang' => $lang, 'term' => $term, 'word' => json_encode([$lang => $term], JSON_UNESCAPED_UNICODE),
                'replacement' => '***', 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 500) as $chunk) {
            self::query()->insert($chunk);
        }

        return count($rows);
    }
}
