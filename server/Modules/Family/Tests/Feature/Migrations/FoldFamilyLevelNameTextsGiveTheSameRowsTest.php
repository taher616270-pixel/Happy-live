<?php

namespace Modules\Family\Tests\Feature\Migrations;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Family\Tests\Support\OldLevelNameTwinColumn;
use Tests\TestCase;

/**
 * Two texts of the fold migration are run on the same seeded data and must give the very same rows (keys, values,
 * levels, backup): the published one, and the fixture beside this test, which calls application code.
 */
class FoldFamilyLevelNameTextsGiveTheSameRowsTest extends TestCase
{
    use OldLevelNameTwinColumn;

    private const BACKUP = 'f_families__level_names_backup_20261108';

    private const IDS = [9001, 9002, 9003, 9004, 9005, 9006, 9007, 9008];

    protected function setUp(): void
    {
        parent::setUp();
        $this->addTheTwinColumn();
    }

    protected function tearDown(): void
    {
        $this->removeTheTwinColumn();
        parent::tearDown();
    }

    private function load(string $path): object
    {
        $copy = storage_path('framework/testing/fold_family_' . bin2hex(random_bytes(4)) . '.php');
        @mkdir(dirname($copy), 0777, true);
        copy($path, $copy);
        try {
            return require $copy;
        } finally {
            @unlink($copy);
        }
    }

    /** scenario: ar (default), en (default), ar-deleted (English live with no default), no-table (no languages table) */
    private function snapshot(string $migrationPath, string $scenario): array
    {
        $renamed = false;
        DB::beginTransaction();
        try {
            foreach (['en', 'ar'] as $code) {
                if (! DB::table('languages')->where('code', $code)->exists()) {
                    DB::table('languages')->insert(['code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            DB::table('languages')->update(['is_default' => 0, 'deleted_at' => null]);
            if ($scenario === 'ar-deleted') {
                // Arabic and every other language are deleted, English is live and has no default: a deleted language is never the default
                DB::table('languages')->where('code', '!=', 'en')->update(['deleted_at' => now()]);
                // English comes LAST in the table, so a query that forgets the deleted rows meets a deleted language first
                DB::table('languages')->where('code', 'en')->delete();
                DB::table('languages')->insert(['code' => 'en', 'name' => 'en', 'native_name' => 'en', 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('languages')->where('code', $scenario === 'en' ? 'en' : 'ar')->update(['is_default' => 1]);
            }
            Language::flushRegistry();

            DB::table('family_levels')->whereIn('id', self::IDS)->delete();
            $make = fn (int $id, string $name, ?string $english) => DB::table('family_levels')->insert([
                'id' => $id, 'name' => $name, 'name_en' => $english, 'exp' => 1000 + $id, 'members' => 20, 'admins' => 2, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $make(9001, 'اسم', 'Level A');
            $make(9002, 'اسم ب', '');
            $make(9003, 'اسم ج', 'Level C ');
            $make(9004, 'اسم د', "Lev\r\nD");
            $make(9005, 'اسم هـ', 'Level E');
            $make(9006, '', 'Level F');
            $make(9007, "Cafe\u{0301} ar", "Cafe\u{0301} NFD");
            $make(9008, 'اسم ح', "  A\u{030A}ngstro\u{0308}m  ");
            // a key that exists with another source and is retired, plus a value written by hand
            $key = ContentKeys::ensure('family_levels', 9005, 'name', 'stale source');
            DB::table('translation_keys')->where('id', $key->id)->update(['status' => 2]);
            DB::table('translation_values')->insert(['key_id' => $key->id, 'language_code' => 'en', 'text' => 'Owner', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now()]);
            if (Schema::hasTable(self::BACKUP)) {
                DB::table(self::BACKUP)->whereIn('id', self::IDS)->delete();
            }

            $migration = $this->load($migrationPath);
            if ($scenario === 'no-table') {
                DB::commit();   // a rename cannot be rolled back; the rows are removed again below
                Schema::rename('languages', 'languages_tmp_fold_family');
                $renamed = true;
                Language::flushRegistry();
                DB::beginTransaction();
            }
            $migration->up();
            $migration->up();

            $keyIds = DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', self::IDS)->pluck('ref_id', 'id');
            $normal = fn ($row, array $drop) => collect((array) $row)->except($drop);

            return [
                'keys' => DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', self::IDS)->orderBy('ref_id')->get()
                    ->map(fn ($r) => $normal($r, ['id', 'created_at', 'updated_at'])->all())->all(),
                'values' => DB::table('translation_values')->whereIn('key_id', $keyIds->keys())->orderBy('key_id')->orderBy('language_code')->get()
                    ->map(fn ($r) => $normal($r, ['id', 'key_id', 'created_at', 'updated_at'])->put('ref', $keyIds[$r->key_id])->all())->all(),
                'levels' => DB::table('family_levels')->whereIn('id', self::IDS)->orderBy('id')->get(['id', 'name', 'name_en'])->map(fn ($r) => (array) $r)->all(),
                'backup' => DB::table(self::BACKUP)->whereIn('id', self::IDS)->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(),
            ];
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($renamed) {
                Schema::rename('languages_tmp_fold_family', 'languages');
                DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', self::IDS)->pluck('id'))->delete();
                DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', self::IDS)->delete();
                DB::table('family_levels')->whereIn('id', self::IDS)->delete();
                DB::table(self::BACKUP)->whereIn('id', self::IDS)->delete();
            }
            Language::flushRegistry();
        }
    }

    /** @return array<string, array{string}> */
    public static function scenarios(): array
    {
        return [
            'arabic is the default' => ['ar'],
            'english is the default' => ['en'],
            'arabic is deleted, english is live with no default' => ['ar-deleted'],
            'the languages table is not there' => ['no-table'],
        ];
    }

    /** @dataProvider scenarios */
    public function test_the_migration_writes_the_same_rows_as_before_the_edit(string $scenario): void
    {
        $before = $this->snapshot(__DIR__ . '/../../Fixtures/fold_the_family_level_name_copies_into_translations.with-app-code.txt', $scenario);
        $after = $this->snapshot(base_path('Modules/Family/Database/Migrations/2026_11_08_200000_fold_the_family_level_name_copies_into_translations.php'), $scenario);

        $this->assertNotEmpty($before['values']);
        $this->assertSame($before, $after);

        if ($scenario === 'ar-deleted') {
            $this->assertSame('Level A', $after['levels'][0]['name'], 'English is the default once Arabic is deleted: the column takes the English text');
        }
    }
}
