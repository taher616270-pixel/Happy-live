<?php

namespace App\Console\Commands;

use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\ContentKeys;
use App\Support\I18n\TranslationGuard;
use App\Support\I18n\TranslationText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * I18N-4: fold the duplicated language columns of one table (`name_ar`, `name_en`, ...) into translations, without losing a
 * character. One column stays as the mirror - the default language's text, which every old reader keeps using; each other
 * column becomes a translation value in its language. NOTHING is deleted or rewritten: the columns stay (the second one
 * is frozen: readers of it must move to Translated::of), and a text that already has a value is left alone.
 *
 *   php artisan i18n:fold-columns categories --map=name_ar=ar --map=name_en=en --default=name_en        (dry run)
 *   php artisan i18n:fold-columns categories --map=name_ar=ar --map=name_en=en --default=name_en --apply
 *
 * One-off data work on existing rows: the person who runs it with --apply runs it deliberately, not from a migration.
 */
class I18nFoldColumnsCommand extends Command
{
    protected $signature = 'i18n:fold-columns {table} {--map=* : column=language, repeated} {--default= : the column that stays as the default-language mirror} {--apply}';

    protected $description = 'Fold duplicated language columns into translations (dry-run unless --apply; deletes nothing)';

    public function handle(): int
    {
        $table = (string) $this->argument('table');
        $default = (string) $this->option('default');

        if (preg_match('/^[a-z][a-z0-9_]*$/', $table) !== 1 || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'id')) {
            $this->error("'{$table}' is not a table with an id column.");

            return self::FAILURE;
        }

        $allowed = (array) config('i18n.content_tables.' . $table, []);
        if ($allowed === []) {
            $this->error("'{$table}' is not listed in config/i18n.php content_tables: only tables an owner has declared as admin-written text can be folded.");

            return self::FAILURE;
        }

        $map = [];
        foreach ((array) $this->option('map') as $pair) {
            [$column, $language] = array_pad(explode('=', (string) $pair, 2), 2, '');
            if (preg_match('/^[a-z][a-z0-9_]*$/', $column) !== 1 || ! in_array($column, $allowed, true) || ! Schema::hasColumn($table, $column)) {
                $this->error("'{$column}' is not a declared text column of {$table}.");

                return self::FAILURE;
            }
            if (preg_match(Language::CODE_PATTERN, $language) !== 1 || ! Language::query()->where('code', $language)->exists()) {
                $this->error("'{$language}' is not a language.");

                return self::FAILURE;
            }
            $map[$column] = $language;
        }
        if (count($map) < 2 || ! isset($map[$default])) {
            $this->error('Give at least two --map=column=language and a --default that is one of them.');

            return self::FAILURE;
        }
        if ($map[$default] !== Language::defaultCode()) {
            $this->warn("The mirror column '{$default}' is '{$map[$default]}' but the default language is '" . Language::defaultCode() . "'. Run i18n:rebase-default after if that is intended.");
        }

        $apply = (bool) $this->option('apply');
        $count = ['rows' => 0, 'keys' => 0, 'values_new' => 0, 'kept' => 0, 'differs' => 0, 'rejected' => 0, 'empty_source' => 0];
        $rejectedBy = [];

        DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($table, $default, $map, $apply, &$count, &$rejectedBy) {
            DB::transaction(function () use ($rows, $table, $default, $map, $apply, &$count, &$rejectedBy) {
                foreach ($rows as $row) {
                    $count['rows']++;
                    $source = trim((string) ($row->{$default} ?? ''));
                    if ($source === '') {
                        $count['empty_source']++;

                        continue;
                    }

                    // a dry run looks the key up (it may exist already) so its counts match what --apply would do
                    $key = $apply
                        ? ContentKeys::ensure($table, $row->id, $default, (string) $row->{$default})
                        : DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash($table, $row->id, $default))->first();
                    $count['keys']++;

                    foreach ($map as $column => $language) {
                        $text = trim((string) ($row->{$column} ?? ''));
                        if ($column === $default || $text === '') {
                            continue;
                        }

                        $codes = TranslationGuard::violations($source, $text, null, false);
                        if ($codes !== []) {
                            $count['rejected']++;
                            foreach ($codes as $code) {
                                $rejectedBy[$code] = ($rejectedBy[$code] ?? 0) + 1;
                            }

                            continue;
                        }

                        $existing = $key ? TranslationValue::query()->where('key_id', $key->id)->where('language_code', $language)->first() : null;
                        if ($existing) {
                            $count[TranslationText::normalize($existing->text) === TranslationText::normalize($text) ? 'kept' : 'differs']++;

                            continue;
                        }

                        $count['values_new']++;
                        if ($apply) {
                            DB::table('translation_values')->insertOrIgnore([[
                                'key_id' => $key->id, 'language_code' => $language, 'text' => TranslationText::normalize($text),
                                'origin' => TranslationValue::ORIGIN_MANUAL, 'reviewed' => 1, 'quarantined' => 0,
                                'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
                            ]]);
                        }
                    }
                }
            });
        });

        $this->line($apply ? 'Applied.' : 'DRY RUN - nothing was written. Add --apply to write.');
        $this->line(sprintf('rows: %d (%d without a default-language text, skipped); keys: %d; translations new: %d; already there and equal: %d; already there and DIFFERENT (left as they are): %d; rejected by the content rule: %d', $count['rows'], $count['empty_source'], $count['keys'], $count['values_new'], $count['kept'], $count['differs'], $count['rejected']));
        if ($rejectedBy !== []) {
            $this->line('rejected by: ' . json_encode($rejectedBy) . ' (the column still holds the text: nothing was lost)');
        }
        $this->line("columns are untouched; every column other than '{$default}' is now frozen and its readers must move to Translated::of().");

        return self::SUCCESS;
    }
}
