<?php

namespace Tests\Feature\I18n;

use App\Models\I18n\TranslationValue;
use App\Support\I18n\AppBundle;
use App\Support\Sync\AppSync;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A server that already holds an app text keeps up with its file: the text that changed in the file is rewritten (and the language's
 * version moves, so the app downloads it), unless an admin wrote it. The feature installer does the same as appgo:sync (it used to be insert-only).
 */
class AppTextsFollowTheirFileTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    private function dir(array $texts): string
    {
        $dir = $this->root . '/base-app';
        @mkdir($dir);
        file_put_contents($dir . '/ar.json', json_encode($texts, JSON_UNESCAPED_UNICODE));
        file_put_contents($dir . '/keys.json', json_encode(array_keys($texts)));

        return $dir;
    }

    private function valueOf(string $key): ?object
    {
        return DB::table('translation_values as v')->join('translation_keys as k', 'k.id', '=', 'v.key_id')
            ->where('k.key_text', $key)->where('v.language_code', 'ar')->first(['v.text', 'v.origin']);
    }

    public function test_a_text_that_changed_in_its_file_is_rewritten_and_the_version_moves(): void
    {
        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'المعرّف القديم: {id}']), false, false);
        $v0 = AppBundle::versions()['ar'];

        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'رقم الحساب: {id}']), false, true);

        $this->assertSame('رقم الحساب: {id}', $this->valueOf('ID: {id}')->text);
        $this->assertSame('رقم الحساب: {id}', AppBundle::build('ar')['ID: {id}']);
        $this->assertGreaterThan($v0, AppBundle::versions()['ar'], 'the app sees a new version and downloads the change');
    }

    public function test_insert_only_leaves_the_old_text_which_is_why_the_installer_must_refresh(): void
    {
        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'القديم: {id}']), false, false);

        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'الجديد: {id}']), false, false);

        $this->assertSame('القديم: {id}', $this->valueOf('ID: {id}')->text);
    }

    public function test_a_text_an_admin_wrote_survives_the_refresh(): void
    {
        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'القديم: {id}']), false, false);
        DB::table('translation_values')->where('language_code', 'ar')->update(['text' => 'نص الأدمن: {id}', 'origin' => TranslationValue::ORIGIN_MANUAL]);

        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'الجديد: {id}']), false, true);

        $this->assertSame('نص الأدمن: {id}', $this->valueOf('ID: {id}')->text);
    }

    public function test_the_feature_installer_refreshes_instead_of_inserting_only(): void
    {
        $source = (string) file_get_contents(base_path('app/Features/FeatureInstaller.php'));

        $this->assertStringNotContainsString('refresh: false', $source);
        $this->assertStringContainsString('importFiles(false, refresh: true)', $source);
        $this->assertStringContainsString('importOwnedAppAssets(false, refresh: true)', $source);
    }

    public function test_the_blocked_retire_warning_says_what_happened_and_how_to_proceed(): void
    {
        $warn = new \ReflectionMethod(AppSync::class, 'warnIfRetireBlocked');
        $sync = new AppSync();
        $warn->invoke($sync, ['retire_blocked' => ['would_retire' => 75, 'active' => 300]], 'app texts');
        $warnings = (new \ReflectionProperty(AppSync::class, 'warnings'))->getValue($sync);

        $this->assertCount(1, $warnings);
        $this->assertStringContainsString('75 of 300', $warnings[0]);
        $this->assertStringContainsString('appgo:sync --force', $warnings[0]);
        $this->assertStringContainsString('app texts', $warnings[0]);
    }

    public function test_a_term_that_goes_back_to_english_replaces_the_translation_that_came_from_a_file(): void
    {
        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'الآيدي: {id}']), false, false);

        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'ID: {id}']), false, true);

        $this->assertSame('ID: {id}', $this->valueOf('ID: {id}')->text);
    }

    public function test_a_term_that_goes_back_to_english_leaves_a_text_an_admin_wrote(): void
    {
        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'الآيدي: {id}']), false, false);
        DB::table('translation_values')->where('language_code', 'ar')->update(['origin' => TranslationValue::ORIGIN_MANUAL]);

        $this->importer()->importAppAssets($this->dir(['ID: {id}' => 'ID: {id}']), false, true);

        $this->assertSame('الآيدي: {id}', $this->valueOf('ID: {id}')->text);
    }

    /**
     * The sync's first step runs UpdateSyncSeeder, whose PermissionTypeSeeder TRUNCATEs permission_types and role_categories: a TRUNCATE commits at once, so run
     * inside this test's transaction it ended the transaction under the test (the next SAVEPOINT "does not exist", the rollback had nothing to roll back) and
     * left whatever the test had written, translation tables emptied by setUp included, in the test database for good. This test is about the translation step,
     * so the seeders step is swapped for one that does nothing, and the test asserts that its transaction is still the one it started (a step that commits
     * would fail it). The seeders themselves are the installer's, run for real by the database preparation (tests/prepare-db.sh).
     */
    public function test_the_whole_sync_reaches_the_translation_step_with_or_without_force(): void
    {
        $this->app->bind(\Database\Seeders\UpdateSyncSeeder::class, fn () => new class extends \Illuminate\Database\Seeder {
            public function run(): void
            {
            }
        });
        $level = DB::transactionLevel();

        foreach ([false, true] as $force) {
            $result = (new AppSync())->run(force: $force);

            $this->assertNotContains('translation keys', array_map(fn ($failed) => is_array($failed) ? ($failed['step'] ?? '') : (string) $failed, $result['failed']), json_encode($result['failed']));
            $this->assertTrue(DB::connection()->getPdo()->inTransaction(), 'a step of the sync committed the transaction of this test (a TRUNCATE or DDL): its rows would stay in the test database');
            $this->assertSame($level, DB::transactionLevel());
        }
    }

    public function test_force_retires_the_keys_that_left_the_code_even_when_it_is_a_fifth_or_more(): void
    {
        $many = [];
        foreach (range(1, 8) as $i) {
            $many["Key $i"] = "نص $i";
        }
        $this->importer()->importAppAssets($this->dir($many), false, false);

        $report = $this->importer()->importAppAssets($this->dir(['Key 1' => 'نص 1']), false, true);
        $this->assertNotNull($report['retire_blocked'], 'refused without force');
        $this->assertSame(7, $report['retire_blocked']['would_retire']);

        $report = $this->importer()->importAppAssets($this->dir(['Key 1' => 'نص 1']), false, true, true);
        $this->assertNull($report['retire_blocked']);
        $this->assertSame(7, $report['keys_orphaned']);
    }
}
