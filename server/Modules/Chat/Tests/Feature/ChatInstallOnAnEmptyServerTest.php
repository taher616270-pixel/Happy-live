<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * A buyer installs Chat for the first time: the REAL `feature:install chat --apply --no-interaction` runs on a server that
 * never had it.
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the Chat tables, no row of
 * Chat's own), the artisan command runs against it with the module switched off in a throw-away modules_statuses.json, and
 * what the buyer is promised is read back from that database: exit code 0 (the installer's destructive-migration check
 * lets the module's own old migrations through), the tables, every migration marked Ran, a CLOSED switch.
 *
 * The installer trusts those old migrations only for the signed build of the module, so this test also fails when Chat
 * was changed and not signed again: sign it (feature:catalogue chat --sign) before reading a red here as a real fault.
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class ChatInstallOnAnEmptyServerTest extends TestCase
{
    private const SLUG = 'chat';

    private const MODULE = 'Chat';

    /** the tables the migrations of the module create and keep (the module's manifest also lists backups and a dropped one) */
    private const TABLES = ['chat_rooms', 'chat_messages', 'reacts', 'message_albums', 'message_replays', 'chat_room_members', 'chat_reports', 'f_chat__report_messages', 'f_chat__uploads'];

    private string $scratch;

    private string $source;

    private string $dir;

    /** @var list<string> */
    private array $manifestTables;

    /** @var list<string> */
    private array $permissions;

    /** @var list<string> */
    private array $leaves;

    protected function setUp(): void
    {
        parent::setUp();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_ci';
        $this->dir = sys_get_temp_dir() . '/chat-install-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Chat/feature.json')), true);
        $this->manifestTables = array_values($manifest['slots']['data']['tables']);
        $this->permissions = array_column($manifest['slots']['panel_permissions'], 'key');
        $this->leaves = [];
        foreach ($manifest['slots']['panel_menu'] as $section) {
            foreach ($section['children'] ?? [] as $child) {
                $this->leaves[] = (string) $child['uri'];
            }
        }
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        $this->rm($this->dir);
        parent::tearDown();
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

    private function quoted(array $values): string
    {
        return "'" . implode("','", array_map(fn ($v) => str_replace("'", "''", (string) $v), $values)) . "'";
    }

    /** @return list<string> */
    private function migrationNames(): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Chat/Database/Migrations/*.php')) ?: []);
    }

    /** the base as a server that never had Chat: structure of everything, rows of the few tables the commands read */
    private function buildTheEmptyServer(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, $this->manifestTables, true) || in_array($table, self::TABLES, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $mine = $this->quoted($this->migrationNames());
        $perm = $this->quoted($this->permissions);
        $leaves = $this->quoted($this->leaves);
        foreach ([
            'migrations' => "migration NOT IN ({$mine})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "(uri IS NULL AND title <> 'Chat') OR uri NOT IN ({$leaves})",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug <> '" . self::SLUG . "'",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        // the test database already ran Chat: the one column the module adds to a base table is not there on a server that never had it
        if (DB::getSchemaBuilder()->hasColumn('users', 'current_room_chat')) {
            DB::statement("ALTER TABLE {$s}.`users` DROP COLUMN `current_room_chat`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.ci' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('ci');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            [self::MODULE => false]
        )));
    }

    /** @return array{0:int,1:string} exit code and the output, against the scratch server */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 600);
        $p->setInput('');
        $p->run();
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    private function hasTable(string $table): bool
    {
        return DB::connection('ci')->getSchemaBuilder()->hasTable($table);
    }

    public function test_the_first_install_on_an_empty_server_passes_and_leaves_the_module_closed(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('ci');
        $migrations = count($this->migrationNames());

        foreach (self::TABLES as $t) {
            $this->assertFalse($this->hasTable($t), "the server really is empty of {$t}");
        }
        $this->assertSame(0, $c->table('migrations')->whereIn('migration', $this->migrationNames())->count());

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--no-interaction']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($migrations, substr_count($out, 'migrate '), 'every migration of the module is listed: ' . $out);
        $this->assertFalse($this->hasTable('chat_messages'), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force', '--no-interaction']);
        $this->assertSame(0, $code, $out);
        $this->assertStringNotContainsString('destructive migration', $out);
        $this->assertStringContainsString('installed: chat', $out);

        foreach (self::TABLES as $t) {
            $this->assertTrue($this->hasTable($t), "the install created {$t}");
        }
        $this->assertSame($migrations, $c->table('migrations')->whereIn('migration', $this->migrationNames())->count(), 'every migration is marked Ran');
        $this->assertSame(1, $c->table('app_features')->where('slug', self::SLUG)->count());
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)[self::MODULE]);
    }
}
