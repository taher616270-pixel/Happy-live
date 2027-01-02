<?php

namespace Modules\Family\Tests\Feature\Migrations;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Family\Tests\Support\OldLevelNameTwinColumn;
use Tests\TestCase;

/**
 * family_levels.name_en is dropped by a later migration; the fold migration: every English text is first copied whole to a backup, becomes a translation value (language en),
 * and the copy is compared. The tests build the old shape (rows with an English twin).
 */
class FoldFamilyLevelNameCopiesTest extends TestCase
{
    use OldLevelNameTwinColumn;

    private const NAME = '2026_11_08_200000_fold_the_family_level_name_copies_into_translations';

    private const BACKUP = 'f_families__level_names_backup_20261108';

    /** @var list<int> */
    private array $made = [];

    private ?string $defaultBefore = null;

    /** @var list<string> */
    private array $addedLanguages = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->addTheTwinColumn();
        // a test database may have no languages yet: the two this test needs are added (and taken away again) by the test itself
        foreach (['en', 'ar'] as $code) {
            if (! DB::table('languages')->where('code', $code)->exists()) {
                DB::table('languages')->insert([
                    'code' => $code, 'name' => $code, 'native_name' => $code, 'direction' => 'LTR',
                    'is_enabled' => 1, 'is_default' => 0, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->addedLanguages[] = $code;
            }
        }
        Language::flushRegistry();
        $this->defaultBefore = Language::defaultCode();
    }

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', $this->made)->pluck('id'))->delete();
            DB::table('translation_keys')->where('ref_table', 'family_levels')->whereIn('ref_id', $this->made)->delete();
            DB::table('family_levels')->whereIn('id', $this->made)->delete();
        }
        $this->clearBackup();
        if ($this->defaultBefore !== null && $this->addedLanguages === []) {
            $this->setDefault($this->defaultBefore);
        }
        if ($this->addedLanguages !== []) {
            DB::table('languages')->whereIn('code', $this->addedLanguages)->delete();
            Language::flushRegistry();
        }
        $this->removeTheTwinColumn();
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
        return require base_path('Modules/Family/Database/Migrations/' . self::NAME . '.php');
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
        $ids = [];
        foreach ($rows as $row) {
            $ids[] = $this->made[] = (int) DB::table('family_levels')->insertGetId($row + [
                'exp' => random_int(100000, 999999), 'members' => 20, 'admins' => 2, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    private function value(int $id, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('family_levels', $id, 'name'))->where('v.language_code', $language)->value('v.text');
    }

    public function test_with_arabic_as_the_default_the_english_twin_becomes_an_english_translation_and_the_column_stays(): void
    {
        $this->setDefault('ar');
        [$a, $b] = $this->oldDatabase([
            ['name' => 'ar name', 'name_en' => 'Level A'],
            ['name' => 'ar name b', 'name_en' => ''],
        ]);

        $this->migration()->up();

        $this->assertSame('Level A', $this->value($a, 'en'));
        $this->assertNull($this->value($b, 'en'));
        $this->assertSame('ar name', DB::table('family_levels')->where('id', $a)->value('name'), 'the column keeps the default language text');
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->where('name_en', 'Level A')->count(), 'the whole row is copied first');
        $this->assertTrue(Schema::hasColumn('family_levels', 'name_en'), 'the twin column stays for the readers that still use it');
    }

    public function test_with_english_as_the_default_the_column_takes_the_english_and_the_old_text_becomes_the_arabic_translation(): void
    {
        $this->setDefault('en');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Level A']]);

        $this->migration()->up();

        $this->assertSame('Level A', DB::table('family_levels')->where('id', $a)->value('name'));
        $this->assertSame('ar name', $this->value($a, 'ar'));
    }

    public function test_a_twin_text_that_is_not_unicode_normalised_is_stored_composed_with_line_breaks_unified(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => "  Cafe\u{0301}\r\nBar  "]]);

        $this->migration()->up();

        $this->assertSame("Caf\u{00E9}\nBar", $this->value($a, 'en'));
    }

    public function test_without_the_languages_table_the_default_is_the_app_locale_as_the_language_registry_always_answered(): void
    {
        config(['app.locale' => 'en']);
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Level A']]);

        Schema::rename('languages', 'languages_tmp_family_fold');
        try {
            Language::flushRegistry();
            $this->migration()->up();
        } finally {
            Schema::rename('languages_tmp_family_fold', 'languages');
            Language::flushRegistry();
        }

        // the default is English (app.locale), so the column takes the English text; no language row is there to hold a value
        $this->assertSame('Level A', DB::table('family_levels')->where('id', $a)->value('name'));
        $this->assertNull($this->value($a, 'ar'));
    }

    public function test_a_translation_the_owner_already_wrote_is_kept_and_a_second_run_changes_nothing(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Level A']]);
        $key = ContentKeys::ensure('family_levels', $a, 'name', 'ar name');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'Owner wrote this', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('Owner wrote this', $this->value($a, 'en'));
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->count());
    }

    public function test_an_english_translation_corrected_on_the_screen_writes_no_old_column(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Old']]);
        $key = ContentKeys::ensure('family_levels', $a, 'name', 'ar name');

        \App\Support\I18n\TranslatableRegistry::writeThrough($key, 'en', 'New English');

        $this->assertSame('Old', DB::table('family_levels')->where('id', $a)->value('name_en'), 'the mirror writer is gone');
    }

    public function test_a_second_run_never_writes_over_a_name_the_admin_edited_in_between(): void
    {
        foreach (['en', 'ar'] as $default) {
            $this->setDefault($default);
            [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Level A']]);

            $this->migration()->up();
            DB::table('family_levels')->where('id', $a)->update(['name' => 'edited by the admin']);
            $this->migration()->up();

            $this->assertSame('edited by the admin', DB::table('family_levels')->where('id', $a)->value('name'), "the name the admin typed survives a second run (default {$default})");
        }
    }
}
