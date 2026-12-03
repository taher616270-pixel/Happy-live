<?php

namespace App\Console\Commands;

use App\Models\I18n\TranslationKey;
use App\Models\I18n\TranslationValue;
use App\Models\Language;
use App\Support\I18n\TranslationStats;
use App\Support\I18n\TranslationText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * I18N-4: the default language of the content changes from FROM to TO. Content keeps its default text in the column, so this
 * moves texts, row by row: TO's translation becomes the column, and the old column text becomes FROM's translation. A row with no
 * text in TO keeps its column as it is (and is counted: it still shows FROM's text to everyone until somebody translates it).
 * Every other language's translation of a changed row turns stale on its own (its source_hash no longer matches).
 *
 *   php artisan i18n:rebase-default en ar          (dry run)
 *   php artisan i18n:rebase-default en ar --apply
 */
class I18nRebaseDefaultCommand extends Command
{
    protected $signature = 'i18n:rebase-default {from} {to} {--apply}';

    protected $description = 'Move content texts when the default language changes (dry-run unless --apply)';

    public function handle(): int
    {
        [$from, $to] = [(string) $this->argument('from'), (string) $this->argument('to')];
        foreach ([$from, $to] as $code) {
            if (preg_match(Language::CODE_PATTERN, $code) !== 1 || ! Language::query()->where('code', $code)->exists()) {
                $this->error("'{$code}' is not a language.");

                return self::FAILURE;
            }
        }
        if ($from === $to) {
            $this->error('from and to are the same language.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $count = ['keys' => 0, 'moved' => 0, 'no_text_in_to' => 0];

        DB::table('translation_keys')->where('kind', TranslationKey::KIND_CONTENT)->where('status', TranslationKey::STATUS_ACTIVE)
            ->orderBy('id')->chunkById(500, function ($keys) use ($from, $to, $apply, &$count) {
                DB::transaction(function () use ($keys, $from, $to, $apply, &$count) {
                    foreach ($keys as $key) {
                        $count['keys']++;
                        if (preg_match('/^[a-z][a-z0-9_]*$/', (string) $key->ref_table) !== 1 || ! Schema::hasColumn((string) $key->ref_table, (string) $key->ref_field)) {
                            continue;
                        }

                        $target = DB::table('translation_values')->where('key_id', $key->id)->where('language_code', $to)->lockForUpdate()->first();
                        if ($target === null || trim($target->text) === '') {
                            $count['no_text_in_to']++;

                            continue;
                        }

                        $count['moved']++;
                        if (! $apply) {
                            continue;
                        }

                        // the old default text, read under a lock from the row itself
                        $old = (string) DB::table($key->ref_table)->where('id', $key->ref_id)->lockForUpdate()->value($key->ref_field);
                        $newHash = TranslationText::sourceHash($target->text);

                        DB::table($key->ref_table)->where('id', $key->ref_id)->update([$key->ref_field => $target->text]);
                        DB::table('translation_keys')->where('id', $key->id)->update(['source_text' => $target->text, 'source_hash' => $newHash, 'updated_at' => now()]);
                        DB::table('translation_values')->where('id', $target->id)->delete();
                        if (trim($old) !== '') {
                            DB::table('translation_values')->upsert(
                                [['key_id' => $key->id, 'language_code' => $from, 'text' => TranslationText::normalize($old), 'origin' => TranslationValue::ORIGIN_MANUAL,
                                    'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $newHash, 'created_at' => now(), 'updated_at' => now()]],
                                ['key_id', 'language_code'],
                                ['text', 'origin', 'reviewed', 'quarantined', 'source_hash', 'updated_at']
                            );
                        }
                    }
                });
            });

        if ($apply) {
            TranslationStats::recompute();
        }

        $this->line($apply ? 'Applied.' : 'DRY RUN - nothing was written. Add --apply to write.');
        $this->line(sprintf('content keys: %d; texts moved from %s to %s: %d; rows with no %s text (left as they are): %d', $count['keys'], $from, $to, $count['moved'], $to, $count['no_text_in_to']));

        return self::SUCCESS;
    }
}
