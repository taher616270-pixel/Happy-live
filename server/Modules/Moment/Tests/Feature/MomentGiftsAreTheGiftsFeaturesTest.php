<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Models\User;
use Modules\Wallet\Support\DiamondStatisticsSources;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Gifts\Entities\Gift;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Modules\Moment\Http\Controllers\web\MomentController as MomentPanelController;
use Modules\Moment\Services\MomentDiamondStatistics;
use Modules\Gifts\Tests\Support\CleansCommittedGiftRows;
use Tests\TestCase;

/**
 * The moments name no gifts class: the paid send, the gift's name / picture and the price all come from `the FeedGifts and GiftCatalogue ports.
 * With the gifts feature present a gift on a moment works as it always did; with it absent the moment answers 404 to a send, writes nothing,
 * and lists no gift pictures.
 */
final class MomentGiftsAreTheGiftsFeaturesTest extends TestCase
{
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    use CleansCommittedGiftRows;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Gifts');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }
    }

    /** runs $fn while the gifts feature has answered nothing (as if it were not installed): no gift call is registered, only the moments' own */
    private function withoutTheGifts(callable $fn): void
    {
        \App\Support\FeatureCalls::flush();
        MomentDiamondStatistics::register();
        $fn();
    }

    protected function tearDown(): void
    {
        \App\Support\FeatureCalls::flush(); // the next test boots its own calls
        parent::tearDown();
    }

    private function store(User $sender, int $momentId, int $giftId): \Illuminate\Http\JsonResponse
    {
        $request = Request::create('/', 'POST', ['gift_id' => $giftId, 'num' => 2]);
        $request->setUserResolver(fn () => $sender);

        return (new MomentUserGiftsController())->store($request, $momentId);
    }

    /** @return array{0: User, 1: User, 2: int} */
    private function scene(): array
    {
        $sender = User::factory()->create(['coin_balance' => 100000]);
        $author = User::factory()->create(['total_diamond_received' => 0]);
        $momentId = DB::table('moment')->insertGetId(['user_id' => $author->id, 'description' => 'QA-MOMENT-GIFT', 'created_at' => now(), 'updated_at' => now()]);

        return [$sender, $author, $momentId];
    }

    public function test_a_gift_on_a_moment_attaches_its_row_after_the_payment_and_lists_the_picture(): void
    {
        [$sender, , $momentId] = $this->scene();
        $gift = Gift::factory()->create(['name' => 'QA-G', 'price' => 100, 'type' => 2, 'vip_level' => 0, 'enable' => 1, 'img' => 'img/qa-g.png']);

        $response = $this->store($sender, $momentId, $gift->id);

        $this->assertSame(200, $response->getStatusCode());
        $row = DB::table('moment_user_gifts')->where('moment_id', $momentId)->first();
        $this->assertSame([$gift->id, $sender->id, 2], [(int) $row->gift_id, (int) $row->user_id, (int) $row->num]);
        $this->assertNotNull($row->created_at);
        $this->assertSame(1, DB::table('gift_logs')->where('moent_id', $momentId)->count());

        // the panel's moment page lists the gift with the card the gifts feature gave
        $rows = app(MomentPanelController::class)->giftRows($momentId);
        $this->assertCount(1, $rows);
        $this->assertSame(['img/qa-g.png', 100, 2], [$rows[0]->gift_img, $rows[0]->gift_value, (int) $rows[0]->num]);
    }

    public function test_a_gift_that_cannot_be_sent_leaves_no_row_under_the_post(): void
    {
        [$sender, , $momentId] = $this->scene();

        $response = $this->store($sender, $momentId, 99999999);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
    }

    public function test_a_lucky_gift_is_refused_with_404_and_a_vip_only_gift_is_refused_with_its_message_and_nothing_is_written(): void
    {
        [$sender, , $momentId] = $this->scene();
        $lucky = Gift::factory()->create(['price' => 100, 'type' => 6, 'vip_level' => 0, 'enable' => 1]);
        $vipOnly = Gift::factory()->create(['price' => 100, 'type' => 2, 'vip_level' => 9, 'enable' => 1]);

        $this->assertSame(404, $this->store($sender, $momentId, $lucky->id)->getStatusCode());
        $refused = $this->store($sender, $momentId, $vipOnly->id);
        $this->assertSame(422, $refused->getStatusCode(), 'a refusal the gifts make is read by the sender');

        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
        $this->assertSame(0, DB::table('gift_logs')->where('moent_id', $momentId)->count());
        $this->assertSame(100000, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
    }

    public function test_a_missing_balance_answers_insufficient_balance_and_writes_nothing(): void
    {
        [, , $momentId] = $this->scene();
        $poor = User::factory()->create(['coin_balance' => 0]);
        $gift = Gift::factory()->create(['price' => 100, 'type' => 2, 'vip_level' => 0, 'enable' => 1]);

        $this->store($poor, $momentId, $gift->id);

        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
        $this->assertSame(0, DB::table('gift_logs')->where('moent_id', $momentId)->count());
    }

    public function test_without_the_gifts_feature_a_send_is_404_and_writes_nothing(): void
    {
        [$sender, , $momentId] = $this->scene();

        $this->withoutTheGifts(function () use ($sender, $momentId) {
            $this->assertSame(404, $this->store($sender, $momentId, 1)->getStatusCode());
        });

        $this->assertSame(0, DB::table('moment_user_gifts')->where('moment_id', $momentId)->count());
        $this->assertSame(0, DB::table('gift_logs')->where('moent_id', $momentId)->count());
        $this->assertSame(100000, (int) DB::table('users')->where('id', $sender->id)->value('coin_balance'));
    }

    public function test_without_the_gifts_feature_the_lists_draw_no_gift_and_do_not_fail(): void
    {
        [$sender, $author, $momentId] = $this->scene();
        $gift = Gift::factory()->create(['price' => 100, 'type' => 2, 'enable' => 1, 'img' => 'img/x.png']);
        DB::table('moment_user_gifts')->insert(['moment_id' => $momentId, 'user_id' => $sender->id, 'gift_id' => $gift->id, 'num' => 3, 'created_at' => now(), 'updated_at' => now()]);

        $this->withoutTheGifts(function () use ($momentId, $author) {
            $this->assertNull(app(MomentPanelController::class)->giftRows($momentId), 'the panel page draws no gifts block without the gifts');

            $stats = DiamondStatisticsSources::page(MomentDiamondStatistics::TAB, $author->id, now()->subDay(), now(), 10, 1);
            $this->assertSame(3, (int) $stats['total']);
            $this->assertCount(1, $stats['list']->resolve(request()), 'the row is still listed, with no gift name');
        });
    }

    public function test_the_gift_foreign_key_is_not_on_the_moment_gifts_table(): void
    {
        foreach (Schema::getForeignKeys('moment_user_gifts') as $key) {
            $this->assertNotSame(['gift_id'], $key['columns'], 'moment_user_gifts.gift_id still has a key into another feature\'s table');
        }
    }
}
