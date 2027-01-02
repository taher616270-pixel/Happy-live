<?php

declare(strict_types=1);

namespace Modules\Family\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Modules\Family\Services\FamilyNotifications;
use Modules\Family\Tests\Support\BaseFactoryColumns;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The families as a feature, through the REAL commands on an empty server (the pattern of InvitationInstallRemoveTest).
 *
 * A scratch database is cloned from the test database's structure (every base table, none of the four family tables, no
 * migration row of the module), the real artisan commands run against it with the module switched off in a throw-away
 * modules_statuses.json, and each promise is read back from that database:
 *
 *   feature:install   the 4 tables, the module's migrations as Ran, a CLOSED switch
 *   feature:remove    the module off, the switch closed - every table and every row still there
 *   feature:install   again: no migration, no new row, nothing dropped
 *
 * and an upgrade from 1.1.124, which had neither the refusal nor the deletion message:
 *
 *   feature:upgrade   the two messages planted, a message the admin edited left as it is, and a refusal over HTTP tells the user
 *
 * The shared test database is only read. The scratch database is dropped at the end.
 */
final class FamilyInstallRemoveTest extends TestCase
{
    use BaseFactoryColumns;

    private const SLUG = 'families';

    private const TABLES = ['families', 'family_user', 'family_levels', 'family_ranks'];

    private string $scratch;

    private string $dir;

    private string $source;

    private string $connection;

