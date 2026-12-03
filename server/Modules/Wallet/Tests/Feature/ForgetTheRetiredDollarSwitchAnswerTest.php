<?php

namespace Modules\Wallet\Tests\Feature;

use App\Features\UpgradeTasks;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Wallet\Database\UpgradeTasks\CloseTheRetiredDollarWalletSwitch;
use Modules\Wallet\Database\UpgradeTasks\ForgetTheRetiredDollarSwitchAnswer;
use Tests\TestCase;

/**
 * The task that closed the 'wallet_dollars' row wrote through the query builder, so a server that ran it kept the cached answer "open".
 * The follow-up forgets that answer (once, declared after the first task) and writes nothing to the table.
 */
final class ForgetTheRetiredDollarSwitchAnswerTest extends TestCase
{
    use DatabaseTransactions;

    private const KEY = 'app_feature_status_wallet_dollars';

    protected function setUp(): void
    {
        parent::setUp();
        if (! Schema::hasTable('app_features')) {
            $this->markTestSkipped('app_features is not here');
        }
        DB::table('app_features')->where('slug', 'wallet_dollars')->delete();
    }

    protected function tearDown(): void
    {
        Cache::forget(self::KEY);
        parent::tearDown();
    }

    public function test_a_stale_open_answer_is_forgotten_and_the_row_is_untouched(): void
    {
        DB::table('app_features')->insert(['name' => 'Wallet Dollars Feature', 'slug' => 'wallet_dollars', 'status' => 0, 'created_at' => '2026-01-01 00:00:00', 'updated_at' => '2026-01-01 00:00:00']);
        Cache::put(self::KEY, true, 3600);

        $this->assertSame(1, (new ForgetTheRetiredDollarSwitchAnswer())->run());

        $this->assertFalse(Cache::has(self::KEY), 'the cached answer is gone');
        $this->assertSame('2026-01-01 00:00:00', (string) DB::table('app_features')->where('slug', 'wallet_dollars')->value('updated_at'), 'the table is not written');
    }

    public function test_a_server_with_no_such_row_is_not_touched(): void
    {
        Cache::put(self::KEY, true, 3600);

        $this->assertSame(0, (new ForgetTheRetiredDollarSwitchAnswer())->run());
        $this->assertTrue(Cache::has(self::KEY));
    }

    public function test_it_is_declared_after_the_task_it_follows(): void
    {
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Wallet/feature.json')), true);
        $declared = UpgradeTasks::declared($manifest);

        $this->assertSame([CloseTheRetiredDollarWalletSwitch::class, ForgetTheRetiredDollarSwitchAnswer::class], $declared);
    }
}
