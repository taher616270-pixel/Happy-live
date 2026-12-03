<?php

namespace Modules\Gifts\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;

/**
 * A gift shows on a moment because someone paid for it.
 *
 * The endpoint attached the gift to the post as its first act, before it had
 * looked at the sender's balance. A send that was then refused for lack of
 * coins still left a `moment_user_gifts` row: the gift showed under the post,
 * counted in getGifts() and in the giver list on userGift(), and no money had
 * moved for it. The order is validate, charge, then attach.
 */
class MomentGiftAttachedOnlyWhenPaidTest extends RegressionTestCase
{
    private function momentOwnedBy(User $owner): int
    {
        return DB::table('moment')->insertGetId([
            'user_id'     => $owner->id,
            'description' => 'QA-MOMENT',
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    public function test_a_gift_the_sender_cannot_pay_for_is_not_attached_to_the_post(): void
    {
        $sender = $this->makeUser(['coin_balance' => 10]);
        $author = $this->makeUser();
        $gift   = Gift::factory()->create([
            'name'      => 'QA-ATTACH-GIFT',
            'price'     => 100,
            'type'      => 2,
            'vip_level' => 0,
        ]);

        $momentId = $this->momentOwnedBy($author);

        $request = Request::create('/', 'POST', ['gift_id' => $gift->id, 'num' => 1]);
        $request->setUserResolver(fn () => $sender);

        $response = (new MomentUserGiftsController())->store(
            $request,
            $momentId,
            new UpdateUserWhenSendGift()
        );

        $this->assertSame(407, $response->getStatusCode(), 'A sender with 10 coins cannot afford a 100-coin gift.');

        $this->assertSame(
            0,
            DB::table('moment_user_gifts')->where('moment_id', $momentId)->count(),
            'An unpaid send is not a gift on the post.'
        );

        $this->assertSame(
            10,
            (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'),
            'And nothing left the sender.'
        );

        $this->assertSame(
            0,
            DB::table('gift_logs')->where('sender_id', $sender->id)->count()
        );
    }
}
