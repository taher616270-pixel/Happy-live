<?php

use App\Support\I18n\ContentKeys;
use App\Support\I18n\TranslationText;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Profile\Database\Seeders\WorldCountriesSeeder;

/*
 * Owner rule (KB, «Israel is not a country, there is Palestine only»): PS is Palestine in every language, never "the Palestinian territories".
 * WorldCountriesSeeder took the names of PS from ICU («الأراضي الفلسطينية», "Palestinian Territories", 巴勒斯坦领土, Wilayah Palestina, ...); it now
 * carries our own names (WorldCountriesSeeder::FIXED_NAMES). This puts them on what the old seeder already wrote, found by iso = 'PS' (never by id):
 *   - countries: e_name, name and every language of `translations`;
 *   - the copy on the translation page: the key content.countries.<id>.translations (its English source) and its values per language;
 *   - the text columns profiles.country, form_requests.country and additional_infos.country.
 * A value changes ONLY when it is, whole, one of ICU's old names in that language (ICU 72's list below, plus what the ICU of this server says): a
 * name somebody edited by hand is not touched, and a server whose PS row already says Palestine changes nothing. Nothing is deleted or dropped.
 *
 * Before any row changes, every old value is written to storage/app/oneoff/palestine-names.<time>.json (the volume that outlives deploys); if that
 * file cannot be written the migration fails and changes nothing. down() reads the newest file of this database and puts each value back, only
 * where it still holds what this migration wrote. Safe to run any number of times: a second run finds nothing to change and writes no file.
 */
