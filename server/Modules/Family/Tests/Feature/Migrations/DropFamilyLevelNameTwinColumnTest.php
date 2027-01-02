<?php

namespace Modules\Family\Tests\Feature\Migrations;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Family\Tests\Support\OldLevelNameTwinColumn;
use Tests\TestCase;

/** the twin column goes only when every English text in it is already a translation value; a second run changes nothing */
class DropFamilyLevelNameTwinColumnTest extends TestCase
{
    use OldLevelNameTwinColumn;

    private const FOLD = '2026_11_08_200000_fold_the_family_level_name_copies_into_translations';

    private const DROP = '2026_11_16_100000_drop_the_family_level_name_en_twin_column';

    private const BACKUP = 'f_families__level_names_twin_backup_20261116';

    private const CONFLICTS = 'f_families__level_names_twin_conflicts_20261116';

    /** @var list<int> */
    private array $made = [];

    private ?string $defaultBefore = null;

    private bool $languageAdded = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->addTheTwinColumn();
        foreach (['en', 'ar'] as $code) {
            if (! DB::table('languages')->where('code', $code)->exists()) {
                DB::table('languages')->insert(['code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => 'LTR', 'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now()]);
                $this->languageAdded = true;
            }
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', 'ar')->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', $this->made)->pluck('id'))->delete();
            DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', $this->made)->delete();
            DB::table('family_levels')->whereIn('id', $this->made)->delete();
        }
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
        if (Schema::hasTable(self::CONFLICTS)) {
            DB::table(self::CONFLICTS)->delete();
        }
        if (Schema::hasTable('f_families__level_names_backup_20261108')) {
            DB::table('f_families__level_names_backup_20261108')->delete();
        }
        $this->removeTheTwinColumn();
        parent::tearDown();
    }

    private function run_(string $name): void
    {
        (require base_path('Modules/Family/Database/Migrations/' . $name . '.php'))->up();
    }

    private function level(string $name, ?string $english): int
    {
        return $this->made[] = (int) DB::table('family_levels')->insertGetId([
            'name' => $name, 'name_en' => $english, 'exp' => random_int(100000, 999999), 'members' => 20, 'admins' => 2, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_after_the_fold_the_column_is_dropped_and_the_english_text_is_still_a_translation(): void
    {
        $a = $this->level('ar a', 'Level A');
        $this->level('ar b', null);
        $this->run_(self::FOLD);

        $this->run_(self::DROP);

        $this->assertFalse(Schema::hasColumn('family_levels', 'name_en'));
        $this->assertSame('Level A', DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('family_levels', $a, 'name'))->where('v.language_code', 'en')->value('v.text'));

        $this->run_(self::DROP);   // second run: no column, nothing happens
        $this->assertFalse(Schema::hasColumn('family_levels', 'name_en'));
        $this->assertSame(2, DB::table('family_levels')->whereIn('id', $this->made)->count());
    }

    private function enValue(int $id): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('family_levels', $id, 'name'))->where('v.language_code', 'en')->value('v.text');
    }

    private function valueOf(int $id, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('family_levels', $id, 'name'))->where('v.language_code', $language)->value('v.text');
    }

    private function setDefault(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    private function backupRow(int $id): ?object
    {
        return DB::table(self::BACKUP)->where('id', $id)->first();
    }

    /** an English text the fold never reached is moved into the translation system by the drop itself, and the whole row is in the backup first */
    public function test_an_english_text_with_no_translation_is_moved_and_backed_up_then_the_column_goes(): void
    {
        $id = $this->level('ar a', 'Never folded');

        $this->run_(self::DROP);

        $this->assertFalse(Schema::hasColumn('family_levels', 'name_en'));
        $this->assertSame('Never folded', $this->enValue($id));
        $this->assertSame('ar a', DB::table('family_levels')->where('id', $id)->value('name'));
        $this->assertSame(['ar a', 'Never folded'], [$this->backupRow($id)->name, $this->backupRow($id)->name_en]);
    }

    /**
     * default language English, with no fold: name='ar x', name_en='X'. The column wins, the old name becomes the ar
     * value, nothing is lost
     */
    public function test_when_the_default_is_english_a_different_column_text_wins_and_the_old_name_becomes_the_ar_value(): void
    {
        $this->setDefault('en');
        $id = $this->level('ar x', 'X');

        $this->run_(self::DROP);

        $this->assertFalse(Schema::hasColumn('family_levels', 'name_en'));
        $this->assertSame('X', DB::table('family_levels')->where('id', $id)->value('name'));
        $this->assertSame('ar x', $this->valueOf($id, 'ar'));
        $this->assertSame(['ar x', 'X'], [$this->backupRow($id)->name, $this->backupRow($id)->name_en]);
    }

    public function test_when_the_default_is_english_and_both_columns_agree_nothing_is_written(): void
    {
        $this->setDefault('en');
        $id = $this->level('Same', 'Same');

        $this->run_(self::DROP);

        $this->assertFalse(Schema::hasColumn('family_levels', 'name_en'));
        $this->assertSame('Same', DB::table('family_levels')->where('id', $id)->value('name'));
        $this->assertNull($this->valueOf($id, 'ar'));
        $this->assertNull($this->enValue($id));
        $this->assertSame('Same', $this->backupRow($id)->name_en);
    }

    /** a value in ANOTHER language with the same text is not the English value */
    public function test_a_value_in_another_language_does_not_count_as_the_english_one(): void
    {
        $id = $this->level('ar z', 'Z');
        $this->run_(self::FOLD);
        DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'family_levels')->where('ref_id', $id)->pluck('id'))->where('language_code', 'en')->delete();
        $key = DB::table('translation_keys')->where('ref_table', 'family_levels')->where('ref_id', $id)->value('id');
        DB::table('translation_values')->insert(['key_id' => $key, 'language_code' => 'ar', 'text' => 'Z', 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => '', 'created_at' => now(), 'updated_at' => now()]);

        $this->run_(self::DROP);

        $this->assertSame('Z', $this->enValue($id));
    }

    /** the column's text wins over an en value that differs; the value that was there is kept in the conflicts table first */
    public function test_an_existing_english_value_that_differs_is_replaced_and_the_old_value_is_kept_in_the_conflicts_table(): void
    {
        $id = $this->level('ar k', 'Old twin');
        $this->run_(self::FOLD);
        DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'family_levels')->where('ref_id', $id)->pluck('id'))->where('language_code', 'en')->update(['text' => 'Edited later']);

        $this->run_(self::DROP);

        $this->assertSame('Old twin', $this->enValue($id));
        $this->assertSame('Edited later', DB::table(self::CONFLICTS)->where('id', $id)->value('en_value_before'));
        $this->assertSame('Old twin', $this->backupRow($id)->name_en);
    }

    public function test_an_equal_english_value_makes_no_conflict_row(): void
    {
        $id = $this->level('ar e', 'Same text');
        $this->run_(self::FOLD);

        $this->run_(self::DROP);

        $this->assertSame('Same text', $this->enValue($id));
        $this->assertTrue(! Schema::hasTable(self::CONFLICTS) || DB::table(self::CONFLICTS)->where('id', $id)->doesntExist());
    }

    /** no English language on the server: the text is backed up, the column goes, and the migration is done (nothing to run again) */
    public function test_with_no_english_language_the_text_is_backed_up_and_the_column_goes(): void
    {
        $id = $this->level('ar n', 'Nowhere to go');
        DB::table('languages')->where('code', 'en')->update(['is_enabled' => 0]);
        DB::table('languages')->where('code', 'en')->delete();
        Language::flushRegistry();
        $this->languageAdded = true;

        $this->run_(self::DROP);

        $this->assertFalse(Schema::hasColumn('family_levels', 'name_en'));
        $this->assertNull($this->enValue($id));
        $this->assertSame('Nowhere to go', $this->backupRow($id)->name_en);
    }

    public function test_down_puts_the_empty_column_back(): void
    {
        $this->run_(self::DROP);
        $this->assertFalse(Schema::hasColumn('family_levels', 'name_en'));

        (require base_path('Modules/Family/Database/Migrations/' . self::DROP . '.php'))->down();

        $this->assertTrue(Schema::hasColumn('family_levels', 'name_en'));
    }
}
