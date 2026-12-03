<?php

namespace Modules\Mall\Tests\Feature\Migrations;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * wares.name_en / title_en go: every English text is first copied whole to a backup, becomes a translation value (language en), the copy is
 * compared, and only then the columns are dropped. The tests build the old shape (twin columns with texts on real rows).
 */
class FoldWareNameAndTitleCopiesTest extends TestCase
{
    private const NAME = '2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations';

    private const BACKUP = 'f_mall__wares_name_title_backup_20261108';

    /** @var list<int> */
    private array $made = [];

    private ?string $defaultBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->defaultBefore = Language::defaultCode();
    }

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'wares')->whereIn('ref_id', $this->made)->pluck('id'))->delete();
            DB::table('translation_keys')->where('ref_table', 'wares')->whereIn('ref_id', $this->made)->delete();
            DB::table('wares')->whereIn('id', $this->made)->delete();
        }
        $this->clearBackup();
        // the columns are gone from the installed store (drop_the_ware_name_and_title_twin_columns): this test only borrows them
        foreach (['name_en', 'title_en'] as $column) {
            if (Schema::hasColumn('wares', $column)) {
                DB::statement("ALTER TABLE `wares` DROP COLUMN `{$column}`");
            }
        }
        if ($this->defaultBefore !== null) {
            $this->setDefault($this->defaultBefore);
        }
        parent::tearDown();
    }

    /** the table is part of the installed store (the migration made it): emptied, never dropped */
    private function clearBackup(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
    }

    private function migration(): object
    {
        return require base_path('Modules/Mall/Database/Migrations/' . self::NAME . '.php');
    }

    private function setDefault(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    /** @return list<int> */
    private function oldDatabase(array $rows): array
    {
        $this->clearBackup();
        foreach (['name_en', 'title_en'] as $column) {
            if (! Schema::hasColumn('wares', $column)) {
                DB::statement("ALTER TABLE `wares` ADD COLUMN `{$column}` varchar(255) NULL");
            }
        }
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = $this->made[] = (int) DB::table('wares')->insertGetId($row + [
                'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 7, 'num' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    private function value(int $id, string $field, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('wares', $id, $field))->where('v.language_code', $language)->value('v.text');
    }

    public function test_with_arabic_as_the_default_the_english_twins_become_english_translations_and_the_columns_stay(): void
    {
        $this->setDefault('ar');
        [$a, $b] = $this->oldDatabase([
            ['name' => 'ar name', 'name_en' => 'Name A', 'title' => 'ar title', 'title_en' => 'Title A'],
            ['name' => 'ar name b', 'name_en' => '', 'title' => '', 'title_en' => null],
        ]);

        $this->migration()->up();

        $this->assertSame('Name A', $this->value($a, 'name', 'en'));
        $this->assertSame('Title A', $this->value($a, 'title', 'en'));
        $this->assertNull($this->value($b, 'name', 'en'));
        $this->assertSame('ar name', DB::table('wares')->where('id', $a)->value('name'), 'the column keeps the default language text');
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->where('name_en', 'Name A')->where('title_en', 'Title A')->count());
        $this->assertTrue(Schema::hasColumn('wares', 'name_en'), 'this migration only folds: the drop is the next migration');
        $this->assertTrue(Schema::hasColumn('wares', 'title_en'));
    }

    public function test_with_english_as_the_default_the_column_takes_the_english_and_the_old_text_becomes_the_arabic_translation(): void
    {
        $this->setDefault('en');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Name A', 'title' => 'ar title', 'title_en' => 'Title A']]);

        $this->migration()->up();

        $this->assertSame('Name A', DB::table('wares')->where('id', $a)->value('name'));
        $this->assertSame('ar name', $this->value($a, 'name', 'ar'));
        $this->assertSame('ar title', $this->value($a, 'title', 'ar'));
        $this->assertTrue(Schema::hasColumn('wares', 'name_en'), 'this migration only folds: the drop is the next migration');
    }

    public function test_the_values_it_writes_carry_the_manual_origin_and_are_reviewed(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Name A', 'title' => 'ar title', 'title_en' => 'Title A']]);

        $this->migration()->up();

        $rows = DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->whereIn('k.key_hash', [ContentKeys::hash('wares', $a, 'name'), ContentKeys::hash('wares', $a, 'title')])
            ->where('v.language_code', 'en')->get(['v.origin', 'v.reviewed', 'v.quarantined']);
        $this->assertCount(2, $rows);
        foreach ($rows as $row) {
            $this->assertSame(\App\Models\I18n\TranslationValue::ORIGIN_MANUAL, (int) $row->origin, 'the migration writes the number out: it must still be the manual origin');
            $this->assertSame(2, (int) $row->origin);
            $this->assertSame([1, 0], [(int) $row->reviewed, (int) $row->quarantined]);
        }
    }

    public function test_the_key_and_the_value_rows_are_the_ones_the_applications_own_key_code_makes(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => "ar\r\nname", 'name_en' => "  Name\r\nA ", 'title' => 'ar title', 'title_en' => 'Title A']]);

        $this->migration()->up();

        foreach (['name' => "ar\r\nname", 'title' => 'ar title'] as $field => $source) {
            $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('wares', $a, $field))->first();
            $this->assertNotNull($key, "the key of {$field}");
            $this->assertSame(ContentKeys::keyText('wares', $a, $field), $key->key_text);
            $this->assertSame([2, 4, 1], [(int) $key->kind, (int) $key->source, (int) $key->status]);
            $this->assertSame(['wares', $a, $field], [$key->ref_table, (int) $key->ref_id, $key->ref_field]);
            $this->assertSame(\App\Support\I18n\TranslationText::sourceHash($key->source_text), $key->source_hash);
            $value = DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'en')->first();
            $this->assertSame($key->source_hash, $value->source_hash);
        }
        $this->assertSame("Name\nA", $this->value($a, 'name', 'en'), 'the text is normalised: line ends, trimmed');
    }

    public function test_a_translation_the_owner_already_wrote_is_kept_and_a_second_run_changes_nothing(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Name A', 'title' => '', 'title_en' => '']]);
        $key = ContentKeys::ensure('wares', $a, 'name', 'ar name');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'Owner wrote this', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('Owner wrote this', $this->value($a, 'name', 'en'));
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->count());
    }

    /** the owner's rule: a second run reads the rows as they are NOW and never puts back what the backup (or the first run) held */
    public function test_with_arabic_as_the_default_what_an_admin_changed_between_two_runs_stays(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Name A', 'title' => '', 'title_en' => 'Title A']]);

        $this->migration()->up();

        $ware = \Modules\Mall\Models\Ware::findOrFail($a);
        $ware->update(['name' => 'Admin renamed', 'title' => 'Admin title']);
        $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('wares', $a, 'name'))->first();
        DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'en')->update(['text' => 'Admin EN']);

        $this->migration()->up();

        $this->assertSame('Admin renamed', DB::table('wares')->where('id', $a)->value('name'));
        $this->assertSame('Admin title', DB::table('wares')->where('id', $a)->value('title'));
        $this->assertSame('Admin renamed', DB::table('translation_keys')->where('id', $key->id)->value('source_text'), 'the source of the key is not put back');
        $this->assertSame('Admin EN', $this->value($a, 'name', 'en'));
        $this->assertSame('Admin title', DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('wares', $a, 'title'))->value('source_text'));
    }

    public function test_with_english_as_the_default_what_an_admin_changed_between_two_runs_stays(): void
    {
        $this->setDefault('en');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Name A', 'title' => 'ar title', 'title_en' => 'Title A']]);

        $this->migration()->up();
        $this->assertSame('Name A', DB::table('wares')->where('id', $a)->value('name'), 'control: the first run put the English in the column');

        \Modules\Mall\Models\Ware::findOrFail($a)->update(['name' => 'Admin renamed', 'title' => 'Admin title']);
        $key = DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('wares', $a, 'name'))->first();
        DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'ar')->update(['text' => 'ar by admin']);

        $this->migration()->up();

        $this->assertSame('Admin renamed', DB::table('wares')->where('id', $a)->value('name'));
        $this->assertSame('Admin title', DB::table('wares')->where('id', $a)->value('title'));
        $this->assertSame('Admin renamed', DB::table('translation_keys')->where('id', $key->id)->value('source_text'));
        $this->assertSame('ar by admin', $this->value($a, 'name', 'ar'));
        $this->assertSame('Admin title', DB::table('translation_keys')->where('kind', 2)->where('key_hash', ContentKeys::hash('wares', $a, 'title'))->value('source_text'));
    }

    public function test_a_database_without_the_columns_is_left_alone(): void
    {
        $this->oldDatabase([]);
        DB::statement('ALTER TABLE `wares` DROP COLUMN `name_en`, DROP COLUMN `title_en`');
        $this->clearBackup();

        $this->migration()->up();

        $this->assertSame(0, DB::table(self::BACKUP)->count(), "nothing to fold, nothing copied");
        DB::statement("ALTER TABLE `wares` ADD COLUMN `name_en` varchar(255) NULL, ADD COLUMN `title_en` varchar(255) NULL");
    }

    public function test_an_english_translation_corrected_on_the_screen_is_not_written_to_any_old_column(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Old', 'title' => 'ar title', 'title_en' => 'Old title']]);
        $key = ContentKeys::ensure('wares', $a, 'name', 'ar name');

        \App\Support\I18n\TranslatableRegistry::writeThrough($key, 'en', 'New English');

        $this->assertSame('Old', DB::table('wares')->where('id', $a)->value('name_en'), 'no mirror: the old column is not written any more');
    }
}
