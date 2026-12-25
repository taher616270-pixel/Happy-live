<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Vip;

use Modules\VoiceRooms\Gifts\DTO\ReceiverGiftDTO;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Vip\Entities\UserVip;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * Before W5-3 User declared `public function UserVip()`; PHP method names are case-insensitive, so `$user->userVip`
 * (the spelling the gift banner code uses) worked. resolveRelationUsing('UserVip') is a case-SENSITIVE array key, so
 * `$user->userVip` is null and the banner showed VIP level 0 for everyone.
 */
#[Group('needs:Vip')]
class UserVipRelationCaseTest extends TestCase
{
    use DatabaseTransactions;

    private function vipUser(int $level): User
    {
        $u = User::factory()->create();
        UserVip::query()->create(['user_id' => $u->id, 'vip_id' => 1, 'level' => $level, 'expire' => 0, 'qty' => 1, 'total' => 0, 'is_used' => 1]);

        return $u;
    }

    public function test_the_registered_spelling_works_so_the_row_is_really_there(): void
    {
        $u = $this->vipUser(3);

        $this->assertSame(3, (int) User::find($u->id)->UserVip->level);
    }

    public function test_receiver_dto_carries_the_vip_level_of_a_user_who_has_one(): void
    {
        $u = $this->vipUser(3);

        $this->assertSame(3, ReceiverGiftDTO::fromUser(User::find($u->id))->vipLevel);
    }

    public function test_gift_banner_payload_carries_both_vip_levels(): void
    {
        $sender = $this->vipUser(5);
        $receiver = $this->vipUser(3);
        $gift = (object) ['show_img' => 's', 'show_img2' => 's2', 'img' => 'i', 'id' => 1, 'price' => 1, 'image_type' => 'mp4'];
        $room = new \Modules\VoiceRooms\Gifts\Support\GiftRoom(id: 1, uid: 1, type: 'voice', mode: 1, name: 'r', cover: '', hasPassword: false, passwordSet: false, charismaOn: false);

        $data = app(GiftLogService::class)->giftEvent($gift, User::find($sender->id), 10, User::find($receiver->id), [$receiver->id], $room, 1);

        $this->assertSame(5, $data['s_vip_level']);
        $this->assertSame(3, $data['r_vip_level']);
    }

    public function test_a_user_without_vip_is_still_zero(): void
    {
        $u = User::factory()->create();

        $this->assertSame(0, ReceiverGiftDTO::fromUser(User::find($u->id))->vipLevel);
    }
}
