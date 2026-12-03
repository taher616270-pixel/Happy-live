<?php

namespace Modules\Moment\Tests\Feature\Bans;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Modules\Gifts\Entities\Gift;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Moment\Entities\Moment;
use Modules\Reals\Entities\Real;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Every gift path refuses a receiver under an account / device ban BEFORE any coin moves: the
 * two feed surfaces (moments, reels) that share FeedGiftSendService. Without it a banned owner keeps earning towards a payout.
 */
class BannedAccountReceivesNoGiftsTest extends TestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
    }

    private function sender(): User
    {
        return User::factory()->create(['coin_balance' => 9500, 'uid' => (string) random_int(10000000, 99999999)]);
    }

    private function gift(int $type = 1): Gift
    {
        return Gift::factory()->create([
            'name' => 'QA-BAN-GIFT-' . uniqid(), 'price' => 500, 'type' => $type, 'vip_level' => 0, 'enable' => 1,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
    }

    private function coins(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function sendAs(User $sender, string $uri, array $body)
    {
        // The feature switches (moments / reels on for this install) are not what is under test.
        $this->withoutMiddleware([\App\Http\Middleware\AppFeatureEnable::class, \Modules\Moment\Http\Middleware\CheckAllowedMoment::class]);
        $token = $sender->createToken('api_token')->plainTextToken;

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-localization' => 'en'])->postJson($uri, $body);
    }

    public function test_a_moment_gift_to_a_banned_author_is_refused_and_nothing_is_charged(): void
    {
        $author = $this->appUser();
        $moment = Moment::create(['user_id' => $author->id, 'description' => 'x', 'img' => 'images/x.jpg']);
        $sender = $this->sender();
        $gift = $this->gift();
        $this->applyPanelBan($author, ['uid' => (string) $author->id, 'duration' => '1d', 'type' => ['normal']]);

        $res = $this->sendAs($sender, '/api/moment/' . $moment->id . '/gift', ['gift_id' => $gift->id, 'num' => 1]);

        $this->assertStringContainsString(__('gifts::api.gift_receiver_banned'), (string) $res->json('message'), $res->getContent());
        $this->assertSame(9500, $this->coins($sender));
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $moment->id)->count());
    }

    public function test_a_reel_gift_to_a_banned_author_is_refused_and_nothing_is_charged(): void
    {
        $this->requireFeatures('Reals');
        $author = $this->appUser();
        $reel = Real::create(['user_id' => $author->id, 'url' => 'reels/x.mp4', 'status' => Real::STATUS_READY]);
        $sender = $this->sender();
        $gift = $this->gift();
        $this->applyPanelBan($author, ['uid' => (string) $author->id, 'duration' => '1d', 'type' => ['normal']]);

        $res = $this->sendAs($sender, '/api/reals/' . $reel->id . '/gift', ['gift_id' => $gift->id, 'num' => 1]);

        $this->assertStringContainsString(__('gifts::api.gift_receiver_banned'), (string) $res->json('message'), $res->getContent());
        $this->assertSame(9500, $this->coins($sender));
    }

    public function test_an_unbanned_receiver_is_not_refused_by_the_ban_check(): void
    {
        $author = $this->appUser();
        $moment = Moment::create(['user_id' => $author->id, 'description' => 'x', 'img' => 'images/x.jpg']);
        $sender = $this->sender();
        $gift = $this->gift();

        $res = $this->sendAs($sender, '/api/moment/' . $moment->id . '/gift', ['gift_id' => $gift->id, 'num' => 1]);

        $this->assertStringNotContainsString(__('gifts::api.gift_receiver_banned'), (string) $res->json('message'));
    }
}