    protected function setUp(): void
    {
        parent::setUp();
        $this->connection = DB::getDefaultConnection();
        $this->source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $this->source . '_fm';
        $this->dir = sys_get_temp_dir() . '/families-trial-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection($this->connection);
        DB::purge('fm');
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

    /** @return list<string> the module's migration names */
    private function mine(): array
    {
        return array_map(fn ($f) => basename($f, '.php'), glob(base_path('Modules/Family/Database/Migrations/*.php')) ?: []);
    }

    private function buildTheEmptyServer(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $s = '`' . $this->scratch . '`';
        $src = '`' . $this->source . '`';
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (in_array($table, self::TABLES, true)) {
                continue;
            }
            DB::statement("CREATE TABLE {$s}.`{$table}` LIKE {$src}.`{$table}`");
        }
        $in = "'" . implode("','", $this->mine()) . "'";
        foreach (['migrations' => "migration NOT IN ({$in})", 'admin_roles' => '1=1', 'settings' => '1=1', 'configs' => '1=1', 'app_features' => "slug <> '" . self::SLUG . "'"] as $table => $where) {
            DB::statement("INSERT INTO {$s}.`{$table}` SELECT * FROM {$src}.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        config(['database.connections.fm' => array_merge(config('database.connections.' . config('database.default')), ['database' => $this->scratch])]);
        DB::purge('fm');
        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Family' => false]
        )));
    }

    /** @return array{0:int,1:string} */
    private function runArtisan(array $args): array
    {
        $p = new Process(array_merge([PHP_BINARY, base_path('artisan')], $args), base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 300);
        $p->run();

        return [$p->getExitCode() ?? 1, (string) preg_replace('/^.*DEPRECATED.*$/m', '', $p->getOutput() . $p->getErrorOutput())];
    }

    /** @return array<string,bool> */
    private function tables(): array
    {
        $out = [];
        foreach (self::TABLES as $t) {
            $out[$t] = DB::connection('fm')->getSchemaBuilder()->hasTable($t);
        }

        return $out;
    }

    private function footprint(): array
    {
        $c = DB::connection('fm');

        return [
            'ran' => $c->table('migrations')->whereIn('migration', $this->mine())->count(),
            'switch_rows' => $c->table('app_features')->where('slug', self::SLUG)->count(),
        ];
    }

    public function test_install_open_remove_and_install_again_on_an_empty_server(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('fm');
        $none = array_fill_keys(self::TABLES, false);
        $all = array_fill_keys(self::TABLES, true);

        $this->assertSame($none, $this->tables());
        $this->assertSame(['ran' => 0, 'switch_rows' => 0], $this->footprint());

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('will be created CLOSED', $out);
        $this->assertSame($none, $this->tables(), 'a dry-run creates nothing');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the four tables exist');
        $installed = $this->footprint();
        $this->assertSame(count($this->mine()), $installed['ran']);
        $this->assertSame(1, $installed['switch_rows']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'installed CLOSED');
        $this->assertTrue(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Family']);

        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertSame(1, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'));
        $c->table('families')->insert(['name' => 'F', 'user_id' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $rows = $c->table('families')->count();

        [$code, $out] = $this->runArtisan(['feature:remove', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($all, $this->tables(), 'the tables survive');
        $this->assertSame($rows, $c->table('families')->count(), 'and so does every row');
        $this->assertSame($installed, $this->footprint());
        $this->assertFalse(json_decode((string) file_get_contents($this->dir . '/modules_statuses.json'), true)['Family']);
        $this->assertSame(0, (int) $c->table('app_features')->where('slug', self::SLUG)->value('status'), 'the switch is closed');

        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('0 pending migration(s)', $out);
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        $this->assertSame($installed, $this->footprint(), 'a second install adds no row anywhere');
        $this->assertSame($rows, $c->table('families')->count(), 'and drops nothing');
        [, $out] = $this->runArtisan(['migrate', '--pretend', '--force']);
        $this->assertStringContainsString('Nothing to migrate', $out);
    }

    public function test_an_upgrade_from_1_1_124_plants_the_two_new_messages_and_leaves_an_edited_one_as_it_is(): void
    {
        $this->buildTheEmptyServer();
        $c = DB::connection('fm');
        [$code, $out] = $this->runArtisan(['feature:install', self::SLUG, '--apply', '--force']);
        $this->assertSame(0, $code, $out);
        [$code, $out] = $this->runArtisan(['feature:open', self::SLUG]);
        $this->assertSame(0, $code, $out);

        // the server as 1.1.124 left it: no refusal or deletion message, and the admin reworded the acceptance
        $new = ['families.request_refused', 'families.deleted'];
        $c->table('notification_templates')->whereIn('key', $new)->delete();
        $this->assertSame(0, $c->table('notification_templates')->whereIn('key', $new)->count());
        $edited = 'Welcome to {family}, as our admin wrote it';
        $c->table('notification_templates')->where('key', 'families.request_accepted')->update(['body' => $edited]);
        $versions = $this->dir . '/modules_statuses_versions.json';
        file_put_contents($versions, json_encode(array_merge(json_decode((string) @file_get_contents($versions), true) ?: [], [self::SLUG => '1.1.124'])));

        [$code, $out] = $this->runArtisan(['feature:upgrade', self::SLUG, '--apply']);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('plants  notification families.request_refused', $out);
        $this->assertStringContainsString('plants  notification families.deleted', $out);
        $this->assertSame(2, $c->table('notification_templates')->whereIn('key', $new)->count(), 'the two messages are planted');
        $this->assertSame($edited, $c->table('notification_templates')->where('key', 'families.request_accepted')->value('body'), 'the edited one is left as it is');
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Family/feature.json')), true);
        $this->assertSame($manifest['version'], json_decode((string) file_get_contents($versions), true)[self::SLUG]);

        // and on that server, refusing a join request tells the user
        DB::setDefaultConnection('fm');
        Cache::flush();
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'x'], 200)]);
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $hasUid = \App\Support\Identity\UserNumber::hasUid();
        $owner = User::factory()->create(['lan' => 'en'] + ($hasUid ? ['uid' => (string) random_int(10000000, 99999999)] : []));
        $asker = User::factory()->create(['lan' => 'en'] + ($hasUid ? ['uid' => (string) random_int(10000000, 99999999)] : []));
        $familyId = $c->table('families')->insertGetId(['name' => 'upgraded', 'introduce' => 'x', 'notice' => 'y', 'user_id' => $owner->id, 'num' => 20, 'image' => '', 'created_at' => now(), 'updated_at' => now()]);
        $c->table('family_user')->insert(['user_id' => $owner->id, 'family_id' => $familyId, 'user_type' => 2, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $c->table('users')->where('id', $owner->id)->update(['family_id' => $familyId]);
        $requestId = $c->table('family_user')->insertGetId(['user_id' => $asker->id, 'family_id' => $familyId, 'user_type' => 0, 'status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs($owner->fresh());

        $this->postJson('/api/families/take_action', ['req_id' => $requestId, 'status' => 2])->assertOk()->assertJson(['success' => true]);

        $this->assertSame(0, $c->table('family_user')->where('id', $requestId)->count());
        $this->assertSame(
            ['Your request to join family upgraded was not accepted'],
            $c->table('official_messages')->where('user_id', $asker->id)->where('notification_type', FamilyNotifications::MEMBERSHIP)->pluck('content')->map(fn ($t) => (string) $t)->all()
        );
    }
}
