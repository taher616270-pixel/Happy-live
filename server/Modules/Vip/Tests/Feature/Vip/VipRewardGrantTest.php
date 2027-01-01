<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Models\User;
use Modules\Vip\Admin\Selectables\OVips;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSpec;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\Levels\Entities\RewardLevelInterval;
use Modules\Levels\Entities\WinnerLevelInterval;
use Modules\Levels\Jobs\RewardWinnerLevelInterval;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Services\VipRewardGrant;
use Tests\TestCase;

/**
 * K1 (the VIP side): a level reward of type vip is GIVEN - a row in users_vips - because the VIP feature registers its granter on
 * the reward port, its picker on the level-reward form and its `vip` relation on the reward row. Without the registration the
 * reward is skipped (the port answers "no granter"), which is exactly what these tests are red on.
 */
final class VipRewardGrantTest extends TestCase
{
    use \Modules\Vip\Tests\Support\NeedsTables;

    protected function setUp(): void
    {
        parent::setUp();
        $this->needsTables('level_intervals');
    }

    use DatabaseTransactions;

    private function ovip(): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'level' => random_int(300, 400), 'name' => 'k1-vip-' . uniqid(), 'price' => 100, 'expire' => 30, 'img' => 'ovip/k1.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_vip_feature_registers_its_granter_and_picker(): void
    {
        $this->assertInstanceOf(VipRewardGrant::class, app(RewardGrant::class)->for('vip'));
        $this->assertSame(['label' => 'vips', 'selectable' => OVips::class, 'field' => 'target2'], app(RewardPickers::class)->for('vip'));
    }

    /** the relation is registered on the reward row of the levels feature, only when that feature is there: judged where it is installed */
    public function test_the_vip_feature_registers_its_relation_on_the_level_reward_row(): void
    {
        if (! (\Nwidart\Modules\Facades\Module::has('Levels') && \Nwidart\Modules\Facades\Module::isEnabled('Levels'))) {
            $this->markTestSkipped('needs the Levels feature installed: the reward row is its entity, and the relation is registered on it only then');
        }

        $id = $this->ovip();
        $row = new RewardLevelInterval(['type' => 'vip', 'target' => $id]);
        $this->assertTrue($row->isRelation('vip'));
        $this->assertSame($id, (int) $row->vip->id);
    }

    public function test_the_port_gives_the_vip_for_real_and_reports_what_it_did(): void
    {
        $user = User::factory()->create();
        $id = $this->ovip();
        $granter = new VipRewardGrant();
        $spec = new RewardSpec('vip', $id, RewardDuration::days(7));

        $this->assertNull($granter->check($spec));
        $this->assertNotNull($granter->check(new RewardSpec('vip', 999999999, RewardDuration::days(7))), 'a vip level that does not exist is refused up front');

        $outcome = $granter->grant($user->id, $spec, $this->origin());

        $this->assertTrue($outcome->isGranted());
        $this->assertTrue(UserVip::where('user_id', $user->id)->where('vip_id', $id)->exists());
    }

    public function test_a_vip_that_cannot_be_given_is_skipped_with_an_error_log_not_in_silence(): void
    {
        $user = User::factory()->create();
        $id = (int) DB::table('o_vips')->insertGetId([
            'level' => random_int(300, 400), 'name' => 'k1-vip-nodur', 'price' => 100, 'expire' => 0, 'img' => 'x.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        Log::spy();

        $outcome = (new VipRewardGrant())->grant($user->id, new RewardSpec('vip', $id, RewardDuration::productDefault()), $this->origin());

        $this->assertFalse($outcome->isGranted());
        $this->assertFalse(UserVip::where('user_id', $user->id)->exists());
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'vip reward was not given'))->once();
    }

    /** the write has happened (the row exists) when the database ends the transaction: the engine's savepoint takes it back */
    private function dieAfterTheRowWith(int $mysqlCode): void
    {
        $pdo = new \PDOException('SQLSTATE[HY000]: ' . $mysqlCode);
        $pdo->errorInfo = ['HY000', $mysqlCode, 'simulated'];
        Event::listen('eloquent.created: ' . UserVip::class, function () use ($pdo) {
            throw new \Illuminate\Database\QueryException('mysql', 'insert into users_vips', [], $pdo);
        });
    }

