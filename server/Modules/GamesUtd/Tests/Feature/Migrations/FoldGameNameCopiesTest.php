<?php

namespace Modules\GamesUtd\Tests\Feature\Migrations;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * all_games.name_en stays as a legacy mirror: every English text is copied to a backup, becomes a translation value
 * (language en), and the copy is compared. The tests build the old shape.
 */
class FoldGameNameCopiesTest extends TestCase
{
    private const NAME = '2026_11_08_120000_fold_the_game_name_copies_into_translations';

    private const BACKUP = 'f_games__names_backup_20261108';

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
            DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'all_games')->whereIn('ref_id', $this->made)->pluck('id'))->delete();
            DB::table('translation_keys')->where('ref_table', 'all_games')->whereIn('ref_id', $this->made)->delete();
            DB::table('all_games')->whereIn('id', $this->made)->delete();
        }
        $this->clearBackup();
        if ($this->defaultBefore !== null) {
            $this->setDefault($this->defaultBefore);
        }
        parent::tearDown();
    }

    /** The migration made this table: it is emptied, never dropped. */
    private function clearBackup(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
    }

    private function migration(): object
    {
        return require base_path('Modules/GamesUtd/Database/Migrations/' . self::NAME . '.php');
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
            $ids[] = $this->made[] = (int) DB::table('all_games')->insertGetId($row + [
                'custom_id' => 'fold-' . uniqid(), 'type' => 3, 'is_enable' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    private function value(int $id, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('all_games', $id, 'name'))->where('v.language_code', $language)->value('v.text');
    }

    public function test_with_arabic_as_the_default_the_english_twin_becomes_an_english_translation_and_the_column_stays(): void
    {
        $this->setDefault('ar');
        [$a, $b] = $this->oldDatabase([
            ['name' => 'ar name', 'name_en' => 'Game A'],
            ['name' => 'ar name b', 'name_en' => ''],
        ]);

        $this->migration()->up();

        $this->assertSame('Game A', $this->value($a, 'en'));
        $this->assertNull($this->value($b, 'en'));
        $this->assertSame('ar name', DB::table('all_games')->where('id', $a)->value('name'), 'the column keeps the default language text');
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->where('name_en', 'Game A')->count(), 'the whole row is copied first');
        $this->assertTrue(Schema::hasColumn('all_games', 'name_en'), 'the twin column stays for the readers that still use it');
    }

    public function test_with_english_as_the_default_the_column_takes_the_english_and_the_old_text_becomes_the_arabic_translation(): void
    {
        $this->setDefault('en');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Game A']]);

        $this->migration()->up();

        $this->assertSame('Game A', DB::table('all_games')->where('id', $a)->value('name'));
        $this->assertSame('ar name', $this->value($a, 'ar'));
    }

    public function test_a_translation_the_owner_already_wrote_is_kept_and_a_second_run_changes_nothing(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Game A']]);
        $key = ContentKeys::ensure('all_games', $a, 'name', 'ar name');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'Owner wrote this', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();
        $this->migration()->up();

        $this->assertSame('Owner wrote this', $this->value($a, 'en'));
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->count());
    }

    public function test_an_english_translation_corrected_on_the_screen_is_written_to_the_old_column_too(): void
    {
        $this->setDefault('ar');
        [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Old']]);
        $key = ContentKeys::ensure('all_games', $a, 'name', 'ar name');

        \App\Support\I18n\TranslatableRegistry::writeThrough($key, 'en', 'New English');
        \App\Support\I18n\TranslatableRegistry::writeThrough($key, 'ar', 'not the English column');

        $this->assertSame('New English', DB::table('all_games')->where('id', $a)->value('name_en'));
    }

    public function test_a_second_run_never_writes_over_a_name_the_admin_edited_in_between(): void
    {
        foreach (['en', 'ar'] as $default) {
            $this->setDefault($default);
            [$a] = $this->oldDatabase([['name' => 'ar name', 'name_en' => 'Game A']]);

            $this->migration()->up();
            DB::table('all_games')->where('id', $a)->update(['name' => 'edited by the admin']);
            $this->migration()->up();

            $this->assertSame('edited by the admin', DB::table('all_games')->where('id', $a)->value('name'), "the name the admin typed survives a second run (default {$default})");
        }
    }
}
