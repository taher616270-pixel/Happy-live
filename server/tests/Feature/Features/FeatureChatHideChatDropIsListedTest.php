<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureInstallRefused;
use App\Features\FirstPartyCatalogue;
use App\Features\OctaneReloader;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * chat 1.21.53 retires user_settings.hide_chat (tinyint, default 1): its migration copies every row that is not 1 to f_chat__hide_chat_backup and then
 * drops the column. The install guard counted the rows at the default as data and stopped the whole chat family on a server whose 47 rows were all 1.
 * The real migration (fixture, byte for byte) is installed as a signed first-party build of `chat` on a clean server.
 */
final class FeatureChatHideChatDropIsListedTest extends TestCase
{
    private string $root;

    private const MIGRATION = '2026_11_19_000100_remove_the_hide_chat_switch';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/jtchat-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/features/Chat/Database/Migrations', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
        config(['modules.activators.file.statuses-file' => $this->root . '/modules_statuses.json']);
        $this->app->instance(OctaneReloader::class, new class() extends OctaneReloader {
            protected function running(): bool
            {
                return false;
            }
        });
        $this->clean();
        DB::statement('ALTER TABLE `user_settings` ADD COLUMN `hide_chat` tinyint(1) NOT NULL DEFAULT 1');
        copy(dirname(__DIR__, 2) . '/Fixtures/shipped-migrations/' . self::MIGRATION . '.php.txt', $this->root . '/features/Chat/Database/Migrations/' . self::MIGRATION . '.php');
    }

    protected function tearDown(): void
    {
        $this->clean();
        $this->rm($this->root);
        parent::tearDown();
    }

    private function clean(): void
    {
        if (Schema::hasColumn('user_settings', 'hide_chat')) {
            DB::statement('ALTER TABLE `user_settings` DROP COLUMN `hide_chat`');
        }
        Schema::dropIfExists('f_chat__hide_chat_backup');
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        DB::table('app_features')->where('slug', 'chat')->delete();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    /** @return int[] ids of two users, each with a settings row at hide_chat's value in $values (null = the default) */
    private function people(array $values): array
    {
        $ids = [];
        foreach ($values as $value) {
            $id = (int) DB::table('users')->insertGetId(['name' => 'qa-chat-hide', 'uid' => random_int(10000000, 99999999), 'created_at' => now(), 'updated_at' => now()]);
            DB::table('user_settings')->insert(['user_id' => $id] + ($value === null ? [] : ['hide_chat' => $value]));
            $ids[] = $id;
        }

        return $ids;
    }

    private function forget(array $ids): void
    {
        DB::table('user_settings')->whereIn('user_id', $ids)->delete();
        DB::table('users')->whereIn('id', $ids)->delete();
    }

    private function installer(): FeatureInstaller
    {
        file_put_contents($this->root . '/features/Chat/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'chat', 'kind' => 'feature', 'version' => '1.21.53',
            'name' => ['key' => 'chat::feature.name'], 'description' => ['key' => 'chat::feature.description'],
            'slots' => ['data' => [
                'tables' => ['f_chat__hide_chat_backup'],
                'legacy_migrations' => [self::MIGRATION . '.php', self::MIGRATION . '_again.php'],
                'alters' => [
                    ['table' => 'user_settings', 'kind' => 'other', 'reason' => 'drops hide_chat after copying the rows that are not at the default'],
                    ['table' => 'settings', 'kind' => 'dml', 'reason' => 'deletes the chat_status row after copying it'],
                ],
            ]],
        ]));
        FeatureFixture::complete($this->root . '/features/Chat');
        $catalogue = (new FirstPartyCatalogue(['chat' => ['module' => null, 'sha256' => null]]))
            ->with('chat', 'Chat', FirstPartyCatalogue::contentHash($this->root . '/features/Chat'));

        return new FeatureInstaller($this->root . '/features', $this->root . '/modules_statuses.json', null, $catalogue);
    }

    public function test_a_server_whose_rows_are_all_at_the_default_installs_chat_and_loses_the_column(): void
    {
        $ids = $this->people([null, null]);
        $installer = $this->installer();

        $installer->apply($installer->plan('chat'));

        $this->assertFalse(Schema::hasColumn('user_settings', 'hide_chat'));
        $this->assertSame(0, DB::table('f_chat__hide_chat_backup')->where('kind', 'user')->count(), 'nothing was away from the default: nothing to save');
        $this->forget($ids);
    }

    public function test_a_row_that_is_not_the_default_is_saved_before_the_column_goes(): void
    {
        $ids = $this->people([0, null]);
        $installer = $this->installer();

        $installer->apply($installer->plan('chat'));

        $this->assertFalse(Schema::hasColumn('user_settings', 'hide_chat'));
        $saved = DB::table('f_chat__hide_chat_backup')->where('kind', 'user')->get();
        $this->assertCount(1, $saved);
        $this->assertSame($ids[0], (int) $saved[0]->user_id);
        $this->assertSame('0', $saved[0]->value);
        $this->forget($ids);
    }

    public function test_the_same_drop_by_another_migration_name_is_still_stopped_before_it_runs(): void
    {
        $ids = $this->people([null, null]);
        $dir = $this->root . '/features/Chat/Database/Migrations/';
        rename($dir . self::MIGRATION . '.php', $dir . '2026_11_19_000100_remove_the_hide_chat_switch_again.php');
        $installer = $this->installer();
        $plan = $installer->plan('chat');
        $this->assertSame([], $plan['errors']);

        try {
            $installer->apply($plan);
            $this->fail('a drop that is not on the list must be stopped on a column that holds rows');
        } catch (FeatureInstallRefused $e) {
            $this->assertStringContainsString('hide_chat holds data', $e->getMessage());
        } finally {
            DB::table('migrations')->where('migration', '2026_11_19_000100_remove_the_hide_chat_switch_again')->delete();
            $this->forget($ids);
        }
        $this->assertTrue(Schema::hasColumn('user_settings', 'hide_chat'), 'nothing was dropped');
    }

    public function test_a_build_that_is_not_ours_does_not_get_the_exemption(): void
    {
        $ids = $this->people([null]);
        $installer = $this->installer();
        $plan = $installer->plan('chat');
        file_put_contents($this->root . '/features/Chat/Database/Migrations/' . self::MIGRATION . '.php', "\n// edited after it was signed\n", FILE_APPEND);

        try {
            $installer->apply($plan);
            $this->fail('an edited build must not install');
        } catch (\Throwable $e) {
            $this->assertInstanceOf(FeatureInstallRefused::class, $e);
        } finally {
            $this->forget($ids);
        }
        $this->assertTrue(Schema::hasColumn('user_settings', 'hide_chat'));
    }
}
