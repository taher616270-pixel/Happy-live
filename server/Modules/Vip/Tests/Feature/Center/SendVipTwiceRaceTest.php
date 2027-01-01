<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Center;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Support\TwoProcessRace;
use Tests\TestCase;

/**
 * Adam's finding: the same bag subscription sent to two different people in the same instant. Both requests pass the first read (which takes no
 * lock); only the check made again under the row lock stops the second. Real committed rows and two real PHP processes released together once
 * both have read the row, so no DatabaseTransactions (it would put both on one connection and hide the race).
 */
final class SendVipTwiceRaceTest extends TestCase
{
    /** @var list<int> */
    private array $userIds = [];

    private ?int $levelId = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL row locks');
        }
        foreach (['users_vips', 'o_vips', 'vip_gift_logs'] as $t) {
            if (! \Illuminate\Support\Facades\Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing");
            }
        }
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('vip_gift_logs')->whereIn('sender_id', $this->userIds)->delete();
            DB::table('users_vips')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        if ($this->levelId) {
            DB::table('o_vips')->where('id', $this->levelId)->delete();
        }
        parent::tearDown();
    }

    private function newUser(): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        $this->userIds[] = $u->id;

        return $u;
    }

    public function test_one_bag_subscription_sent_to_two_people_at_once_goes_to_one_and_is_logged_once(): void
    {
        $this->levelId = (int) DB::table('o_vips')->insertGetId(['name' => 'RACE-998', 'level' => 998, 'price' => 1000, 'expire' => 30, 'img' => 'x.png', 'created_at' => now(), 'updated_at' => now()]);
        $a = $this->newUser();
        $b = $this->newUser();
        $c = $this->newUser();

        for ($round = 0; $round < 3; $round++) {
            DB::table('vip_gift_logs')->where('sender_id', $a->id)->delete();
            DB::table('users_vips')->whereIn('user_id', [$a->id, $b->id, $c->id])->delete();
            $row = (int) DB::table('users_vips')->insertGetId([
                'user_id' => $a->id, 'vip_id' => $this->levelId, 'level' => 998, 'type' => 1, 'qty' => 1, 'days' => 30, 'expire' => null,
                'is_used' => 0, 'using' => 0, 'num_used' => 0, 'dash_user_id' => 0, 'receive_type' => 'qa', 'created_at' => now(), 'updated_at' => now(),
            ]);

            $r = TwoProcessRace::run(
                dirname(__DIR__, 2) . '/Support/send_vip_race_worker.php',
                [$a->id, $row, $b->id, '{barrier}'],
                [$a->id, $row, $c->id, '{barrier}'],
                1,
                ['ready' => true],
            )[0];
            $outs = [$r['a']['out'], $r['b']['out']];

            $this->assertSame(1, count(array_filter($outs, fn ($o) => $o === 'ok')), "round {$round}: " . json_encode($outs) . ' ' . $r['a']['stderr'] . $r['b']['stderr']);
            $this->assertSame(1, DB::table('vip_gift_logs')->where('user_vip_id', $row)->count(), 'one history line for one gift');
            $this->assertContains((int) DB::table('users_vips')->where('id', $row)->value('user_id'), [$b->id, $c->id]);
        }
    }
}
