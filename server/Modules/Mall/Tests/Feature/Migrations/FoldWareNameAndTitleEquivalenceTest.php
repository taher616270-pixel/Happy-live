<?php

namespace Modules\Mall\Tests\Feature\Migrations;

use App\Models\Language;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The fold migration no longer calls application code (the translation models and helpers, the language registry). It must write exactly the rows it wrote
 * before: the migration as it was (the .txt fixture) and the one now run on the same products, and every row of the keys, the values, the wares and the backup is compared.
 * Includes the registry's rule that a deleted language does not count.
 */
class FoldWareNameAndTitleEquivalenceTest extends TestCase
{
    private const BACKUP = 'f_mall__wares_name_title_backup_20261108';

    private function load(string $which): object
    {
        if ($which === 'old') {
            $tmp = sys_get_temp_dir() . '/old_fold_' . uniqid() . '.php';
            copy(dirname(__DIR__, 2) . '/Fixtures/fold_ware_name_title_migration_before_inlining.txt', $tmp);
            $m = require $tmp;
            @unlink($tmp);
            return $m;
        }
        return require base_path('Modules/Mall/Database/Migrations/2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations.php');
    }

    private function setDefault(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    private function snapshot(array $ids): array
    {
        $keys = DB::table('translation_keys')->where('ref_table', 'wares')->whereIn('ref_id', $ids)->orderBy('key_hash')
            ->get(['kind', 'source', 'key_text', 'key_hash', 'ref_table', 'ref_id', 'ref_field', 'source_text', 'source_hash', 'feature_slug', 'status'])->map(fn ($r) => (array) $r)->all();
        $vals = DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.ref_table', 'wares')->whereIn('k.ref_id', $ids)->orderBy('k.key_hash')->orderBy('v.language_code')
            ->get(['k.key_hash', 'v.language_code', 'v.text', 'v.origin', 'v.reviewed', 'v.quarantined', 'v.source_hash'])->map(fn ($r) => (array) $r)->all();
        $wares = DB::table('wares')->whereIn('id', $ids)->orderBy('id')->get(['id', 'name', 'title', 'name_en', 'title_en'])->map(fn ($r) => (array) $r)->all();
        $backup = DB::table(self::BACKUP)->whereIn('id', $ids)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        return compact('keys', 'vals', 'wares', 'backup');
    }

    private function wipe(array $ids): void
    {
        DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'wares')->whereIn('ref_id', $ids)->pluck('id'))->delete();
        DB::table('translation_keys')->where('ref_table', 'wares')->whereIn('ref_id', $ids)->delete();
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
    }

    public function test_the_migration_writes_the_same_rows_as_before_for_every_default_language(): void
    {
        $languages = DB::table('languages')->get(['id', 'is_default', 'is_enabled', 'deleted_at']);
        foreach (['name_en', 'title_en'] as $c) {
            if (! Schema::hasColumn('wares', $c)) {
                DB::statement("ALTER TABLE `wares` ADD COLUMN `{$c}` varchar(255) NULL");
            }
        }
        $rows = [
            ['name' => "ar\r\nname", 'name_en' => "  Name\r\nA ", 'title' => "t\rx", 'title_en' => "Cafe\u{0301}"],
            ['name' => 'only ar', 'name_en' => '', 'title' => '', 'title_en' => null],
            ['name' => 'ن', 'name_en' => "A\u{030A}ngstro\u{0308}m", 'title' => 'ع', 'title_en' => '   '],
            ['name' => '', 'name_en' => 'English only', 'title' => 'ar t', 'title_en' => 'Eng t'],
        ];
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) DB::table('wares')->insertGetId($row + ['enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        $orig = DB::table('wares')->whereIn('id', $ids)->orderBy('id')->get(['id', 'name', 'title', 'name_en', 'title_en'])->all();

        try {
            $checked = 0;
            $scenarios = [
                'ar is the default' => fn () => $this->setDefault('ar'),
                'en is the default' => fn () => $this->setDefault('en'),
                // the registry does not see a deleted language: ar is deleted, en is live and nobody is the default, so the answer is en
                'ar is deleted, en is live without a default' => function () {
                    DB::table('languages')->update(['is_default' => 0, 'is_enabled' => 1, 'deleted_at' => null]);
                    DB::table('languages')->where('code', 'ar')->update(['is_default' => 1, 'deleted_at' => now()]);
                    Language::flushRegistry();
                },
            ];
            foreach ($scenarios as $name => $arrange) {
                $arrange();
                $snaps = [];
                foreach (['old', 'new'] as $which) {
                    $this->wipe($ids);
                    foreach ($orig as $o) {   // the same wares each time
                        DB::table('wares')->where('id', $o->id)->update(['name' => $o->name, 'title' => $o->title, 'name_en' => $o->name_en, 'title_en' => $o->title_en]);
                    }
                    $this->load($which)->up();
                    $snaps[$which] = $this->snapshot($ids);
                    $checked += count($snaps[$which]['keys']) + count($snaps[$which]['vals']);
                }
                $this->assertNotEmpty($snaps['old']['vals'], "{$name}: the old run wrote values");
                $this->assertSame($snaps['old'], $snaps['new'], "{$name}: old and new rows are the same");
            }
            $this->assertGreaterThan(40, $checked);
        } finally {
            $this->wipe($ids);
            DB::table('wares')->whereIn('id', $ids)->delete();
            // the columns are gone from the installed store (drop_the_ware_name_and_title_twin_columns): this test only borrowed them
            DB::statement('ALTER TABLE `wares` DROP COLUMN `name_en`, DROP COLUMN `title_en`');
            foreach ($languages as $l) {
                DB::table('languages')->where('id', $l->id)->update(['is_default' => $l->is_default, 'is_enabled' => $l->is_enabled, 'deleted_at' => $l->deleted_at]);
            }
            Language::flushRegistry();
        }
    }
}
