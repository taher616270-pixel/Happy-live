<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\Language;
use App\Support\I18n\ContentKeys;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Services\EloquentLevelTierCatalog;
use Tests\TestCase;

/**
 * A level's name is ONE column (`name`, the default language's text); the other languages come from the translation system. The old
 * shape (name_ar + name_en) is rebuilt here so the migration reads a real old table. DDL commits, so this test cleans up by hand.
 */
final class LevelNameIsOneColumnTest extends TestCase
{
    private const MIGRATION = '2026_11_13_100000_level_tiers_one_name_column';

    private const BACKUP = 'level_tiers_names_backup_20261113';

    /** @var list<int> */
    private array $tiers = [];

    private ?string $defaultBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->defaultBefore = Language::defaultCode();
    }

    protected function tearDown(): void
    {
        if ($this->tiers !== []) {
            DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'level_tiers')->whereIn('ref_id', $this->tiers)->pluck('id'))->delete();
            DB::table('translation_keys')->where('ref_table', 'level_tiers')->whereIn('ref_id', $this->tiers)->delete();
            DB::table('level_tiers')->whereIn('id', $this->tiers)->delete();
        }
        if (Schema::hasTable(self::BACKUP)) {
            DB::table(self::BACKUP)->delete();
        }
        if ($this->defaultBefore !== null) {
            $this->setDefault($this->defaultBefore);
        }
        LevelTier::flushLevelCaches();
        parent::tearDown();
    }

    private function setDefault(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    private static int $next = 9100;

    private function tier(array $columns): int
    {
        $n = self::$next++;

        return $this->tiers[] = (int) DB::table('level_tiers')->insertGetId($columns + ['type' => 4, 'level' => $n, 'exp' => $n, 'img' => 'x']);
    }

    /** the table as it was before this release: name_ar and name_en */
    private function oldShape(): void
    {
        if (Schema::hasColumn('level_tiers', 'name')) {
            Schema::table('level_tiers', fn ($t) => $t->renameColumn('name', 'name_ar'));
        }
        if (! Schema::hasColumn('level_tiers', 'name_en')) {
            Schema::table('level_tiers', fn ($t) => $t->string('name_en')->nullable());
        }
    }

    private function migrate(): void
    {
        (require base_path('Modules/Levels/Database/Migrations/' . self::MIGRATION . '.php'))->up();
    }

    private function value(int $id, string $language): ?string
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.kind', 2)->where('k.key_hash', ContentKeys::hash('level_tiers', $id, 'name'))->where('v.language_code', $language)->value('v.text');
    }

    public function test_the_table_has_one_name_column_and_no_per_language_copy(): void
    {
        $this->assertTrue(Schema::hasColumn('level_tiers', 'name'));
        $this->assertFalse(Schema::hasColumn('level_tiers', 'name_ar'));
        $this->assertFalse(Schema::hasColumn('level_tiers', 'name_en'));
    }

    public function test_with_arabic_as_the_default_the_old_english_name_becomes_an_english_translation(): void
    {
        $this->setDefault('ar');
        $this->oldShape();
        $a = $this->tier(['name_ar' => 'برونزي', 'name_en' => 'Bronze']);
        $b = $this->tier(['name_ar' => 'عربي فقط', 'name_en' => null]);

        $this->migrate();

        $this->assertFalse(Schema::hasColumn('level_tiers', 'name_en'));
        $this->assertSame('برونزي', DB::table('level_tiers')->where('id', $a)->value('name'));
        $this->assertSame('Bronze', $this->value($a, 'en'));
        $this->assertSame('عربي فقط', DB::table('level_tiers')->where('id', $b)->value('name'));
        $this->assertNull($this->value($b, 'en'));
        $this->assertSame('Bronze', DB::table(self::BACKUP)->where('id', $a)->value('name_en'), 'the old row is copied whole before it is folded');
    }

    public function test_with_english_as_the_default_the_column_takes_the_english_text_and_the_arabic_becomes_a_translation(): void
    {
        $this->setDefault('en');
        $this->oldShape();
        $a = $this->tier(['name_ar' => 'برونزي', 'name_en' => 'Bronze']);

        $this->migrate();

        $this->assertSame('Bronze', DB::table('level_tiers')->where('id', $a)->value('name'));
        $this->assertSame('برونزي', $this->value($a, 'ar'));
    }

    public function test_running_it_again_changes_nothing_and_never_writes_over_an_edited_name(): void
    {
        $this->setDefault('ar');
        $this->oldShape();
        $a = $this->tier(['name_ar' => 'برونزي', 'name_en' => 'Bronze']);
        $this->migrate();
        // a run that stopped half way left name_en behind: the second run folds again from the backup
        Schema::table('level_tiers', fn ($t) => $t->string('name_en')->nullable());
        DB::table('level_tiers')->where('id', $a)->update(['name' => 'معدّل']);
        DB::table('translation_values')->whereIn('key_id', DB::table('translation_keys')->where('ref_table', 'level_tiers')->where('ref_id', $a)->pluck('id'))->where('language_code', 'en')->update(['text' => 'Edited']);

        $this->migrate();

        $this->assertSame('معدّل', DB::table('level_tiers')->where('id', $a)->value('name'));
        $this->assertSame('Edited', $this->value($a, 'en'));
        $this->assertSame(1, DB::table(self::BACKUP)->where('id', $a)->count());
    }

    private function emptyEnglishValue(int $id, string $source): int
    {
        $key = DB::table('translation_keys')->insertGetId([
            'kind' => 2, 'source' => 4, 'key_text' => ContentKeys::keyText('level_tiers', $id, 'name'), 'key_hash' => ContentKeys::hash('level_tiers', $id, 'name'),
            'ref_table' => 'level_tiers', 'ref_id' => $id, 'ref_field' => 'name', 'source_text' => $source, 'source_hash' => sha1($source),
            'feature_slug' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('translation_values')->insert(['key_id' => $key, 'language_code' => 'en', 'text' => '', 'origin' => 2, 'reviewed' => 0, 'quarantined' => 0, 'source_hash' => sha1($source), 'created_at' => now(), 'updated_at' => now()]);

        return $key;
    }

    public function test_name_en_stays_when_an_english_name_has_no_translation_value_and_the_next_run_finishes_it(): void
    {
        $this->setDefault('ar');
        $this->oldShape();
        $a = $this->tier(['name_ar' => 'برونزي', 'name_en' => 'Bronze']);
        $key = $this->emptyEnglishValue($a, 'برونزي');   // a value row exists but holds no text: the English name is not safe anywhere else

        $this->migrate();

        $this->assertTrue(Schema::hasColumn('level_tiers', 'name_en'), 'the column that still holds the only copy of a name is not dropped');
        $this->assertSame('Bronze', DB::table('level_tiers')->where('id', $a)->value('name_en'));
        $this->assertSame('برونزي', DB::table('level_tiers')->where('id', $a)->value('name'), 'the rename already happened');

        DB::table('translation_values')->where('key_id', $key)->where('language_code', 'en')->update(['text' => 'Bronze']);
        $this->migrate();

        $this->assertFalse(Schema::hasColumn('level_tiers', 'name_en'), 'once every name has its value the column goes');
    }

    public function test_the_cached_tiers_built_from_the_old_columns_are_dropped_by_the_migration(): void
    {
        $this->setDefault('ar');
        $this->oldShape();
        $a = $this->tier(['name_ar' => 'برونزي', 'name_en' => 'Bronze']);
        Cache::forget('level_tiers');
        $this->assertArrayHasKey('name_ar', LevelTier::getCached()->firstWhere('id', $a)->getAttributes(), 'precondition: the cache holds the old shape');
        Cache::forever('levels_chunks', 'old');
        Cache::forever('level_tiers_grouped_by_type', 'old');

        $this->migrate();

        $this->assertFalse(Cache::has('level_tiers'));
        $this->assertFalse(Cache::has('levels_chunks'));
        $this->assertFalse(Cache::has('level_tiers_grouped_by_type'));
        $attributes = LevelTier::getCached()->firstWhere('id', $a)->getAttributes();
        $this->assertArrayHasKey('name', $attributes);
        $this->assertArrayNotHasKey('name_ar', $attributes);
    }

    public function test_the_cache_is_dropped_even_when_name_en_is_kept_and_when_the_columns_are_already_gone(): void
    {
        $this->setDefault('ar');
        $this->oldShape();
        $a = $this->tier(['name_ar' => 'برونزي', 'name_en' => 'Bronze']);
        $this->emptyEnglishValue($a, 'برونزي');
        LevelTier::getCached();

        $this->migrate();
        $this->assertTrue(Schema::hasColumn('level_tiers', 'name_en'));
        $this->assertFalse(Cache::has('level_tiers'), 'a run that stops early still leaves no stale models');

        Schema::table('level_tiers', fn ($t) => $t->dropColumn('name_en'));
        LevelTier::getCached();
        $this->migrate();   // the columns are gone before it runs: it must not fail
        $this->assertFalse(Cache::has('level_tiers'));
    }


    public function test_the_catalogue_answers_in_the_readers_language_and_falls_back_to_the_default_language(): void
    {
        $this->setDefault('ar');
        $a = $this->tier(['name' => 'برونزي']);
        $b = $this->tier(['name' => 'عربي فقط']);
        $key = DB::table('translation_keys')->insertGetId([
            'kind' => 2, 'source' => 4, 'key_text' => ContentKeys::keyText('level_tiers', $a, 'name'), 'key_hash' => ContentKeys::hash('level_tiers', $a, 'name'),
            'ref_table' => 'level_tiers', 'ref_id' => $a, 'ref_field' => 'name', 'source_text' => 'برونزي', 'source_hash' => sha1('برونزي'),
            'feature_slug' => 'levels', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('translation_values')->insert(['key_id' => $key, 'language_code' => 'en', 'text' => 'Bronze', 'origin' => 2, 'reviewed' => 1, 'quarantined' => 0, 'source_hash' => sha1('برونزي'), 'created_at' => now(), 'updated_at' => now()]);
        LevelTier::flushLevelCaches();

        app()->setLocale('en');
        $ladder = (new EloquentLevelTierCatalog())->byType(4);
        $names = collect($ladder)->mapWithKeys(fn ($t) => [$t->id => $t->name('en')])->all();

        $this->assertSame('Bronze', $names[$a] ?? null, 'an English reader gets the English translation');
        $this->assertSame('عربي فقط', $names[$b] ?? null, 'no English text: the default language answers, never an empty name');
    }

    public function test_the_feature_names_no_language_copy_of_the_level_name(): void
    {
        $sources = '';
        foreach (['Entities/LevelTier.php', 'Services/EloquentLevelTierCatalog.php'] as $file) {
            $sources .= file_get_contents(base_path('Modules/Levels/' . $file));
        }

        $this->assertDoesNotMatchRegularExpression('/name_(en|ar)\b/', $sources);
    }
}
