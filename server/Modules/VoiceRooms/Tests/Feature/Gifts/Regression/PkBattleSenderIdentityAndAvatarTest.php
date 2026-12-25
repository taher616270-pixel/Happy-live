<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\LivePk\Jobs\SendPkBattleScoreJob;
use Modules\Gifts\Entities\Gift;
use Modules\LivePk\Entities\PkBattle;
use Modules\Profile\Entities\Profile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;

/**
 * The UTD-Stream engine's top-3-donors rendering keys off user_id/user_name/
 * user_avatar ALONE (see SendPkBattleScoreJob::handle). Its own comment
 * already says the name must never fall back to the bare id — the exact
 * "48 دعاك" identity-fallback incident. GiftLogService::sendGift falls back
 * to $user->uid, but users.uid is not a display name: it is a random
 * unsignedBigInteger drawn by UidGenerator::generate(), so a
 * nameless user is reported exactly like "8153472 أهدى" — the same failure
 * mode under a different column.
 *
 * Separately, $user->avatar is the raw disk-relative path ("profile/x.jpg"),
 * never passed through getImagePath() — the engine (and every other real
 * consumer) needs the full URL.
 */
#[Group('needs:LivePk')]
class PkBattleSenderIdentityAndAvatarTest extends RegressionTestCase
{
    private function gift(int $price = 500): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-PK-IDENTITY-GIFT',
            'price'      => $price,
            'type'       => 1,
            'vip_level'  => 0,
            'img'        => 'files/gift.png',
            'show_img'   => 'files/gift.svga',
            'image_type' => 'svga',
        ]);
    }

    private function roomOwnedBy(User $owner): int
    {
        return DB::table('rooms')->insertGetId([
            'numid'                    => (string) random_int(100000, 999999),
            'uid'                      => $owner->id,
            'room_name'                => 'QA-PK-ROOM',
            'type'                     => 'audio',
            'target_lifetime_diamonds' => 0,
            'created_at'               => now(),
            'updated_at'               => now(),
        ]);
    }

    private function pinSettings(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'room_boom'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
        DB::table('settings')->updateOrInsert(['key' => 'timezone'], ['value' => 'UTC']);
        DB::table('settings')->updateOrInsert(['key' => 'total_gift_price'], ['value' => '1000000']);
    }

    private function sendRequest(int $roomId, Gift $gift, User $sender, array $receivers): Request
    {
        $request = Request::create('/', 'POST', [
            'place_id' => $roomId,
            'id'      => $gift->id,
            'num'     => 1,
            'toUid'   => implode(',', $receivers),
        ]);
        $request->setUserResolver(fn () => $sender);

        return $request;
    }

    private function dispatchedSendPkBattleScoreJobArgs(): array
    {
        $ref = null;
        Bus::assertDispatched(SendPkBattleScoreJob::class, function ($job) use (&$ref) {
            $ref = $job;

            return true;
        });

        $extract = function (string $prop) use ($ref) {
            $r = new \ReflectionProperty(SendPkBattleScoreJob::class, $prop);
            $r->setAccessible(true);

            return $r->getValue($ref);
        };

        return [
            'senderId'     => $extract('senderId'),
            'senderName'   => $extract('senderName'),
            'senderAvatar' => $extract('senderAvatar'),
        ];
    }

    public function test_a_nameless_sender_is_never_reported_by_its_numeric_uid(): void
    {
        $this->pinSettings();
        Bus::fake([SendPkBattleScoreJob::class]);

        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['coin_balance' => 9500, 'name' => null]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        PkBattle::query()->create([
            'battle_id'  => 'qa-battle-' . uniqid(),
            'room_id_a'  => $roomId,
            'room_id_b'  => $this->roomOwnedBy($receiver),
            'status'     => 'active',
            'started_at' => now(),
        ]);

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $args = $this->dispatchedSendPkBattleScoreJobArgs();

        $this->assertNotSame(
            (string) $sender->uid,
            $args['senderName'],
            'users.uid is a random 7-digit id (UidGenerator::generate), '
            . 'not a display name — reporting it is the same "48 دعاك" trap the '
            . 'name-never-falls-to-id rule exists to prevent.'
        );
        $this->assertNull($args['senderName'], 'a nameless sender must be omitted entirely, not substituted');
    }

    public function test_the_sender_avatar_is_a_full_url_not_a_bare_disk_path(): void
    {
        $this->pinSettings();
        Bus::fake([SendPkBattleScoreJob::class]);

        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['coin_balance' => 9500]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        Profile::query()->updateOrCreate(['user_id' => $sender->id], ['avatar' => 'profile/17_3.jpg']);

        PkBattle::query()->create([
            'battle_id'  => 'qa-battle-' . uniqid(),
            'room_id_a'  => $roomId,
            'room_id_b'  => $this->roomOwnedBy($receiver),
            'status'     => 'active',
            'started_at' => now(),
        ]);

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        $args = $this->dispatchedSendPkBattleScoreJobArgs();

        $this->assertSame(getImagePath('profile/17_3.jpg'), $args['senderAvatar']);
    }
}
