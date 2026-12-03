<?php
namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Gifts\Entities\Gift;
use Modules\Moment\Entities\Moment;
use Tests\TestCase;

/**
 * The admin's emergency stop (setting close_open_gifts) stops a gift on a moment as it stops one in a room: refused (422), nothing charged, no row.
 * A switch nobody wrote reads "stopped" (fail closed); open, the same send goes through. Real HTTP through the real gifts feature.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Gifts')]
class MomentGiftStopSwitchTest extends TestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('mysql');
        }
        Queue::fake();
    }

    private function setSwitch(?string $value): void
    {
        DB::table('settings')->where('key', 'close_open_gifts')->delete();
        if ($value !== null) {
            DB::table('settings')->insert(['key' => 'close_open_gifts', 'value' => $value]);
        }
        Cache::flush();
    }

    /** @return array{0: \Illuminate\Testing\TestResponse, 1: User, 2: int} */
    private function send(): array
    {
        $this->withoutMiddleware([\App\Http\Middleware\AppFeatureEnable::class, \Modules\Moment\Http\Middleware\CheckAllowedMoment::class, \App\Http\Middleware\CheckLatestToken::class]);
        $sender = User::factory()->create(['coin_balance' => 100000, 'uid' => (string) random_int(10000000, 99999999)]);
        $author = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $moment = Moment::create(['user_id' => $author->id, 'description' => 'x', 'img' => 'images/x.jpg']);
        $gift = Gift::factory()->create([
            'name' => 'MOMENT-STOP-' . uniqid(), 'price' => 100, 'type' => 1, 'vip_level' => 0, 'enable' => 1,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
        $token = $sender->createToken('api_token')->plainTextToken;
        $res = $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-localization' => 'en', 'Accept' => 'application/json'])
            ->postJson("/api/moment/{$moment->id}/gift", ['gift_id' => $gift->id, 'num' => 2]);

        return [$res, $sender, (int) $moment->id];
    }

    private function assertNothingMoved(User $sender, int $momentId): void
    {
        $this->assertSame(100000, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'), 'no coin moved');
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count(), 'no row');
    }

    public function test_a_stopped_switch_refuses_the_gift_and_charges_nothing(): void
    {
        $this->setSwitch('1');
        [$res, $sender, $m] = $this->send();

        $res->assertStatus(422);
        $this->assertFalse($res->json('success'));
        $this->assertSame('Send gift stopped by admin', $res->json('message'));
        $this->assertNothingMoved($sender, $m);
    }

    public function test_a_switch_nobody_wrote_refuses_the_gift(): void
    {
        $this->setSwitch(null);
        [$res, $sender, $m] = $this->send();

        $res->assertStatus(422);
        $this->assertFalse($res->json('success'));
        $this->assertNothingMoved($sender, $m);
    }

    public function test_an_open_switch_lets_the_gift_through(): void
    {
        $this->setSwitch('0');
        [$res, $sender, $m] = $this->send();

        $res->assertStatus(200);
        $this->assertTrue($res->json('success'), $res->getContent());
        $this->assertSame(100000 - 200, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('moment_user_gifts')->where('moment_id', $m)->count());
    }
}
