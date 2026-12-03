<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature\Chat;

use App\Features\PanelMenuGate;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class ChatInstallRemoveTest extends TestCase
{
    use \Modules\Chat\Tests\Support\SetsAsideTheFeatureCache;
    private const SLUG = 'chat';

    private const MENU_URIS = ['chat-reports', 'chat-limits'];

    private const GROUPS_MENU_URIS = ['chat-groups', 'chat-group-messages', 'chat-statistics', 'chat-group-members'];

    private const TABLES = [
        'chat_rooms', 'chat_messages', 'reacts', 'message_albums', 'message_replays',
        'chat_room_members', 'chat_reports',
    ];

    private const ADDON_TABLES = ['chat_groups', 'chat_group_audit_logs', 'group_chat', 'f_chat_channels__channels', 'f_chat_channels__audit_logs', 'f_customer_service__replies'];

    private const PERMISSIONS = ['browse-chat-report'];

    private const GROUPS_PERMISSIONS = ['browse-chat-group', 'edit-chat-group', 'delete-chat-group', 'browse-chat-stats', 'browse-chat-message-content'];

    private const URIS = [
        'api/Chat-Message', 'api/v1/sync/rooms', 'api/chat/report',
        'api/contacts/match', 'admin/chat-reports', 'admin/chat-limits',
    ];

    public static function cleansItsOwnCommittedRows(): bool
    {
        return true;
    }

    private string $scratch;

    private string $dir;

    private string $source;

    private array $seconds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->setAsideTheFeatureCache();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_chat';
        $this->dir = sys_get_temp_dir() . '/chat-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        $this->rm($this->dir);
        $this->putTheFeatureCacheBack();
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


    private function buildTheEmptyServer(): void
    {
        $t = microtime(true);
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, self::TABLES, true) || in_array($table, self::ADDON_TABLES, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        if (DB::selectOne("SELECT COUNT(*) AS n FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'users' AND COLUMN_NAME = 'current_room_chat'", [$this->scratch])->n > 0) {
            DB::statement("ALTER TABLE {$s}.`users` DROP COLUMN `current_room_chat`");
        }
        $mine = array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Chat/Database/Migrations/*.php')) ?: []);
        foreach (['ChatGroups', 'ChatChannels', 'CustomerService'] as $addon) {
            $mine = array_merge($mine, array_map(fn ($f) => basename($f, '.php'), glob(base_path("Modules/{$addon}/Database/Migrations/*.php")) ?: []));
        }
        $in = "'" . implode("','", $mine) . "'";
        $perm = "'" . implode("','", array_merge(self::PERMISSIONS, self::GROUPS_PERMISSIONS, ['browse-group-chat', 'create-group-chat', 'delete-group-chat', 'edit-group-chat', 'show-group-chat', 'browse-chat-setting', 'edit-chat-setting', 'delete-chat-setting'])) . "'";
        $uris = "'" . implode("','", array_merge(self::MENU_URIS, self::GROUPS_MENU_URIS, ['chat/view', 'customer-service'])) . "'";
        foreach ([
            'migrations' => "migration NOT IN ({$in})",
            'admin_roles' => '1=1',
            'admin_permissions' => "slug NOT IN ({$perm})",
            'admin_menu' => "title <> 'Chat' AND uri NOT IN ({$uris})",
            'settings' => '1=1',
            'configs' => '1=1',
            'app_features' => "slug NOT IN ('" . self::SLUG . "','chat_groups','chat_channels','customer_service')",
        ] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.chat_trial' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('chat_trial');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Chat' => false, 'ChatGroups' => false, 'ChatChannels' => false, 'CustomerService' => false]
        )));
        $this->seconds['clone the empty server'] = microtime(true) - $t;
    }

    private function layTheOldRooms(): array
    {
        foreach (['2024_01_08_083301_create_chat_rooms_table', '2024_01_08_090959_create_chat_messages_table'] as $file) {
            [$code, $out] = $this->runArtisan('migrate the old ' . $file, ['migrate', '--path=Modules/Chat/Database/Migrations/' . $file . '.php', '--force']);
            $this->assertSame(0, $code, $out);
        }
        $c = DB::connection('chat_trial');
        $this->assertFalse($c->getSchemaBuilder()->hasColumn('chat_messages', 'server_seq'), 'the old messages table has no server_seq');
        $this->assertFalse($c->getSchemaBuilder()->hasTable('chat_room_members'), 'the old server has no chat_room_members');
        $a = (int) $c->table('users')->insertGetId(['bio' => 'old a']);
        $b = (int) $c->table('users')->insertGetId(['bio' => 'old b']);
        $now = now();
        $room = (int) $c->table('chat_rooms')->insertGetId(['user_id' => $a, 'user_id2' => $b, 'type' => 'friends', 'created_at' => $now, 'updated_at' => $now]);
        $ids = [];
        foreach ([[$a, 'one'], [$b, 'two'], [$a, 'three']] as [$from, $text]) {
            $ids[] = (int) $c->table('chat_messages')->insertGetId(['chat_room_id' => $room, 'user_id' => $from, 'message' => $text, 'created_at' => $now, 'updated_at' => $now]);
        }

        return ['users' => [$a, $b], 'room' => $room, 'messages' => $ids];
    }

    private function runArtisan(string $label, array $args): array
    {
        $t = microtime(true);
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
            'CACHE_DRIVER' => 'file',
            'CACHE_STORE' => 'file',
        ], null, 300);
        $p->run();
        $this->seconds[$label] = microtime(true) - $t;
        $out = preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput());

        return [$p->getExitCode() ?? 1, (string) $out];
    }

    private function routes(string $label): int
    {
        [$code, $out] = $this->runArtisan($label, ['route:list', '--json']);
        $this->assertSame(0, $code, $out);
        $json = json_decode(substr($out, (int) strpos($out, '[')), true);
        $this->assertIsArray($json, 'route:list --json did not answer: ' . substr($out, 0, 300));

        $mine = array_values(array_filter($json, fn ($r) => str_starts_with((string) ($r['action'] ?? ''), 'Modules\\Chat\\')));
        if ($mine !== []) {
            foreach (self::URIS as $uri) {
                $this->assertNotEmpty(array_filter($mine, fn ($r) => ltrim((string) $r['uri'], '/') === $uri), "route {$uri}: " . $label);
            }
        }

        return count($mine);
    }

    private function footprint(): array
    {
        $c = DB::connection('chat_trial');
        $ids = $c->table('admin_permissions')->whereIn('slug', self::PERMISSIONS)->pluck('id');

        return [
            'menu' => $c->table('admin_menu')->whereIn('uri', self::MENU_URIS)->count() + $c->table('admin_menu')->where('title', 'Chat')->count(),
            'permissions' => $ids->count(),
            'permission_types' => $c->table('permission_types')->whereIn('permission_id', $ids)->count(),
            'records' => $c->table('feature_panel_rows')->where('feature_slug', self::SLUG)->count(),
            'ran' => $c->table('migrations')->whereIn('migration', array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Chat/Database/Migrations/*.php')) ?: []))->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
            'world_chat_row' => $c->table('admin_menu')->where('uri', 'chat/view')->count(),
        ];
    }

    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('chat_trial')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    private function allTables(bool $present): array
    {
        return array_fill_keys(self::TABLES, $present);
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('chat_trial');
        $migrations = count(glob(base_path('Modules/Chat/Database/Migrations/*.php')) ?: []);

        $this->assertSame($this->allTables(false), $this->tables());
        $this->assertSame(['menu' => 0, 'permissions' => 0, 'permission_types' => 0, 'records' => 0, 'ran' => 0, 'switch_rows' => 0, 'world_chat_row' => 0], $this->footprint());
        [$code, $out] = $this->runArtisan('feature:install --apply', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($this->allTables(true), $this->tables(), 'every table exists');
        $installed = $this->footprint();
        $this->assertSame($migrations, $installed['ran'], 'every migration of the module is Ran');
        $this->assertSame(3, $installed['menu'], 'the Chat section (the chat owns it) and its Chat Reports and Chat Settings pages');
        $this->assertSame(1, $installed['permissions'], 'browse-chat-report');
        $this->assertSame(1, $installed['permission_types']);
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(0, $installed['world_chat_row'], 'the world chat is not part of the chat: installing the chat leaves its menu row out');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Chat']);
        $routes = $this->routes('routes (after install)');
        $this->assertGreaterThan(15, $routes, 'the chat routes exist on the next boot');

        [$code, $out] = $this->runArtisan('feature:open', ['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $user = (int) $c->table('users')->insertGetId(['bio' => 'kept by the chat removal']);
        $c->table('chat_rooms')->insert(['user_id' => $user, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now()]);
        $rows = ['users.bio' => (string) $c->table('users')->value('bio'), 'rooms' => $c->table('chat_rooms')->count()];

        [$code, $out] = $this->runArtisan('feature:remove --apply', ['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($this->allTables(true), $this->tables(), 'the tables survive');
        $this->assertSame($rows, ['users.bio' => (string) $c->table('users')->value('bio'), 'rooms' => $c->table('chat_rooms')->count()], 'and so does every row');
        $this->assertSame($installed, $this->footprint(), 'not one menu row, permission, record or migration row was deleted');
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Chat']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');
        $this->assertSame(0, $this->routes('routes (after remove)'), 'the routes are gone on the next boot');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'control (module on): nothing hidden');

        $this->assertSame(3, $this->hiddenMenuRows(false), 'the section and the reports and settings pages are hidden while the chat is off');

        [$code, $out] = $this->runArtisan('feature:install again', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, ['users.bio' => (string) $c->table('users')->value('bio'), 'rooms' => $c->table('chat_rooms')->count()], 'and drops nothing');
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'still closed: opening is the owner\'s step');
        $this->assertSame(0, $this->hiddenMenuRows(true), 'the menu is visible again');
    }

    public function test_install_over_old_rooms_keeps_them_and_gives_them_members_and_a_sequence(): void
    {
        $this->buildTheEmptyServer();
        $old = $this->layTheOldRooms();
        $c = DB::connection('chat_trial');
        $c->table('admin_menu')->insert(['parent_id' => 0, 'order' => 99, 'title' => 'World Chat', 'icon' => 'x', 'uri' => 'chat/view', 'permission' => 'browse-group-chat', 'created_at' => now(), 'updated_at' => now()]);
        $c->table('admin_permissions')->insert(['name' => 'Browse world chat', 'slug' => 'browse-group-chat', 'created_at' => now(), 'updated_at' => now()]);
        $c->table('app_features')->insert(['slug' => 'chat_world', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $c->table('feature_panel_rows')->insert(['feature_slug' => 'chat_world', 'kind' => 'menu', 'ref_key' => 'chat/view', 'ref_id' => 1, 'created_at' => now()]);

        [$code, $out] = $this->runArtisan('feature:install over old rooms', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);

        $this->assertSame($old['messages'], $c->table('chat_messages')->where('chat_room_id', $old['room'])->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all(), 'no old message was lost');
        $this->assertSame($old['users'], $c->table('chat_room_members')->where('chat_room_id', $old['room'])->orderBy('user_id')->pluck('user_id')->map(fn ($i) => (int) $i)->all(), 'both people of the old room are members once the chat is installed');
        $this->assertSame([1, 2, 3], $c->table('chat_messages')->where('chat_room_id', $old['room'])->orderBy('id')->pluck('server_seq')->map(fn ($i) => (int) $i)->all(), 'the old messages carry a sequence once the chat is installed');
        $this->assertSame(3, (int) $c->table('chat_rooms')->where('id', $old['room'])->value('last_seq'));
        $this->assertSame(0, $c->table('admin_menu')->where('uri', 'chat/view')->count(), 'the World Chat menu row of an old server is gone');
        $this->assertSame(0, $c->table('admin_permissions')->where('slug', 'browse-group-chat')->count());
        $this->assertSame(0, $c->table('app_features')->where('slug', 'chat_world')->count());
        $this->assertSame(0, $c->table('feature_panel_rows')->where('feature_slug', 'chat_world')->count());
    }

    public function test_install_over_a_room_one_side_deleted_moves_it_to_the_member_cuts_the_history_and_drops_the_old_columns(): void
    {
        $this->buildTheEmptyServer();
        $old = $this->layTheOldRooms();
        $c = DB::connection('chat_trial');
        $this->assertTrue($c->getSchemaBuilder()->hasColumn('chat_rooms', 'user_1_deleted'), 'the old rooms table has the deleted-for-me columns');
        $c->table('chat_rooms')->where('id', $old['room'])->update(['user_1_deleted' => '2026-10-01 10:00:00']);

        [$code, $out] = $this->runArtisan('feature:install over a deleted room', ['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);

        $this->assertFalse($c->getSchemaBuilder()->hasColumn('chat_rooms', 'user_1_deleted'), 'the old column is gone once its value is on the member');
        $this->assertFalse($c->getSchemaBuilder()->hasColumn('chat_rooms', 'user_2_deleted'));
        $this->assertFalse($c->getSchemaBuilder()->hasTable('f_chat__rooms_deleted_backup'), 'and so is the backup copy');
        $this->assertTrue($c->getSchemaBuilder()->hasColumn('chat_messages', 'user_1_deleted'), 'the columns of the messages stay');
        $mine = $c->table('chat_room_members')->where('chat_room_id', $old['room'])->where('user_id', $old['users'][0])->first();
        $this->assertSame('2026-10-01 10:00:00', (string) $mine->hidden_at);
        $this->assertSame(3, (int) $mine->cleared_seq, 'the old history stays cut');
        $this->assertNull($c->table('chat_room_members')->where('chat_room_id', $old['room'])->where('user_id', $old['users'][1])->value('hidden_at'));
    }

    private function hiddenMenuRows(bool $moduleOn): int
    {
        $file = $this->dir . '/gate-statuses.json';
        file_put_contents($file, json_encode(array_merge(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true), ['Chat' => $moduleOn])));
        $default = DB::getDefaultConnection();
        DB::setDefaultConnection('chat_trial');
        $switch = DB::connection('chat_trial')->table('app_features')->where('slug', self::SLUG);
        $was = $switch->value('status');
        $switch->update(['status' => $moduleOn ? 1 : 0]);
        \Illuminate\Support\Facades\Cache::forget('app_feature_status_' . self::SLUG);
        \App\Support\FeatureSwitch::flush();
        try {
            PanelMenuGate::useDefault(null);
            $gate = new PanelMenuGate(base_path('Modules'), $file);
            $rows = DB::connection('chat_trial')->table('admin_menu')->whereIn('uri', self::MENU_URIS)->orWhere('title', 'Chat')->get();

            return $rows->filter(fn ($r) => $gate->hides((array) $r))->count();
        } finally {
            DB::connection('chat_trial')->table('app_features')->where('slug', self::SLUG)->update(['status' => $was]);
            \Illuminate\Support\Facades\Cache::forget('app_feature_status_' . self::SLUG);
            \App\Support\FeatureSwitch::flush();
            DB::setDefaultConnection($default);
            PanelMenuGate::useDefault(null);
        }
    }
}
