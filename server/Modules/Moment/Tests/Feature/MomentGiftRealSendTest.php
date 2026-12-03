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
 * The real gifts feature behind the real moment route (no stand-in for the paid send): the charge happens once, the row and the coins of the moment carry the
 * number, a bag send spends no coins, and a product past 9e15 is refused (422) before any coin moves.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:Gifts')]
class MomentGiftRealSendTest extends TestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    private const E15 = 9_000_000_000_000_000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('mysql');
        }
        Cache::flush();
        Queue::fake();
        DB::table('settings')->updateOrInsert(['key' => 'close_open_gifts'], ['value' => '0']);
    }

    private function sender(int $coins): User
    {
        return User::factory()->create(['coin_balance' => $coins, 'uid' => (string) random_int(10000000, 99999999)]);
    }

    private function gift(int $price, int $type = 1): Gift
    {
        return Gift::factory()->create([
            'name' => 'MOMENT-REAL-SEND-' . uniqid(), 'price' => $price, 'type' => $type, 'vip_level' => 0, 'enable' => 1,
            'img' => 'files/gift.png', 'show_img' => 'files/gift.svga', 'image_type' => 'svga',
        ]);
    }

    private function coins(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function send(User $sender, int $momentId, array $body)
    {
        $this->withoutMiddleware([\App\Http\Middleware\AppFeatureEnable::class, \Modules\Moment\Http\Middleware\CheckAllowedMoment::class, \App\Http\Middleware\CheckLatestToken::class]);
        $token = $sender->createToken('api_token')->plainTextToken;

        return $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-localization' => 'en', 'Accept' => 'application/json'])->postJson("/api/moment/{$momentId}/gift", $body);
    }

    private function moment(): Moment
    {
        $author = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);

        return Moment::create(['user_id' => $author->id, 'description' => 'x', 'img' => 'images/x.jpg']);
    }

    private function rows(int $momentId): int
    {
        return DB::table('moment_user_gifts')->where('moment_id', $momentId)->count();
    }

    public function test_one_charge_and_the_row_carries_the_number(): void
    {
        $m = $this->moment();
        $s = $this->sender(1_000_000);
        $g = $this->gift(40);
        $res = $this->send($s, $m->id, ['gift_id' => $g->id, 'num' => 1000]);
        $this->assertSame(200, $res->status(), $res->getContent());
        $this->assertSame(1_000_000 - 40_000, $this->coins($s), 'charged once');
        $this->assertSame(1, $this->rows($m->id));
        $this->assertSame(1000, (int) DB::table('moment_user_gifts')->where('moment_id', $m->id)->value('num'));
        $this->assertSame(40_000, (int) DB::table('f_moments__gift_values')->where('moment_id', $m->id)->value('coins'));
    }

    public function test_nine_e15_gifts_of_one_coin_pass_whole(): void
    {
        $m = $this->moment();
        $s = $this->sender(self::E15);
        $g = $this->gift(1);
        $res = $this->send($s, $m->id, ['gift_id' => $g->id, 'num' => self::E15]);
        $this->assertSame(200, $res->status(), $res->getContent());
        $this->assertSame(0, $this->coins($s));
        $this->assertSame(self::E15, (int) DB::table('moment_user_gifts')->where('moment_id', $m->id)->value('num'));
        $this->assertSame(self::E15, (int) DB::table('f_moments__gift_values')->where('moment_id', $m->id)->value('coins'));
    }

    public function test_a_total_price_past_9e15_is_422_and_nothing_moves(): void
    {
        $m = $this->moment();
        $s = $this->sender(PHP_INT_MAX - 1000);
        foreach ([[5000, self::E15], [1025, self::E15], [2_000_000_000, 4_000_000_000], [2048, 4503599627370496], [3, 3_000_000_000_000_001]] as [$price, $num]) {
            $g = $this->gift($price);
            $before = $this->coins($s);
            $res = $this->send($s, $m->id, ['gift_id' => $g->id, 'num' => $num]);
            $this->assertSame(422, $res->status(), "price=$price num=$num " . $res->getContent());
            $this->assertSame($before, $this->coins($s), "price=$price num=$num charged");
            $this->assertSame(0, $this->rows($m->id));
            $this->assertSame(0, DB::table('f_moments__gift_values')->where('moment_id', $m->id)->count());
        }
    }

    public function test_the_largest_total_under_the_cap_is_still_paid(): void
    {
        $m = $this->moment();
        $s = $this->sender(self::E15);
        $g = $this->gift(3);
        $res = $this->send($s, $m->id, ['gift_id' => $g->id, 'num' => 3_000_000_000_000_000]);
        $this->assertSame(200, $res->status(), $res->getContent());
        $this->assertSame(0, $this->coins($s));
        $this->assertSame(self::E15, (int) DB::table('f_moments__gift_values')->where('moment_id', $m->id)->value('coins'));
    }

    public function test_a_bag_send_spends_no_coins_takes_units_from_the_bag_and_earns_the_moment_no_coins(): void
    {
        $m = $this->moment();
        $s = $this->sender(500);
        $g = $this->gift(40);
        DB::table('user_gifts')->insert(['user_id' => $s->id, 'gift_id' => $g->id, 'quantity' => 3, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $res = $this->send($s, $m->id, ['gift_id' => $g->id, 'num' => 2, 'type' => 'bag']);
        $this->assertSame(200, $res->status(), $res->getContent());
        $this->assertSame(500, $this->coins($s), 'no coins spent');
        $this->assertSame(1, (int) DB::table('user_gifts')->where('user_id', $s->id)->where('gift_id', $g->id)->value('quantity'));
        $this->assertSame(2, (int) DB::table('moment_user_gifts')->where('moment_id', $m->id)->value('num'));
        $this->assertSame(0, (int) DB::table('f_moments__gift_values')->where('moment_id', $m->id)->value('coins'));
    }
}