    /** @return array<string, array{int}> */
    public static function concurrencyCodes(): array
    {
        return ['deadlock 1213' => [1213], 'lock wait timeout 1205' => [1205]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('concurrencyCodes')]
    public function test_a_deadlock_or_lock_timeout_is_thrown_not_answered_skipped(int $code): void
    {
        $user = User::factory()->create();
        $id = $this->ovip();
        $messages = DB::table('official_messages')->where('user_id', $user->id)->count();
        $this->dieAfterTheRowWith($code);

        try {
            (new VipRewardGrant())->grant($user->id, new RewardSpec('vip', $id, RewardDuration::days(7)), $this->origin());
            $thrown = null;
        } catch (\Illuminate\Database\QueryException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'the concurrency error was swallowed and answered as skipped');
        $this->assertSame($code, (int) $thrown->errorInfo[1]);
        $this->assertFalse(UserVip::where('user_id', $user->id)->exists(), 'a vip row stands after the write died');
        $this->assertSame($messages, DB::table('official_messages')->where('user_id', $user->id)->count());
    }

    /** inside a caller's transaction Laravel throws DeadlockException (a PDOException, not a QueryException): the branch that runs in production */
    public function test_laravels_deadlock_exception_from_the_write_goes_out_to_the_caller(): void
    {
        $user = User::factory()->create();
        $id = $this->ovip();
        Event::listen('eloquent.created: ' . UserVip::class, function () {
            throw new \Illuminate\Database\DeadlockException('Deadlock found when trying to get lock', 1213, new \PDOException('SQLSTATE[40001]'));
        });
        Log::spy();

        try {
            (new VipRewardGrant())->grant($user->id, new RewardSpec('vip', $id, RewardDuration::days(7)), $this->origin());
            $thrown = null;
        } catch (\Illuminate\Database\DeadlockException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'the DeadlockException was swallowed and answered as skipped');
        // no row assertion: inside a caller's transaction Laravel does not roll a savepoint back on a deadlock, the caller's whole transaction is what ends
        Log::shouldNotHaveReceived('error');
    }

    public function test_any_other_database_error_is_still_logged_and_skipped(): void
    {
        $user = User::factory()->create();
        $id = $this->ovip();
        $this->dieAfterTheRowWith(1062);
        Log::spy();

        $outcome = (new VipRewardGrant())->grant($user->id, new RewardSpec('vip', $id, RewardDuration::days(7)), $this->origin());

        $this->assertFalse($outcome->isGranted());
        $this->assertFalse(UserVip::where('user_id', $user->id)->exists());
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains($m, 'vip reward was not given'))->once();
    }

    private function origin(): GrantOrigin
    {
        return new class implements GrantOrigin {
            public function value(): string
            {
                return 'level-reward';
            }
        };
    }

    public function test_the_level_interval_job_gives_the_vip_through_the_registered_granter(): void
    {
        $user = User::factory()->create();
        $id = $this->ovip();
        $intervalId = DB::table('level_intervals')->insertGetId(['name' => 'k1-vip-only', 'min' => 1, 'max' => 100, 'type' => 9303, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('reward_level_intervals')->insert(['level_interval_id' => $intervalId, 'type' => 'vip', 'target' => $id, 'expire' => 7, 'created_at' => now(), 'updated_at' => now()]);

        (new RewardWinnerLevelInterval($user->id, 5, 9303))->handle();

        $this->assertTrue(UserVip::where('user_id', $user->id)->where('vip_id', $id)->exists(), 'the vip level was skipped');
        $this->assertSame(['vip'], WinnerLevelInterval::where('user_id', $user->id)->pluck('type')->all());
    }

    public function test_the_labels_name_the_vip_for_the_reward_report(): void
    {
        $id = $this->ovip();
        $label = (new VipRewardGrant())->labels([$id, 999999999])[$id] ?? null;

        $this->assertSame(OVip::find($id)->name, $label['name']);
        $this->assertSame('ovip/k1.png', $label['image']);
        $this->assertArrayNotHasKey(999999999, (new VipRewardGrant())->labels([$id, 999999999]));
    }
}
