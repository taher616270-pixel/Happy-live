<?php

namespace Modules\GamesUtd\Tests\Feature\Migrations;

use App\Models\Language;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_11_08_120000 writes with DB::table() and its own private functions. The earlier version of the file (kept in
 * Tests/Fixtures) and the current one run on the same seeded data, and every row they wrote is compared.
 */
class FoldGameNamesSameResultWithoutAppCodeTest extends TestCase
{
    private const BACKUP = 'f_games__names_backup_20261108';

    private const FIXTURE = 'Modules/GamesUtd/Tests/Fixtures/before-no-app-code-1110/fold_the_game_name_copies_into_translations.php.txt';

    private const NOW = 'Modules/GamesUtd/Database/Migrations/2026_11_08_120000_fold_the_game_name_copies_into_translations.php';

    /** @var array<int,int> */
    private array $made = [];

    private ?string $defaultBefore = null;

    /** @var list<array<string,mixed>> */
    private array $languagesBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->defaultBefore = Language::defaultCode();
        $this->languagesBefore = DB::table('languages')->get(['id', 'is_default', 'is_enabled', 'deleted_at'])->map(fn ($r) => (array) $r)->all();
    }

    protected function tearDown(): void
    {
        if (! Schema::hasColumn('languages', 'deleted_at')) {
            Schema::table('languages', fn ($table) => $table->timestamp('deleted_at')->nullable()->after('is_default'));
        }
        DB::table('languages')->update(['deleted_at' => null]);
        $this->wipeTranslations();
        DB::table('all_games')->whereIn('id', $this->made)->delete();
        $this->clearBackup();
        foreach ($this->languagesBefore as $l) {
            DB::table('languages')->where('id', $l['id'])->update(['is_default' => $l['is_default'], 'is_enabled' => $l['is_enabled'], 'deleted_at' => $l['deleted_at']]);
        }
        Language::flushRegistry();
        parent::tearDown();
    }

    private function setDefault(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    private function clearBackup(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
    }

    private function wipeTranslations(): void
    {
        $keys = DB::table('translation_keys')->where('ref_table', 'all_games')->whereIn('ref_id', $this->made)->pluck('id');
        DB::table('translation_values')->whereIn('key_id', $keys)->delete();
        DB::table('translation_keys')->whereIn('id', $keys)->delete();
    }

    /** @param array<int,array{name: string, name_en: ?string}> $rows */
    private function plant(array $rows): void
    {
        foreach ($rows as $i => $row) {
            if (! isset($this->made[$i])) {
                $this->made[$i] = (int) DB::table('all_games')->insertGetId($row + ['custom_id' => 'eq-' . uniqid(), 'type' => 3, 'is_enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
            } else {
                DB::table('all_games')->where('id', $this->made[$i])->update($row);
            }
        }
    }

    private function keyHash(int $id): string
    {
        return sha1('||content.all_games.' . $id . '.name');
    }

    /** Everything the migration touched for the seeded rows, without ids and timestamps. */
    private function snapshot(): array
    {
        $plain = fn ($rows) => $rows->map(fn ($r) => (array) $r)->all();
        $categories = $plain(DB::table('all_games')->whereIn('id', $this->made)->orderBy('id')->get(['name', 'name_en']));
        $backup = Schema::hasTable(self::BACKUP)
            ? $plain(DB::table(self::BACKUP)->whereIn('id', $this->made)->orderBy('id')->get(['name', 'name_en'])) : [];
        $keys = $plain(DB::table('translation_keys')->where('ref_table', 'all_games')->whereIn('ref_id', $this->made)->orderBy('ref_id')
            ->get(['kind', 'source', 'key_text', 'key_hash', 'ref_table', 'ref_id', 'ref_field', 'source_text', 'source_hash', 'feature_slug', 'status']));
        $values = $plain(DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.ref_table', 'all_games')->whereIn('k.ref_id', $this->made)->orderBy('k.ref_id')->orderBy('v.language_code')
            ->get(['k.key_hash', 'v.language_code', 'v.text', 'v.origin', 'v.reviewed', 'v.quarantined', 'v.source_hash']));

        return compact('categories', 'backup', 'keys', 'values');
    }

    /**
     * Runs the migration from a clean slate with this seed, as the old file or the new one; $twice runs it a second
     * time on top.
     */
    private function runWith(string $file, string $default, array $rows, ?callable $extra, bool $twice): array
    {
        $this->wipeTranslations();
        $this->clearBackup();
        $this->setDefault($default);
        $this->plant($rows);
        if ($extra) {
            $extra();
        }
        (require base_path($file))->up();
        if ($twice) {
            (require base_path($file))->up();
        }

        return $this->snapshot();
    }

    private function assertSameResult(string $default, array $rows, ?callable $extra = null, bool $twice = false): array
    {
        $before = $this->runWith(self::FIXTURE, $default, $rows, $extra, $twice);
        $after = $this->runWith(self::NOW, $default, $rows, $extra, $twice);

        $this->assertSame($before, $after, 'the edit must not change a single row the migration writes');

        return $after;
    }

    private function rows(): array
    {
        return [
            ['name' => 'عادي', 'name_en' => 'Plain'],
            ['name' => "مسافات\r\nوسطر", 'name_en' => "  Spaced\r\nname  "],
            ['name' => 'بدون إنجليزي', 'name_en' => ''],
            ['name' => "e\u{0301}cole", 'name_en' => "Cafe\u{0301}"],
        ];
    }

    public function test_arabic_default_same_rows_before_and_after_the_edit(): void
    {
        $result = $this->assertSameResult('ar', $this->rows());

        $this->assertNotEmpty($result['values'], 'the seed really made the migration write translation values');
        $this->assertNotEmpty($result['keys']);
        $this->assertCount(3, $result['backup'], 'the row without an English twin is not backed up');
    }

    public function test_english_default_same_rows_before_and_after_the_edit(): void
    {
        $result = $this->assertSameResult('en', $this->rows());

        $this->assertContains('ar', array_column($result['values'], 'language_code'), 'the old Arabic text became the ar value');
    }

    public function test_a_value_somebody_wrote_already_is_kept_the_same_way(): void
    {
        $result = $this->assertSameResult('ar', $this->rows(), function () {
            $id = $this->made[0];
            $hash = $this->keyHash($id);
            DB::table('translation_keys')->insertOrIgnore([[
                'kind' => 2, 'source' => 4, 'key_text' => 'content.all_games.' . $id . '.name', 'key_hash' => $hash,
                'ref_table' => 'all_games', 'ref_id' => $id, 'ref_field' => 'name', 'source_text' => 'Old source', 'source_hash' => sha1('Old source'),
                'feature_slug' => null, 'status' => 3, 'created_at' => now(), 'updated_at' => now(),
            ]]);
            $keyId = DB::table('translation_keys')->where('key_hash', $hash)->value('id');
            DB::table('translation_values')->insert(['key_id' => $keyId, 'language_code' => 'en', 'text' => 'Typed by the admin', 'origin' => 1, 'reviewed' => 0, 'quarantined' => 0, 'source_hash' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->assertContains('Typed by the admin', array_column($result['values'], 'text'), 'the written value was not overwritten');
    }

    public function test_a_second_run_gives_the_same_rows_before_and_after_the_edit(): void
    {
        $this->assertSameResult('ar', $this->rows(), null, true);
    }

    public function test_a_deleted_language_is_not_the_default_before_and_after_the_edit(): void
    {
        // Arabic is deleted and English is live with no default: en is picked.
        $result = $this->assertSameResult('ar', $this->rows(), function () {
            DB::table('languages')->update(['is_default' => 0]);
            DB::table('languages')->where('code', 'ar')->update(['deleted_at' => now()]);
            DB::table('languages')->where('code', 'en')->update(['is_enabled' => 1, 'deleted_at' => null]);
            Language::flushRegistry();
        });

        $this->assertContains('ar', array_column($result['values'], 'language_code'), 'English was the default, so the old Arabic text became the ar value');
    }

    public function test_an_old_key_with_another_status_and_source_is_brought_up_to_date_the_same_way(): void
    {
        $result = $this->assertSameResult('ar', $this->rows(), function () {
            $id = $this->made[0];
            DB::table('translation_keys')->insertOrIgnore([[
                'kind' => 2, 'source' => 4, 'key_text' => 'content.all_games.' . $id . '.name', 'key_hash' => $this->keyHash($id),
                'ref_table' => 'all_games', 'ref_id' => $id, 'ref_field' => 'name', 'source_text' => 'Old source', 'source_hash' => sha1('Old source'),
                'feature_slug' => null, 'status' => 3, 'created_at' => now(), 'updated_at' => now(),
            ]]);
        });

        $this->assertContains(1, array_column($result['keys'], 'status'));
    }

    public function test_a_deleted_first_language_is_skipped_before_and_after_the_edit(): void
    {
        // English (the first row) is deleted and Arabic is live with no default: the first LIVE language is ar.
        $result = $this->assertSameResult('ar', $this->rows(), function () {
            DB::table('languages')->update(['is_default' => 0]);
            DB::table('languages')->where('code', 'en')->update(['deleted_at' => now()]);
            DB::table('languages')->where('code', 'ar')->update(['is_enabled' => 1, 'deleted_at' => null]);
            Language::flushRegistry();
        });

        $this->assertContains('en', array_column($result['values'], 'language_code'), 'Arabic was the default, so the twin became the en value');
    }

    public function test_the_key_status_and_source_are_set_by_the_migration_when_the_old_key_differs(): void
    {
        $result = $this->assertSameResult('ar', $this->rows(), function () {
            $id = $this->made[0];
            DB::table('translation_keys')->insertOrIgnore([[
                'kind' => 2, 'source' => 4, 'key_text' => 'content.all_games.' . $id . '.name', 'key_hash' => $this->keyHash($id),
                'ref_table' => 'all_games', 'ref_id' => $id, 'ref_field' => 'name', 'source_text' => 'Old source', 'source_hash' => sha1('Old source'),
                'feature_slug' => null, 'status' => 3, 'created_at' => now(), 'updated_at' => now(),
            ]]);
        });

        $first = array_values(array_filter($result['keys'], fn ($k) => $k['ref_id'] === $this->made[0]))[0];
        $this->assertSame(1, (int) $first['status']);
        $this->assertSame($result['categories'][0]['name'], $first['source_text']);
    }

    public function test_with_no_enabled_language_the_default_is_the_app_locale_before_and_after_the_edit(): void
    {
        config(['app.locale' => 'en']);
        $result = $this->assertSameResult('ar', $this->rows(), function () {
            DB::table('languages')->update(['is_enabled' => 0]);
            Language::flushRegistry();
        });

        $this->assertContains('ar', array_column($result['values'], 'language_code'), 'the app locale is English, so the old Arabic text became the ar value');
    }
}
