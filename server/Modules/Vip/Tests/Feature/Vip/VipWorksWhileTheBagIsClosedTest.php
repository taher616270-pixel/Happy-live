<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The VIP does not need the bag. On a server where the Inventory feature is off (the base's own user search still reads `packs`, so the table is there but stays EMPTY), a VIP is still bought
 * (the debit, the grant), listed, put on, taken off, handed to a friend and deleted: no item is written anywhere and nothing is worn.
 * The same level on a server that HAS the bag (the control run) does stage its frame, so "no items" above
 * is the port's Null answer and not an empty level.
 *
 * A scratch database is cloned from the test database, a child PHP process boots the real application
 * against it with Inventory switched off in a throw-away modules_statuses.json and drives the VIP the way its controllers do. The shared test
 * database is only read; both scratch databases are dropped at the end.
 */
final class VipWorksWhileTheBagIsClosedTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    private string $dir;

    /** @var list<string> */
    private array $scratch = [];

    protected function setUp(): void
    {
        try {
            parent::setUp();
        } catch (\RuntimeException $e) {
            // a class that can commit remembers the database and restores it, and only on appgo_test[_x] / appgo_suite[_x]; a setUp that threw never reaches
            // tearDown, and the kinds this class registered would stay in the static registry for the next test's boot
            self::forgetKinds();
            if (str_starts_with($e->getMessage(), 'Refusing to remember or restore the database')) {
                $this->markTestSkipped('needs a test database named appgo_test[_x] or appgo_suite[_x]: the class drives scratch databases and restores this one');
            }
            throw $e;
        }

        // the run buys the VIP (the wallet pays); the control run also needs the store to answer the bag calls
        $on = fn (string $m) => \Nwidart\Modules\Facades\Module::has($m) && \Nwidart\Modules\Facades\Module::isEnabled($m);
        if (! $on('Wallet')) {
            $this->markTestSkipped('needs the Wallet feature installed: the VIP is bought with coins');
        }
        if ($this->name() === 'test_the_control_run_with_the_bag_stages_the_frame_so_the_closed_run_proves_something' && ! $on('Mall')) {
            $this->markTestSkipped('needs the Mall feature installed: the control run has the store answer the bag');
        }

        $this->dir = sys_get_temp_dir() . '/vip-no-bag-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);

        // the statuses this run really uses: MODULES_STATUSES_FILE when the run set it, else the install's own file (the child must see the same features, the VIP among them)
        $statuses = (string) (config('modules.activators.file.statuses-file') ?: base_path('modules_statuses.json'));
        foreach (['on', 'off'] as $mode) {
            $this->makeScratch($mode);
            file_put_contents($this->dir . "/modules_statuses_{$mode}.json", json_encode(array_merge(
                json_decode((string) file_get_contents($statuses), true),
                $mode === 'off' ? ['Mall' => false] : []
            )));
        }
        file_put_contents($this->dir . '/drive.php', $this->driver());
    }

    protected function tearDown(): void
    {
        foreach ($this->scratch as $db) {
            DB::statement('DROP DATABASE IF EXISTS `' . $db . '`');
        }
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function makeScratch(string $mode): void
    {
        $source = (string) DB::connection()->getDatabaseName();
        $db = $source . '_vb' . $mode;
        $this->scratch[] = $db;
        DB::statement('DROP DATABASE IF EXISTS `' . $db . '`');
        DB::statement('CREATE DATABASE `' . $db . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            DB::statement("CREATE TABLE `{$db}`.`{$table}` LIKE `{$source}`.`{$table}`");
        }
        // `phone` is the login phone feature's column: the scratch base never has it, so the run is "base + VIP" whatever the shared database carries
        if (\Illuminate\Support\Facades\Schema::hasColumn('users', 'phone')) {
            DB::statement("ALTER TABLE `{$db}`.`users` DROP COLUMN `phone`");
        }
        foreach (['admin_roles', 'settings', 'configs', 'app_features'] as $table) {
            DB::statement("INSERT INTO `{$db}`.`{$table}` SELECT * FROM `{$source}`.`{$table}`");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }

    private function driver(): string
    {
        return <<<'PHP'
<?php
require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$out = [];
$out['bag_port'] = \App\Support\FeatureCalls::has('vip_bag.stage');
$out['packs_rows_at_start'] = DB::table('packs')->count();

$buyer = DB::table('users')->insertGetId(['coin_balance' => 1000]);
// `phone` is the login phone feature's column: a base without it has none (and the VIP's phone rule then asks nothing)
$friend = DB::table('users')->insertGetId(['coin_balance' => 0, 'uid' => 55500001] + (Schema::hasColumn('users', 'phone') ? ['phone' => '0100' . random_int(1000000, 9999999)] : []));
$vipId = DB::table('o_vips')->insertGetId(['name' => 'Gold', 'price' => 100, 'level' => 1, 'expire' => 30]);
$priv = DB::table('vip_privileges')->insertGetId(['name' => 'frame', 'type' => 4, 'created_at' => now(), 'updated_at' => now()]);
DB::table('vip_prev')->insert(['o_vip_id' => $vipId, 'o_vip_privilege_id' => $priv]);
DB::table('wares')->insert(['name' => 'vip frame', 'enable' => 1, 'get_type' => 1, 'type' => 4, 'level' => 1, 'price' => 0, 'expire' => 7, 'num' => 0, 'is_active_for_vip' => 1, 'created_at' => now(), 'updated_at' => now()]);

$svc = $app->make(Modules\Vip\Services\Api\VipService::class);
$req = fn (int $uid, array $data) => tap(Request::create('/x', 'POST', $data), fn ($r) => $r->setUserResolver(fn () => User::find($uid)));

$svc->buyVip($req($buyer, ['vip_id' => $vipId, 'qty' => 1]));
$out['di_after_buy'] = (int) DB::table('users')->where('id', $buyer)->value('coin_balance');
$held = DB::table('users_vips')->where('user_id', $buyer)->first();
$out['grants'] = DB::table('users_vips')->where('user_id', $buyer)->count();
$out['staged_items'] = DB::table('packs')->where('vip_user_id', $held->id)->count();

// hand the unopened subscription to a friend
$svc->sendVip($req($buyer, ['vip_id' => $held->id, 'to_user_id' => $friend]));
$out['owner_after_send'] = (int) DB::table('users_vips')->where('id', $held->id)->value('user_id') === $friend ? 'friend' : 'buyer';

// the friend switches it on, then off
$svc->userVip($req($friend, ['vip_id' => $held->id, 'type' => 1]));
$out['on'] = (int) DB::table('users_vips')->where('id', $held->id)->value('is_used');
$out['items_when_on'] = DB::table('packs')->where('vip_user_id', $held->id)->where('is_used', 1)->count();
$svc->userVip($req($friend, ['vip_id' => $held->id, 'type' => 0]));
$out['off'] = (int) DB::table('users_vips')->where('id', $held->id)->value('is_used');
$out['items_when_off'] = DB::table('packs')->where('vip_user_id', $held->id)->where('is_used', 1)->count();

// the lists
$out['list'] = count($svc->vipList()['o_vips']);
$out['user_list'] = count($svc->vipUserList($friend)['o_vips']);

// the panel's row action deletes the subscription
(new Modules\Vip\Admin\Actions\DeleteUserVipAction())->handle(Modules\Vip\Entities\UserVip::find($held->id), Request::create('/x', 'POST'));
$out['deleted'] = DB::table('users_vips')->where('id', $held->id)->whereNull('deleted_at')->count() === 0;

$out['packs_rows_at_end'] = DB::table('packs')->count();

echo '@@' . json_encode($out) . '@@';
PHP;
    }

    /** @return array<string,mixed> */
    private function drive(string $mode): array
    {
        $db = (string) DB::connection()->getDatabaseName() . '_vb' . $mode;
        $p = new Process([PHP_BINARY, $this->dir . '/drive.php', base_path()], base_path(), [
            'DB_DATABASE' => $db,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . "/modules_statuses_{$mode}.json",
        ], null, 300);
        $p->run();
        $raw = $p->getOutput() . $p->getErrorOutput();
        $this->assertSame(0, $p->getExitCode(), $raw);
        $this->assertSame(1, preg_match('/@@(.*)@@/s', $raw, $m), $raw);

        return json_decode($m[1], true);
    }

    public function test_the_vip_is_bought_used_handed_over_and_deleted_on_a_server_without_the_bag(): void
    {
        $out = $this->drive('off');

        $this->assertFalse($out['bag_port'], 'nobody answers the bag calls');
        $this->assertSame(0, $out['packs_rows_at_start']);

        $this->assertSame(900, $out['di_after_buy'], 'the VIP is paid for');
        $this->assertSame(1, $out['grants'], 'and granted');
        $this->assertSame(0, $out['staged_items'], 'with no item written anywhere');
        $this->assertSame('friend', $out['owner_after_send'], 'handed over');
        $this->assertSame(1, $out['on'], 'switched on');
        $this->assertSame(0, $out['items_when_on']);
        $this->assertSame(0, $out['off'], 'and off');
        $this->assertSame(1, $out['list']);
        $this->assertSame(1, $out['user_list']);
        $this->assertTrue($out['deleted']);
        $this->assertSame(0, $out['packs_rows_at_end'], 'not one pack was written, worn or touched');
    }

    public function test_the_control_run_with_the_bag_stages_the_frame_so_the_closed_run_proves_something(): void
    {
        $out = $this->drive('on');

        $this->assertTrue($out['bag_port'], 'the store answers the bag calls');
        $this->assertSame(1, $out['grants']);
        $this->assertSame(1, $out['staged_items'], 'the level carries one frame and the bag staged it');
        $this->assertSame(1, $out['items_when_on'], 'worn while the VIP is on');
        $this->assertSame(0, $out['items_when_off'], 'and taken off with it');
    }
}
