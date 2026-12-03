<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature\Vip;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The VIP does not need the levels. On a server that never had the levels feature (the module is off AND not one of its seven
 * tables exists) a VIP is still bought (the debit, the grant, the exp step that is a no-op), listed and put on.
 *
 * A scratch database is cloned from the test database without the levels' tables, a child PHP process boots the real application
 * against it with Levels switched off in a throw-away modules_statuses.json, and the VIP service is driven the way its controller
 * drives it. The shared test database is only read. The scratch database is dropped at the end.
 */
final class VipWorksWhileLevelsAreClosedTest extends TestCase
{
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private const LEVEL_TABLES = ['level_tiers', 'change_level_histories', 'level_intervals', 'reward_level_intervals', 'winner_level_intervals'];

    private string $scratch;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
        $source = (string) DB::connection()->getDatabaseName();
        $this->scratch = $source . '_vl';
        $this->dir = sys_get_temp_dir() . '/vip-no-levels-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);

        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        DB::statement('CREATE DATABASE `' . $this->scratch . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'") as $row) {
            $table = (string) array_values((array) $row)[0];
            if (! in_array($table, self::LEVEL_TABLES, true)) {
                DB::statement("CREATE TABLE `{$this->scratch}`.`{$table}` LIKE `{$source}`.`{$table}`");
            }
        }
        foreach (['admin_roles' => '1=1', 'settings' => '1=1', 'configs' => '1=1', 'app_features' => '1=1'] as $table => $where) {
            DB::statement("INSERT INTO `{$this->scratch}`.`{$table}` SELECT * FROM `{$source}`.`{$table}` WHERE {$where}");
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        file_put_contents($this->dir . '/modules_statuses.json', json_encode(array_merge(
            json_decode((string) file_get_contents(base_path('modules_statuses.json')), true),
            ['Levels' => false]
        )));
        file_put_contents($this->dir . '/drive.php', <<<'PHP'
<?php
require $argv[1] . '/vendor/autoload.php';
$app = require $argv[1] . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

$out = [];
$out['levels_provider_loaded'] = isset($app->getLoadedProviders()['Modules\Levels\Providers\LevelsServiceProvider']);
$out['exp_port'] = \App\Support\FeatureCalls::call('levels.award_exp', 'nobody', 1, 'wealth', 'x.y', 10, 'k1');
$out['reader_port'] = $app->bound(Modules\Levels\Contracts\UserLevelReader::class);
$out['level_tables'] = array_map(fn ($t) => Schema::hasTable($t), ['level_tiers', 'level_intervals']);
$out['tiers_call'] = App\Support\FeatureCalls::has('levels.card');
$out['grouped'] = count(\App\Support\FeatureCalls::call('levels.card', [], 'ladders'));

$uid = DB::table('users')->insertGetId(['coin_balance' => 1000, 'diamond_balance' => 0]);
$vipId = DB::table('o_vips')->insertGetId(['name' => 'Gold', 'price' => 100, 'level' => 1, 'expire' => 30]);
$user = User::find($uid);
$out['card'] = [\App\Support\FeatureCalls::call('levels.card', ['sender_per' => 1.0], 'center', $user)['sender_per'], \App\Support\FeatureCalls::call('levels.card', 1.0, 'per', $user), \App\Support\FeatureCalls::call('levels.card', ['receiver_img' => '', 'sender_img' => ''], 'search', $user)];

$buy = Request::create('/x', 'POST', ['vip_id' => $vipId, 'qty' => 1]);
$buy->setUserResolver(fn () => $user);
$svc = $app->make(Modules\Vip\Services\Api\VipService::class);
$svc->buyVip($buy);
$out['di_after_buy'] = (int) DB::table('users')->where('id', $uid)->value('coin_balance');
$out['grants'] = DB::table('users_vips')->where('user_id', $uid)->count();

$out['list'] = count($svc->vipList()['o_vips']);
$out['user_list'] = count($svc->vipUserList($uid)['o_vips']);

$held = DB::table('users_vips')->where('user_id', $uid)->first();
$use = Request::create('/x', 'POST', ['vip_id' => $held->id, 'type' => 1]);
$use->setUserResolver(fn () => User::find($uid));
$svc->userVip($use);
$out['used'] = (int) DB::table('users_vips')->where('id', $held->id)->value('is_used');

echo '@@' . json_encode($out) . '@@';
PHP);
    }

    protected function tearDown(): void
    {
        DB::statement('DROP DATABASE IF EXISTS `' . $this->scratch . '`');
        foreach (glob($this->dir . '/*') ?: [] as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_buy_list_and_use_work_on_a_server_without_the_levels(): void
    {
        $p = new Process([PHP_BINARY, $this->dir . '/drive.php', base_path()], base_path(), [
            'DB_DATABASE' => $this->scratch,
            'APP_ENV' => 'testing',
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $this->dir . '/modules_statuses.json',
        ], null, 300);
        $p->run();
        $raw = $p->getOutput() . $p->getErrorOutput();
        $this->assertSame(0, $p->getExitCode(), $raw);
        $this->assertSame(1, preg_match('/@@(.*)@@/s', $raw, $m), $raw);
        $out = json_decode($m[1], true);

        $this->assertFalse($out['levels_provider_loaded'], 'the levels provider is not booted');
        $this->assertSame('nobody', $out['exp_port'], 'nobody answers levels.award_exp: the asker keeps its own default');
        $this->assertFalse($out['reader_port'], 'no reader is bound without the levels');
        $this->assertSame([false, false], $out['level_tables'], 'not one level table exists on this server');
        $this->assertFalse($out['tiers_call']);
        $this->assertSame(0, $out['grouped'], 'no ladders without the levels');
        $this->assertSame([1, 1, ['receiver_img' => '', 'sender_img' => '']], $out['card'], 'every asker answers its own closed card: a full bar, no images');

        $this->assertSame(900, $out['di_after_buy'], 'the VIP is paid for');
        $this->assertSame(1, $out['grants'], 'and granted');
        $this->assertSame(1, $out['list']);
        $this->assertSame(1, $out['user_list']);
        $this->assertSame(1, $out['used'], 'and put on');
    }
}
