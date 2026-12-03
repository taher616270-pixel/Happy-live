<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * A notification row of a feature with no Modules/<X>/feature.json on this server goes (with its translations and the users' choices of its type),
 * after a copy to bak_* tables; down() brings it back. A row of a feature that is on disk, and a row of the base, stay. The migration creates tables,
 * which commits, so this test cleans up after itself instead of rolling back.
 */
class NotificationRowsOfAFeatureNotOnDiskMigrationTest extends TestCase
{
    private const FILE = 'database/migrations/2026_11_09_000200_drop_notification_rows_of_features_not_on_disk.php';

    private const BAKS = ['bak_notification_templates', 'bak_notification_template_texts', 'bak_notification_template_keys', 'bak_notification_prefs'];

    private int $userId = 0;

    /** @var list<int> */
    private array $rowIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dropBaks();
        $this->userId = (int) DB::table('users')->insertGetId(['name' => 'qa-nt-gone', 'email' => 'qa-nt-gone@example.test', 'password' => 'x', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function tearDown(): void
    {
        $keyIds = DB::table('translation_keys')->where('ref_table', 'notification_templates')->whereIn('ref_id', $this->rowIds)->pluck('id')->all();
        DB::table('translation_values')->whereIn('key_id', $keyIds)->delete();
        DB::table('translation_keys')->whereIn('id', $keyIds)->delete();
        DB::table('notification_templates')->where('key', 'like', 'qa_gone.%')->orWhere('key', 'like', 'qa_base.%')->delete();
        DB::table('user_notification_prefs')->where('user_id', $this->userId)->delete();
        DB::table('users')->where('id', $this->userId)->delete();
        $this->dropBaks();
        parent::tearDown();
    }

    private function dropBaks(): void
    {
        foreach (self::BAKS as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function plant(string $key, ?string $slug, ?string $type): int
    {
        $id = (int) DB::table('notification_templates')->insertGetId(['key' => $key, 'title' => 't', 'body' => 'b', 'feature_slug' => $slug, 'type_key' => $type,
            'audience' => 'user', 'channels' => json_encode(['in_app']), 'variables' => json_encode([]), 'enabled' => 1, 'mandatory' => 0, 'editable' => 1,
            'created_at' => now(), 'updated_at' => now()]);
        $this->rowIds[] = $id;

        return $id;
    }

    private function exists(string $key): bool
    {
        return DB::table('notification_templates')->where('key', $key)->exists();
    }

    public function test_rows_of_a_feature_not_on_disk_go_with_their_texts_and_choices_and_down_restores_them(): void
    {
        $gone = $this->plant('qa_gone.event', 'qa_gone', 'qa_gone.type');
        $this->plant('qa_base.event', null, 'qa_base.type');
        $keyId = (int) DB::table('translation_keys')->insertGetId(['kind' => 1, 'source' => 1, 'key_text' => 'qa gone', 'key_hash' => sha1('qa gone'), 'ref_table' => 'notification_templates', 'ref_id' => $gone, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('translation_values')->insert(['key_id' => $keyId, 'language_code' => 'ar', 'text' => 'x', 'origin' => 1, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['qa_gone.type', 'qa_base.type'] as $type) {
            DB::table('user_notification_prefs')->insert(['user_id' => $this->userId, 'type_key' => $type, 'channel' => 'in_app', 'enabled' => 0, 'created_at' => now(), 'updated_at' => now()]);
        }
        $onDisk = array_map(fn ($f) => json_decode((string) file_get_contents($f), true)['slug'], glob(base_path('Modules/*/feature.json')));
        $kept = DB::table('notification_templates')->whereIn('feature_slug', $onDisk)->count();

        $migration = require base_path(self::FILE);
        $migration->up();

        $this->assertFalse($this->exists('qa_gone.event'), 'the row of the feature that is not on disk');
        $this->assertTrue($this->exists('qa_base.event'), 'a base row stays');
        $this->assertSame(0, DB::table('translation_values')->where('key_id', $keyId)->count());
        $this->assertSame(0, DB::table('translation_keys')->where('id', $keyId)->count());
        $this->assertSame(['qa_base.type'], DB::table('user_notification_prefs')->where('user_id', $this->userId)->pluck('type_key')->all());
        $this->assertSame($kept, DB::table('notification_templates')->whereIn('feature_slug', $onDisk)->count(), 'rows of features on disk stay');
        $this->assertSame(1, DB::table('bak_notification_templates')->where('key', 'qa_gone.event')->count());

        $migration->up();
        $this->assertSame(1, DB::table('bak_notification_templates')->count(), 'a second run copies nothing new');

        $migration->down();
        $this->assertTrue($this->exists('qa_gone.event'));
        $this->assertSame(1, DB::table('translation_values')->where('key_id', $keyId)->count());
        $this->assertSame(['qa_base.type', 'qa_gone.type'], DB::table('user_notification_prefs')->where('user_id', $this->userId)->orderBy('type_key')->pluck('type_key')->all());
        $this->assertFalse(Schema::hasTable('bak_notification_templates'));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_a_row_of_a_feature_that_is_on_disk_stays_whether_or_not_it_is_switched_on(): void
    {
        $slug = json_decode((string) file_get_contents(base_path('Modules/Chat/feature.json')), true)['slug'];
        $this->plant('qa_gone.kept', $slug, 'qa_gone.kept_type');

        (require base_path(self::FILE))->up();

        $this->assertTrue($this->exists('qa_gone.kept'));
    }
    /** @param array<string,?string> $features module folder => feature.json content (null: a folder with no feature.json) */
    private function upOnADiskWith(array $features): void
    {
        $root = sys_get_temp_dir() . '/qa-nt-disk-' . bin2hex(random_bytes(4));
        foreach ($features as $folder => $json) {
            mkdir("{$root}/Modules/{$folder}", 0777, true);
            if ($json !== null) {
                file_put_contents("{$root}/Modules/{$folder}/feature.json", $json);
            }
        }
        $real = app()->basePath();
        try {
            app()->setBasePath($root);
            (require $real . '/' . self::FILE)->up();
        } finally {
            app()->setBasePath($real);
            foreach (glob("{$root}/Modules/*/*") ?: [] as $f) {
                unlink($f);
            }
            foreach (glob("{$root}/Modules/*") ?: [] as $d) {
                rmdir($d);
            }
            @rmdir("{$root}/Modules");
            @rmdir($root);
        }
    }

    public function test_module_folders_with_no_readable_feature_json_stop_the_migration_before_any_delete(): void
    {
        $this->plant('qa_gone.event', 'qa_gone', 'qa_gone.type');

        try {
            $this->upOnADiskWith(['Half' => null]);
            $this->fail('the migration went on with no feature.json to trust');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('no readable feature.json', $e->getMessage());
        }

        $this->assertTrue($this->exists('qa_gone.event'));
        $this->assertFalse(Schema::hasTable('bak_notification_templates'));
    }

    public function test_one_broken_feature_json_stops_the_migration_before_any_delete(): void
    {
        $this->plant('qa_gone.event', 'qa_gone', 'qa_gone.type');

        try {
            $this->upOnADiskWith(['Good' => json_encode(['slug' => 'good']), 'Broken' => '{"slug": "broken",']);
            $this->fail('the migration went on with a feature.json it could not read');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not valid JSON', $e->getMessage());
        }

        $this->assertTrue($this->exists('qa_gone.event'));
        $this->assertFalse(Schema::hasTable('bak_notification_templates'));
    }

    public function test_a_server_with_no_module_folder_at_all_drops_every_row_of_a_feature(): void
    {
        $this->plant('qa_gone.event', 'qa_gone', 'qa_gone.type');

        $this->upOnADiskWith([]);

        $this->assertFalse($this->exists('qa_gone.event'));
    }
}