return new class extends Migration
{
    /** what ICU 72 calls PS in each language: what the seeder wrote before 2026-11-30 */
    private const ICU72 = [
        'ar' => 'الأراضي الفلسطينية', 'en' => 'Palestinian Territories', 'es' => 'Territorios Palestinos', 'fa' => 'سرزمین‌های فلسطینی',
        'he' => 'השטחים הפלסטיניים', 'hi' => 'फ़िलिस्तीनी क्षेत्र', 'id' => 'Wilayah Palestina', 'ja' => 'パレスチナ自治区', 'ko' => '팔레스타인 지구',
        'ms' => 'Wilayah Palestin', 'nl' => 'Palestijnse gebieden', 'pl' => 'Terytoria Palestyńskie', 'pt' => 'Territórios palestinos',
        'pt-BR' => 'Territórios palestinos', 'ru' => 'Палестинские территории', 'tr' => 'Filistin Bölgeleri', 'uk' => 'Палестинські території',
        'ur' => 'فلسطینی خطے', 'zh-CN' => '巴勒斯坦领土', 'zh-TW' => '巴勒斯坦自治區',
    ];

    /** [table, column] of the text columns that carry a country as text */
    private const TEXT_COLUMNS = [['profiles', 'country'], ['form_requests', 'country'], ['additional_infos', 'country']];

    private const REPORT_DIR = 'app/oneoff';

    private const REPORT_PREFIX = 'palestine-names.';

    public function up(): void
    {
        if (! Schema::hasTable('countries')) {
            return;
        }
        $fixed = WorldCountriesSeeder::FIXED_NAMES['PS'];
        $old = $this->oldNames($fixed);
        $report = ['database' => DB::getDatabaseName(), 'countries' => [], 'keys' => [], 'values' => [], 'text' => []];

        foreach (DB::table('countries')->where('iso', 'PS')->orderBy('id')->get(['id', 'name', 'e_name', 'translations']) as $row) {
            $set = [];
            if ($this->isOld((string) $row->e_name, $old['en'])) {
                $set['e_name'] = $fixed['en'];
            }
            if ($this->isOld((string) $row->name, $old['ar'])) {
                $set['name'] = $fixed['ar'];
            }
            $map = json_decode((string) $row->translations, true);
            if (is_array($map)) {
                $new = $map;
                foreach ($map as $locale => $text) {
                    if (is_string($text) && isset($old[$locale], $fixed[$locale]) && $this->isOld($text, $old[$locale])) {
                        $new[$locale] = $fixed[$locale];
                    }
                }
                if ($new !== $map) {
                    $set['translations'] = json_encode($new, JSON_UNESCAPED_UNICODE);
                }
            }
            if ($set !== []) {
                $report['countries'][] = ['id' => (int) $row->id, 'old' => array_intersect_key((array) $row, $set), 'new' => $set];
            }
            $this->planTranslationPage((int) $row->id, $fixed, $old, $report);
        }
        $this->planTextColumns($fixed, $old, $report);

        if ($report['countries'] === [] && $report['keys'] === [] && $report['values'] === [] && $report['text'] === []) {
            return;   // nothing holds an old name: a clean server, or a second run
        }
        $this->writeReport($report);

        DB::transaction(function () use ($report): void {
            foreach ($report['countries'] as $c) {
                DB::table('countries')->where('id', $c['id'])->update($c['new']);
            }
            foreach ($report['keys'] as $k) {
                DB::table('translation_keys')->where('id', $k['id'])->update(['source_text' => $k['new'], 'source_hash' => TranslationText::sourceHash($k['new']), 'updated_at' => now()]);
            }
            foreach ($report['values'] as $v) {
                $update = ['text' => $v['new'], 'updated_at' => now()];
                if ($v['source_hash'] !== null) {
                    $update['source_hash'] = $v['source_hash'];
                }
                DB::table('translation_values')->where('id', $v['id'])->update($update);
            }
            foreach ($report['text'] as $t) {
                DB::table($t['table'])->where('id', $t['id'])->whereRaw('BINARY `' . $t['column'] . '` = BINARY ?', [$t['old']])->update([$t['column'] => $t['new']]);
            }
        });
        $this->forgetCaches();
    }

    /** puts back what the newest report of this database changed, only where it still holds what up() wrote */
    public function down(): void
    {
        $files = glob(storage_path(self::REPORT_DIR) . '/' . self::REPORT_PREFIX . '*.json') ?: [];
        rsort($files);
        foreach ($files as $file) {
            $report = json_decode((string) file_get_contents($file), true);
            if (! is_array($report) || ($report['database'] ?? null) !== DB::getDatabaseName()) {
                continue;
            }
            DB::transaction(function () use ($report): void {
                foreach ($report['countries'] ?? [] as $c) {
                    $now = DB::table('countries')->where('id', $c['id'])->first(['name', 'e_name', 'translations']);
                    if ($now === null) {
                        continue;
                    }
                    $back = [];
                    foreach (['name', 'e_name'] as $col) {
                        if (isset($c['new'][$col]) && (string) $now->{$col} === $c['new'][$col]) {
                            $back[$col] = $c['old'][$col];
                        }
                    }
                    if (isset($c['new']['translations'])) {
                        $current = json_decode((string) $now->translations, true);
                        $wrote = json_decode($c['new']['translations'], true);
                        $before = json_decode((string) $c['old']['translations'], true);
                        if (is_array($current) && is_array($wrote) && is_array($before)) {
                            foreach ($before as $locale => $text) {
                                if (($wrote[$locale] ?? null) !== $text && ($current[$locale] ?? null) === ($wrote[$locale] ?? null)) {
                                    $current[$locale] = $text;
                                }
                            }
                            $back['translations'] = json_encode($current, JSON_UNESCAPED_UNICODE);
                        }
                    }
                    if ($back !== []) {
                        DB::table('countries')->where('id', $c['id'])->update($back);
                    }
                }
                foreach ($report['keys'] ?? [] as $k) {
                    DB::table('translation_keys')->where('id', $k['id'])->where('source_text', $k['new'])
                        ->update(['source_text' => $k['old'], 'source_hash' => TranslationText::sourceHash($k['old']), 'updated_at' => now()]);
                }
                foreach ($report['values'] ?? [] as $v) {
                    DB::table('translation_values')->where('id', $v['id'])->where('text', $v['new'])
                        ->update(['text' => $v['old'], 'source_hash' => $v['old_source_hash'], 'updated_at' => now()]);
                }
                foreach ($report['text'] ?? [] as $t) {
                    DB::table($t['table'])->where('id', $t['id'])->whereRaw('BINARY `' . $t['column'] . '` = BINARY ?', [$t['new']])->update([$t['column'] => $t['old']]);
                }
            });
            $this->forgetCaches();

            return;
        }
    }

    /** @return array<string, list<string>> language => ICU's old names of PS in it (ICU 72's and this server's ICU), never our own name */
    private function oldNames(array $fixed): array
    {
        $old = [];
        foreach ($fixed as $locale => $ours) {
            $names = [self::ICU72[$locale] ?? null];
            if (extension_loaded('intl')) {
                $names[] = \Locale::getDisplayRegion('-PS', $locale);
            }
            $old[$locale] = array_values(array_unique(array_filter($names, fn ($n) => is_string($n) && $n !== '' && $n !== 'PS' && $n !== $ours)));
        }

        return $old;
    }

    private function isOld(string $value, array $oldNames): bool
    {
        return in_array(trim($value), $oldNames, true);
    }

    /** the translation page's copy of the PS names: the key's English source and each language's value, where it is ICU's old name */
    private function planTranslationPage(int $id, array $fixed, array $old, array &$report): void
    {
        if (! Schema::hasTable('translation_keys') || ! Schema::hasTable('translation_values')) {
            return;
        }
        $key = DB::table('translation_keys')->where('key_hash', ContentKeys::hash('countries', $id, 'translations'))->first(['id', 'source_text', 'source_hash']);
        if ($key === null) {
            return;
        }
        $newSourceHash = null;
        if ($this->isOld((string) $key->source_text, $old['en'])) {
            $report['keys'][] = ['id' => (int) $key->id, 'old' => (string) $key->source_text, 'new' => $fixed['en']];
            $newSourceHash = TranslationText::sourceHash($fixed['en']);
        }
        foreach (DB::table('translation_values')->where('key_id', $key->id)->get(['id', 'language_code', 'text', 'source_hash']) as $v) {
            $locale = (string) $v->language_code;
            if (isset($old[$locale], $fixed[$locale]) && $this->isOld((string) $v->text, $old[$locale])) {
                $report['values'][] = [
                    'id' => (int) $v->id, 'language' => $locale, 'old' => (string) $v->text, 'new' => TranslationText::normalize($fixed[$locale]),
                    'old_source_hash' => $v->source_hash, 'source_hash' => $newSourceHash,
                ];
            }
        }
    }

    /** the text columns that hold, whole, an old name in some language: they take our name in that language */
    private function planTextColumns(array $fixed, array $old, array &$report): void
    {
        $to = [];
        foreach ($old as $locale => $names) {
            foreach ($names as $name) {
                $to[$name] ??= $fixed[$locale];
            }
        }
        if ($to === []) {
            return;
        }
        foreach (self::TEXT_COLUMNS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column) || ! Schema::hasColumn($table, 'id')) {
                continue;
            }
            // BINARY: a whole, exact match, whatever the column's collation says is "the same"
            $names = array_keys($to);
            $rows = DB::table($table)->whereRaw('BINARY `' . $column . '` IN (' . implode(',', array_fill(0, count($names), 'BINARY ?')) . ')', $names)
                ->orderBy('id')->get(['id', $column]);
            foreach ($rows as $r) {
                $report['text'][] = ['table' => $table, 'column' => $column, 'id' => (int) $r->id, 'old' => (string) $r->{$column}, 'new' => $to[(string) $r->{$column}]];
            }
        }
    }

    /** the report is the only way back (down() reads it): when it cannot be written the migration fails before it changes a row */
    private function writeReport(array $report): void
    {
        $dir = storage_path(self::REPORT_DIR);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new RuntimeException("cannot create {$dir}: the old names of Palestine cannot be saved, nothing was changed");
        }
        $file = $dir . '/' . self::REPORT_PREFIX . date('YmdHis') . '.' . bin2hex(random_bytes(3)) . '.json';
        if (@file_put_contents($file, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false) {
            throw new RuntimeException("cannot write {$file}: the old names of Palestine cannot be saved, nothing was changed");
        }
    }

    private function forgetCaches(): void
    {
        foreach (['filter_countries_list', 'countries_with_supporters', 'header_all_countries', 'countries_hot_supporters_', 'countries_hot_supporters_0', 'countries.enabled.v1'] as $key) {
            Cache::forget($key);
        }
    }
};
