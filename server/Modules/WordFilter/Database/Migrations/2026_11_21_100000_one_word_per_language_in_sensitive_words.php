<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One word of one language per row (owner 11-21: a tab per language, each list on its own). A row is now `lang` + `term`; the old
 * `word` JSON {code: word} of a row stays as it was (no longer read) so nothing a server holds is lost, and a new row writes its own
 * word there ({lang: term}): the column keeps the shape it was created with, so the table is only added to (no column is changed).
 *
 * Every (language, word) of every row is kept: the row takes one of its words, each further one becomes a new row with the same
 * replacement and switch; a language key is read in lower case (`EN` is `en`). The same word twice in one language (case aside) is one
 * row, active when any of them was. No row is ever removed: a row whose words are all held by other rows stays as it was (`lang` empty,
 * so no list shows it; its `word` and `replacement` untouched). Each row is split in one transaction, and rows already split are not
 * read again, so the migration can stop anywhere and run again.
 */
return new class extends Migration {
    private const MAX = 191;

    public function up(): void
    {
        if (! Schema::hasTable('sensitive_words')) {
            return;
        }

        if (! Schema::hasColumn('sensitive_words', 'lang')) {
            Schema::table('sensitive_words', function (Blueprint $table) {
                $table->string('lang', 12)->nullable()->after('id');
                $table->string('term', self::MAX)->nullable()->after('lang');
                $table->index(['lang', 'is_active'], 'sensitive_words_lang_active_index');
            });
        }

        $seen = [];
        DB::table('sensitive_words')->whereNotNull('lang')->orderBy('id')
            ->select(['id', 'lang', 'term'])
            ->each(function ($row) use (&$seen) {
                $seen[$row->lang . "\0" . mb_strtolower((string) $row->term)] ??= (int) $row->id;
            });

        DB::table('sensitive_words')->whereNull('lang')->orderBy('id')
            ->chunkById(500, function ($rows) use (&$seen) {
                foreach ($rows as $row) {
                    $this->split($row, $seen);
                }
            });
    }

    public function down(): void
    {
        // nothing to undo: no row was removed and `word` still holds what every old row held; the split rows are the admin's lists from now on
    }

    /**
     * One old row, in one transaction: the new rows are written first and the row takes its own word last, so a run that stops halfway
     * leaves the row as it was (it is read again on the next run) and never a row that lost words it held.
     *
     * @param array<string,int> $seen "lang\0lowercased term" => the id of the row that holds it
     */
    private function split(object $row, array &$seen): void
    {
        $fresh = [];
        $active = [];
        foreach ($this->pairs($row->word) as [$lang, $term]) {
            $key = $lang . "\0" . mb_strtolower($term);
            if (isset($seen[$key])) {
                if ((int) $row->is_active === 1) {
                    $active[] = $seen[$key];
                }
                continue;
            }
            $fresh[$key] ??= [$lang, $term];
        }
        if ($fresh === [] && $active === []) {
            return;
        }

        $ids = DB::transaction(function () use ($row, $fresh, $active) {
            if ($active !== []) {
                DB::table('sensitive_words')->whereIn('id', $active)->update(['is_active' => 1]);
            }
            $ids = [];
            $first = array_key_first($fresh);
            foreach ($fresh as $key => [$lang, $term]) {
                if ($key === $first) {
                    continue;
                }
                $ids[$key] = (int) DB::table('sensitive_words')->insertGetId([
                    'lang' => $lang,
                    'term' => $term,
                    'word' => json_encode([$lang => $term], JSON_UNESCAPED_UNICODE),
                    'replacement' => $row->replacement,
                    'severity' => $row->severity,
                    'action' => $row->action,
                    'is_active' => $row->is_active,
                    'created_at' => $row->created_at,
                    'updated_at' => $row->updated_at,
                ]);
            }
            if ($first !== null) {
                [$lang, $term] = $fresh[$first];
                DB::table('sensitive_words')->where('id', $row->id)->update(['lang' => $lang, 'term' => $term]);
                $ids[$first] = (int) $row->id;
            }

            return $ids;
        });

        foreach ($ids as $key => $id) {
            $seen[$key] = $id;
        }
    }

    /** @return list<array{0:string,1:string}> [language code (lower case), word] of every word a list can hold */
    private function pairs(mixed $word): array
    {
        $decoded = is_string($word) ? json_decode($word, true) : $word;
        if (is_string($decoded)) {
            $decoded = json_decode($decoded, true);
        }
        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $lang => $term) {
            $lang = is_string($lang) ? strtolower(trim($lang)) : '';
            $term = is_string($term) ? trim($term) : '';
            if ($term === '' || preg_match('/^[a-z]{2,3}(-[a-z]{2,4})?$/D', $lang) !== 1 || mb_strlen($term) > self::MAX) {
                continue;
            }
            $out[] = [$lang, $term];
        }

        return $out;
    }
};
