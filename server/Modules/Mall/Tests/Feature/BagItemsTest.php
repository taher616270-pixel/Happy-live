<?php

namespace Modules\Mall\Tests\Feature;

use Modules\Mall\Contracts\BagItems;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\Mall\Support\NullPorts\NullBagItems;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The port the base's list screens use to eager-load what a user holds, instead of naming the pack relations: the bag answers the
 * entries the screens used to write by hand (same constraint, same keys); without the bag nothing is asked for.
 */
class BagItemsTest extends TestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'BI1', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function ware(int $type, string $value): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'BI-W', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'value' => $value,
            'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(int $user, int $type, int $ware, int $used): void
    {
        DB::table('packs')->insert(['user_id' => $user, 'type' => $type, 'target_id' => $ware, 'is_used' => $used, 'using' => 0, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_bag_answers_the_entries_the_screens_wrote_by_hand(): void
    {
        $port = app(BagItems::class);

        $this->assertSame(['owner.packs'], $port->eager('owner', BagItems::PACKS));
        $this->assertSame(['packs.ware'], $port->eager('', BagItems::PACKS_WARE));
        $this->assertSame(['owner.eligiblePacks.ware'], $port->eager('owner', BagItems::ELIGIBLE));
    }

    public function test_a_nested_path_reaches_the_user_through_its_owner(): void
    {
        $this->requireFeatures('VoiceRooms');
        $owner = $this->user();
        $this->pack($owner, 25, $this->ware(25, '5557777'), 1);
        $roomId = (int) DB::table('rooms')->insertGetId(['numid' => (string) random_int(100000, 999999) . random_int(10, 99), 'uid' => $owner, 'room_name' => 'BI-room', 'type' => 'voice', 'target_lifetime_diamonds' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $room = Room::query()->with(app(BagItems::class)->eager('owner', BagItems::PACKS_WARE))->findOrFail($roomId);

        $this->assertSame('5557777', (string) $room->owner->packs[0]->ware->value);
    }

    public function test_without_the_bag_the_base_asks_for_nothing(): void
    {
        $null = new NullBagItems();

        foreach ([BagItems::PACKS, BagItems::PACKS_WARE, BagItems::ELIGIBLE] as $shape) {
            $this->assertSame([], $null->eager('owner', $shape));
        }
        $this->assertSame([], User::query()->with($null->eager('', BagItems::PACKS))->getEagerLoads());
    }
}
