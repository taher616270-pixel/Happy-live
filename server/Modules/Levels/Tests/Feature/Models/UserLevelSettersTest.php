<?php

namespace Modules\Levels\Tests\Feature\Models;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

#[\PHPUnit\Framework\Attributes\Group('needs:PaymentGateways')]
#[\PHPUnit\Framework\Attributes\Group('needs:LevelsCharge')]
final class UserLevelSettersTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('PaymentGateways', 'LevelsCharge');
    }

    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private function harvest(): array
    {
        foreach ([1 => 1, 2 => 2] as $type => $scale) {
            LevelTier::query()->where('type', $type)->delete();
            foreach ([[1, 10 * $scale], [2, 100 * $scale], [3, 1000.5 * $scale]] as [$level, $exp]) {
                LevelTier::query()->create(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => 'x', 'di' => 0, 'co' => 0]);
            }
        }
        LevelTier::query()->where('type', 5)->delete();
        foreach ([[1, 1000], [2, 10000], [3, 50000]] as [$level, $exp]) {
            LevelTier::query()->create(['type' => 5, 'level' => $level, 'exp' => $exp, 'img' => 'x', 'di' => 0, 'co' => 0]);
        }
        LevelTier::flushLevelCaches();
        $out = [];
        foreach ([0, 1, 2, 3, 2.5, 99] as $v) {
            $u = new User();
            $u->setRawAttributes(['sender_level' => 1, 'received_level' => 1, 'charge_level' => 1, 'sub_charger_level' => 0, 'total_diamond_send' => 7, 'total_diamond_received' => 9, 'total_charge_coins' => 5], true);
            $u->total_sender_level = (float) $v;
            $u->total_received_level = (float) $v;
            $u->total_charge_level = (float) $v;
            $out[(string) $v] = array_intersect_key($u->getAttributes(), array_flip(['sender_level', 'sub_sender_level', 'sub_sender_num', 'received_level', 'sub_receiver_level', 'sub_receiver_num', 'sub_charger_level', 'sub_charger_coins']));
        }

        return $out;
    }

    /** values harvested from the parent commit (the setters reading LevelTier directly), tiers 1/2/3 = exp 10/100/1000.5 (received) and twice that (sender), charge tiers = the seeded ladder */
    private const WANT = [
        '0' => ['sender_level' => 0, 'received_level' => 0, 'sub_charger_level' => -1, 'sub_sender_level' => 0, 'sub_sender_num' => -7, 'sub_receiver_level' => 0, 'sub_receiver_num' => -9, 'sub_charger_coins' => -5],
        '1' => ['sender_level' => 1, 'received_level' => 1, 'sub_charger_level' => 0, 'sub_sender_level' => 0, 'sub_sender_num' => 13, 'sub_receiver_level' => 0, 'sub_receiver_num' => 1, 'sub_charger_coins' => 995],
        '2' => ['sender_level' => 2, 'received_level' => 2, 'sub_charger_level' => 1, 'sub_sender_level' => 0, 'sub_sender_num' => 193, 'sub_receiver_level' => 0, 'sub_receiver_num' => 91, 'sub_charger_coins' => 9995],
        '3' => ['sender_level' => 3, 'received_level' => 3, 'sub_charger_level' => 2, 'sub_sender_level' => 0, 'sub_sender_num' => 1994, 'sub_receiver_level' => 0, 'sub_receiver_num' => 992, 'sub_charger_coins' => 49995],
        // a level with a fraction matches no tier: exp 0, never the tier below it
        '2.5' => ['sender_level' => 2.5, 'received_level' => 2.5, 'sub_charger_level' => 1.5, 'sub_sender_level' => 0, 'sub_sender_num' => -7, 'sub_receiver_level' => 0, 'sub_receiver_num' => -9, 'sub_charger_coins' => -5],
        // a level that is not on the ladder: exp 0
        '99' => ['sender_level' => 99, 'received_level' => 99, 'sub_charger_level' => 98, 'sub_sender_level' => 0, 'sub_sender_num' => -7, 'sub_receiver_level' => 0, 'sub_receiver_num' => -9, 'sub_charger_coins' => -5],
    ];

    public function test_the_three_level_setters_write_the_numbers_they_always_wrote(): void
    {
        foreach ($this->harvest() as $value => $got) {
            $this->assertEquals(self::WANT[$value], $got, "total_*_level = {$value}");
        }
    }

    /** two rows for one level: the setters take the higher exp, as the parent's ORDER BY exp DESC LIMIT 1 did */
    public function test_a_level_listed_twice_uses_the_higher_exp(): void
    {
        foreach ([1, 2] as $type) {
            LevelTier::query()->where('type', $type)->delete();
            foreach ([[2, 100], [2, 300 / $type]] as [$level, $exp]) {
                LevelTier::query()->create(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => 'x', 'di' => 0, 'co' => 0]);
            }
        }
        LevelTier::flushLevelCaches();

        $u = new User();
        $u->setRawAttributes(['sender_level' => 1, 'received_level' => 1, 'charge_level' => 1, 'sub_charger_level' => 0, 'total_diamond_send' => 7, 'total_diamond_received' => 9, 'total_charge_coins' => 5], true);
        $u->total_sender_level = 2.0;
        $u->total_received_level = 2.0;

        $this->assertEquals(150 - 7, $u->sub_sender_num, 'sender: tiers 100 and 150 at level 2');
        $this->assertEquals(300 - 9, $u->sub_receiver_num, 'receiver: tiers 100 and 300 at level 2');
    }
}
