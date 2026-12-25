<?php

namespace Modules\VoiceRooms\Tests\Feature\Gifts\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\VoiceRooms\Gifts\Services\GiftLogService;
use Modules\Gifts\Entities\Gift;
use Modules\LivePk\Entities\PkBattle;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * User::getAvatarAttribute() runs `$this->profile()->first()` — a fresh
 * SELECT on every single access, never the loaded relation, no matter how
 * many times it is called. GiftLogService::sendGift read $user->avatar (via
 * that accessor) to build the PK sender payload, on top of the three
 * `$user->profile->avatar` reads already elsewhere in the same method —
 * an avoidable extra SELECT inside DB::transaction(), on the busiest,
 * most write-heavy path in the app. One eager load up front is enough for
 * every read of the sender's profile in this call.
 */
class GiftSendDoesNotDuplicateTheProfileQueryTest extends RegressionTestCase
{
    private function gift(int $price = 500): Gift
    {
        return Gift::factory()->create([
            'name'       => 'QA-PROFILE-QUERY-GIFT',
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
            'room_name'                => 'QA-PROFILE-QUERY-ROOM',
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

    public function test_sending_a_gift_reads_the_senders_profile_at_most_once(): void
    {
        $this->pinSettings();
        Queue::fake();

        $owner    = $this->makeUser();
        $sender   = $this->makeUser(['coin_balance' => 9500]);
        $receiver = $this->makeUser();
        $gift     = $this->gift(500);
        $roomId   = $this->roomOwnedBy($owner);

        // Also exercises the PK-battle branch, which is where the extra
        // avatar read lived (where the live PK is installed; the count is asked of every server).
        if (class_exists(PkBattle::class)) {
            PkBattle::query()->create([
                'battle_id'  => 'qa-battle-' . uniqid(),
                'room_id_a'  => $roomId,
                'room_id_b'  => $this->roomOwnedBy($receiver),
                'status'     => 'active',
                'started_at' => now(),
            ]);
        }

        $senderProfileQueries = 0;
        DB::listen(function ($query) use (&$senderProfileQueries, $sender) {
            if (str_contains($query->sql, '`profiles`')
                && str_contains($query->sql, 'select')
                && in_array($sender->id, $query->bindings, true)
            ) {
                $senderProfileQueries++;
            }
        });

        $levelBefore = (int) $sender->fresh()->sender_level;

        app(GiftLogService::class)->sendGift(
            $this->sendRequest($roomId, $gift, $sender, [$receiver->id]),
            new UpdateUserWhenSendGift()
        );

        // The count is 0 BECAUSE the sender's level did not rise (coin_balance 9500, gift 500): the one read this test used to count was never the eager
        // load but the letter-avatar hook of User::saved(), fired by the save() the old level check made on every
        // gift (the exp now goes through levels.award_exp, which the gifts do not wait on). A level now only ever rises, so a gift that does not raise it writes nothing and the hook does not run.
        // If someone changes the numbers so the level DOES rise, this fails here first, with the reason, not on the count.
        $this->assertSame(
            $levelBefore,
            (int) $sender->fresh()->sender_level,
            'this scenario must not raise the sender level (coin_balance 9500, gift 500); if it does, the profile read below is the level-up save() hook and the expected count is 1'
        );
        $this->assertSame(
            0,
            $senderProfileQueries,
            'the sender\'s profile row must not be read by a gift that does not raise his level (no read at all, so a second read cannot hide behind a first)'
        );
    }
}
