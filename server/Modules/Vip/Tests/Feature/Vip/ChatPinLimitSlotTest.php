<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The VIP offers the chat its extra pins through the chat.pin_limit slot: the largest limit among the levels of the user's active VIPs, 0 for anyone else. */
final class ChatPinLimitSlotTest extends TestCase
{
    use DatabaseTransactions;

    private function limitOf(User $user): int
    {
        $slot = PanelSlots::get('chat.pin_limit', 'vip.level');
        $this->assertNotNull($slot, 'the VIP did not register the slot');

        return $slot['limit']($user);
    }

    private function level(int $limit): int
    {
        static $n = 700;

        return (int) DB::table('o_vips')->insertGetId(['level' => ++$n + random_int(0, 99999), 'name' => 'pin-vip', 'price' => 1, 'expire' => 30, 'img' => 'x.png', 'chat_pin_limit' => $limit, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function give(User $user, int $vipId, array $row = []): void
    {
        DB::table('users_vips')->insert($row + ['user_id' => $user->id, 'vip_id' => $vipId, 'level' => 1, 'is_used' => 1, 'using' => 1, 'expire' => now()->addDays(5)->timestamp, 'type' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_user_without_vip_gets_zero(): void
    {
        $this->level(9);

        $this->assertSame(0, $this->limitOf(User::factory()->create()));
    }

    public function test_an_active_vip_gets_the_limit_of_its_level(): void
    {
        $user = User::factory()->create();
        $this->give($user, $this->level(7));

        $this->assertSame(7, $this->limitOf($user));
    }

    public function test_the_largest_of_several_active_levels_wins(): void
    {
        $user = User::factory()->create();
        $this->give($user, $this->level(4));
        $this->give($user, $this->level(12));

        $this->assertSame(12, $this->limitOf($user));
    }

    public function test_an_expired_unused_or_deleted_vip_gives_zero(): void
    {
        $vip = $this->level(8);
        $expired = User::factory()->create();
        $this->give($expired, $vip, ['expire' => now()->subDay()->timestamp]);
        $unused = User::factory()->create();
        $this->give($unused, $vip, ['is_used' => 0, 'using' => 0]);
        $deleted = User::factory()->create();
        $this->give($deleted, $vip, ['deleted_at' => now()]);

        foreach ([$expired, $unused, $deleted] as $user) {
            $this->assertSame(0, $this->limitOf($user));
        }
    }

    public function test_a_level_with_no_limit_gives_zero(): void
    {
        $user = User::factory()->create();
        $this->give($user, $this->level(0));

        $this->assertSame(0, $this->limitOf($user));
    }
}
