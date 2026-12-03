<?php

namespace Modules\Mall\Tests\Feature\Migrations;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * wares.name_en / title_en go, but only after every English text in them is a translation value (and the whole row is in the backup).
 */
class DropWareNameAndTitleTwinColumnsTest extends TestCase
{
    private const BACKUP = 'f_mall__wares_name_title_backup_20261108';

    private const BACKUP2 = 'f_mall__wares_twin_columns_backup_20261113';

    private const NAME = '2026_11_13_100000_drop_the_ware_name_and_title_twin_columns';

    /** @var list<int> */
    private array $made = [];

    private ?string $defaultBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->defaultBefore = Language::defaultCode();
        Schema::dropIfExists(self::BACKUP2);
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', 'ar')->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    protected function tearDown(): void
    {
        if ($this->made !== []) {
            DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'wares')->whereIn('ref_id', $this->made)->pluck('id'))->delete();
            DB::table('translation_keys')->where('ref_table', 'wares')->whereIn('ref_id', $this->made)->delete();
            DB::table('wares')->whereIn('id', $this->made)->delete();
        }
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
        if (Schema::hasTable(self::BACKUP2)) {
            DB::table(self::BACKUP2)->delete();
        }
        foreach (['name_en', 'title_en'] as $column) {
            if (Schema::hasColumn('wares', $column)) {
                DB::statement("ALTER TABLE `wares` DROP COLUMN `{$column}`");
            }
        }
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $this->defaultBefore)->update(['is_default' => 1]);
        Language::flushRegistry();
        parent::tearDown();
    }

    private function migration(): object
    {
        return require base_path('Modules/Mall/Database/Migrations/' . self::NAME . '.php');
    }

    private function oldWare(array $row): int
    {
        foreach (['name_en', 'title_en'] as $column) {
            if (! Schema::hasColumn('wares', $column)) {
                DB::statement("ALTER TABLE `wares` ADD COLUMN `{$column}` varchar(255) NULL");
            }
        }

        return $this->made[] = (int) DB::table('wares')->insertGetId($row + [
            'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 1, 'expire' => 7, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function value(int $id, string $field, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('wares', $id, $field))->where('v.language_code', $language)->value('v.text');
    }

    public function test_the_english_texts_become_translations_and_the_columns_are_dropped(): void
    {
        $id = $this->oldWare(['name' => 'ar name', 'name_en' => 'Name A', 'title' => 'ar title', 'title_en' => 'Title A']);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('wares', 'name_en'));
        $this->assertFalse(Schema::hasColumn('wares', 'title_en'));
        $this->assertSame('Name A', $this->value($id, 'name', 'en'));
        $this->assertSame('Title A', $this->value($id, 'title', 'en'));
        $this->assertSame('ar name', DB::table('wares')->where('id', $id)->value('name'));
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $id)->where('name_en', 'Name A')->where('title_en', 'Title A')->count(), 'the whole row is kept in the backup');
    }

    public function test_when_the_column_and_the_translation_differ_the_column_wins_and_the_older_text_is_not_kept_only_in_the_translation(): void
    {
        $id = $this->oldWare(['name' => 'ar name', 'name_en' => 'Old column', 'title' => '', 'title_en' => '']);
        $key = ContentKeys::ensure('wares', $id, 'name', 'ar name');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'Written on the screen', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        // the mirror kept the column equal to every English edit made on the screen, so a column that differs was written after it
        $this->assertSame('Old column', $this->value($id, 'name', 'en'));
        $this->assertFalse(Schema::hasColumn('wares', 'name_en'));
    }

    public function test_an_english_text_typed_into_the_column_after_the_fold_is_not_lost(): void
    {
        $id = $this->oldWare(['name' => 'ar name', 'name_en' => 'Old English', 'title' => 't', 'title_en' => 'Old title']);
        (require base_path('Modules/Mall/Database/Migrations/2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations.php'))->up();
        $this->assertSame('Old English', $this->value($id, 'name', 'en'));
        DB::table('wares')->where('id', $id)->update(['name_en' => 'Edited English']);

        $this->migration()->up();

        $this->assertSame('Edited English', $this->value($id, 'name', 'en'));
        $this->assertSame('Old title', $this->value($id, 'title', 'en'));
        $this->assertSame('Edited English', DB::table(self::BACKUP2)->where('id', $id)->value('name_en'));
    }

    private function englishDefault(): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', 'en')->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    public function test_with_english_as_the_default_a_column_newer_than_the_twin_is_not_overwritten_and_both_are_kept(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $this->englishDefault();
        $id = $this->oldWare(['name' => 'Gold', 'name_en' => 'Gold', 'title' => 'Title', 'title_en' => 'Title']);
        (require base_path('Modules/Mall/Database/Migrations/2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations.php'))->up();
        DB::table('wares')->where('id', $id)->update(['name' => 'Gold NEWER', 'title' => 'Title NEWER']);

        $this->migration()->up();

        $this->assertSame('Gold NEWER', DB::table('wares')->where('id', $id)->value('name'), 'the column the admin edited after the fold wins');
        $this->assertSame('Title NEWER', DB::table('wares')->where('id', $id)->value('title'));
        $backup = DB::table(self::BACKUP2)->where('id', $id)->first();
        $this->assertSame(['Gold', 'Title', 'Gold NEWER', 'Title NEWER'], [$backup->name_en, $backup->title_en, $backup->name, $backup->title], 'the twin and the own columns are both in the backup');
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->atLeast()->once();
        $this->migration()->up();
        $this->assertSame('Gold NEWER', DB::table('wares')->where('id', $id)->value('name'));
    }

    public function test_with_english_as_the_default_a_twin_text_fills_an_empty_column_and_an_equal_one_is_left(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $this->englishDefault();
        $empty = $this->oldWare(['name' => '', 'name_en' => 'Filled', 'title' => 'T', 'title_en' => 'T ']);

        $this->migration()->up();

        $this->assertSame('Filled', DB::table('wares')->where('id', $empty)->value('name'));
        $this->assertSame('T', DB::table('wares')->where('id', $empty)->value('title'), 'an equal text (up to trimming) changes nothing');
        \Illuminate\Support\Facades\Log::shouldNotHaveReceived('warning');
        $this->assertFalse(Schema::hasColumn('wares', 'name_en'));
    }

    public function test_the_english_value_is_looked_up_in_english_only_a_text_in_a_third_language_is_not_touched(): void
    {
        $id = $this->oldWare(['name' => 'ar name', 'name_en' => 'Name A', 'title' => '', 'title_en' => '']);
        (require base_path('Modules/Mall/Database/Migrations/2026_11_08_100000_fold_the_ware_name_and_title_copies_into_translations.php'))->up();
        $key = ContentKeys::ensure('wares', $id, 'name', 'ar name');
        DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'en')->delete();
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'fr', 'text' => 'Nom FR', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->migration()->up();

        $this->assertSame('Nom FR', $this->value($id, 'name', 'fr'), 'the French text stays');
        $this->assertSame('Name A', $this->value($id, 'name', 'en'), 'the English text is its own value');
        $en = DB::table('translation_values')->where('key_id', $key->id)->where('language_code', 'en')->first();
        $this->assertSame([2, 1, 0], [(int) $en->origin, (int) $en->reviewed, (int) $en->quarantined]);
    }

    public function test_a_twin_of_only_blanks_is_no_text(): void
    {
        $id = $this->oldWare(['name' => 'ar name', 'name_en' => "	", 'title' => '', 'title_en' => '']);

        $this->migration()->up();

        $this->assertNull($this->value($id, 'name', 'en'), 'a blank twin makes no English value');
        $this->assertFalse(Schema::hasColumn('wares', 'name_en'));
    }

    public function test_a_backup_table_from_the_earlier_run_gets_the_own_columns_too(): void
    {
        Schema::create(self::BACKUP2, function ($table) {
            $table->unsignedBigInteger('id')->primary();
            $table->text('name_en')->nullable();
            $table->text('title_en')->nullable();
        });
        $id = $this->oldWare(['name' => 'ar name', 'name_en' => 'Name A', 'title' => 'ar title', 'title_en' => '']);
        DB::table(self::BACKUP2)->insert(['id' => $id, 'name_en' => 'Name A', 'title_en' => null]);

        $this->migration()->up();

        $row = DB::table(self::BACKUP2)->where('id', $id)->first();
        $this->assertSame(['Name A', 'ar name', 'ar title'], [$row->name_en, $row->name, $row->title], 'the row that was already there is completed');
    }

    public function test_without_an_english_language_the_text_stays_in_the_backup_and_the_columns_are_dropped_so_a_rerun_has_nothing_to_wait_for(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $id = $this->oldWare(['name' => 'ar name', 'name_en' => 'Name A', 'title' => '', 'title_en' => '']);
        DB::table('languages')->where('code', 'en')->update(['code' => 'zz-en']);
        Language::flushRegistry();
        try {
            $this->migration()->up();
            $this->migration()->up();
        } finally {
            DB::table('languages')->where('code', 'zz-en')->update(['code' => 'en']);
            Language::flushRegistry();
        }

        $this->assertFalse(Schema::hasColumn('wares', 'name_en'));
        $this->assertSame('Name A', DB::table(self::BACKUP2)->where('id', $id)->value('name_en'));
        $this->assertSame(1, DB::table(self::BACKUP2)->where('id', $id)->count());
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains((string) $message, 'there is no English language row'))->once();
    }

    public function test_a_database_without_the_columns_is_left_alone(): void
    {
        foreach (['name_en', 'title_en'] as $column) {
            if (Schema::hasColumn('wares', $column)) {
                DB::statement("ALTER TABLE `wares` DROP COLUMN `{$column}`");
            }
        }

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('wares', 'name_en'));
    }
}
