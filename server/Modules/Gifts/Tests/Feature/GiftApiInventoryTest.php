<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use Modules\Gifts\Entities\GiftLog;
use Modules\Gifts\Entities\UserGift;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Tests\TestCase;

/**
 * The gifts' read APIs, each asked with a real request and a real row (no controller called by hand):
 * GET gifts/v2, GET gift-categories, GET my_gifts. (get-users-support has SupportersCardTest, the sends have their own tests.)
 */
class GiftApiInventoryTest extends TestCase
{
    use DatabaseTransactions;

    private User $me;

    protected function setUp(): void
    {
        parent::setUp();
        $this->me = User::factory()->create();
        Sanctum::actingAs($this->me);
        Cache::flush();
    }

    private function category(string $title): GiftCategory
    {
        return GiftCategory::factory()->create(['title' => ['en' => $title, 'ar' => $title]]);
    }

    private function gift(array $o = []): Gift
    {
        return Gift::factory()->create($o + ['name' => 'QA-API-' . uniqid(), 'price' => 10, 'type' => 1, 'enable' => 1]);
    }

    public function test_the_catalogue_lists_the_enabled_gifts_of_a_category_and_not_the_disabled_or_the_other_category(): void
    {
        $cat = $this->category('c1');
        $other = $this->category('c2');
        $on = $this->gift(['gift_category_id' => $cat->id]);
        $off = $this->gift(['gift_category_id' => $cat->id, 'enable' => 0]);
        $elsewhere = $this->gift(['gift_category_id' => $other->id]);

        $ids = collect($this->getJson('api/gifts/v2?type=' . $cat->id)->assertOk()->assertJsonPath('success', true)->json('data'))->pluck('id')->all();

        $this->assertContains($on->id, $ids);
        $this->assertNotContains($off->id, $ids, 'a disabled gift is never offered');
        $this->assertNotContains($elsewhere->id, $ids, 'the filter is the category');
    }

    public function test_the_bag_tab_lists_only_what_the_caller_owns_with_its_quantity(): void
    {
        $mine = $this->gift();
        $notMine = $this->gift();
        UserGift::create(['user_id' => $this->me->id, 'gift_id' => $mine->id, 'quantity' => 4, 'expire' => 0]);
        UserGift::create(['user_id' => User::factory()->create()->id, 'gift_id' => $notMine->id, 'quantity' => 9, 'expire' => 0]);

        $rows = collect($this->getJson('api/gifts/v2?type=-1')->assertOk()->json('data'));

        $this->assertSame([$mine->id], $rows->pluck('id')->all());
        $this->assertSame(4, (int) ($rows->first()['quantity'] ?? -1), 'the units the bag holds');
        $this->assertSame(0, (int) ($rows->first()['expire'] ?? -1), 'a gift that never expires reads 0');
    }

    private function grant(Gift $gift, int $quantity, int $expire, int $ageDays = 0): int
    {
        $row = UserGift::create(['user_id' => $this->me->id, 'gift_id' => $gift->id, 'quantity' => $quantity, 'expire' => $expire]);
        DB::table('user_gifts')->where('id', $row->id)->update(['created_at' => now()->subDays($ageDays)->subHour()]);

        return $row->id;
    }

    public function test_a_gift_granted_twice_is_one_bag_entry_holding_the_sum(): void
    {
        $g = $this->gift();
        $this->grant($g, 2, 0);
        $this->grant($g, 3, 0);

        $rows = collect($this->getJson('api/gifts/v2?type=-1')->assertOk()->json('data'));

        $this->assertSame([$g->id], $rows->pluck('id')->all(), 'one entry per gift, like a send takes it');
        $this->assertSame(5, (int) $rows->first()['quantity']);
    }

    public function test_a_spent_row_and_a_disabled_gift_are_not_in_the_bag(): void
    {
        $shown = $this->gift();
        $spent = $this->gift();
        $off = $this->gift(['enable' => 0]);
        $this->grant($shown, 1, 0);
        $this->grant($spent, 0, 0);
        $this->grant($off, 4, 0);

        $ids = collect($this->getJson('api/gifts/v2?type=-1')->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$shown->id], $ids);
    }

    public function test_expire_is_the_whole_days_left_of_the_soonest_expiring_row_and_zero_when_none_expires(): void
    {
        $timed = $this->gift();
        $mixed = $this->gift();
        $forever = $this->gift();
        $this->grant($timed, 1, 10, 4);
        $this->grant($mixed, 1, 30, 1);
        $this->grant($mixed, 1, 5, 1);
        $this->grant($mixed, 1, 0);
        $this->grant($forever, 1, 0);
        $this->grant($this->gift(), 1, 2, 5);

        $rows = collect($this->getJson('api/gifts/v2?type=-1')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame(6, (int) $rows[$timed->id]['expire'], '10 days granted 4 days and an hour ago: 6 days less an hour is rounded up to 6');
        $this->assertSame(4, (int) $rows[$mixed->id]['expire'], 'the soonest of the rows that expire, not the 30-day one and not the never-expiring one');
        $this->assertSame(0, (int) $rows[$forever->id]['expire']);
        $this->assertCount(3, $rows, 'a row that already ran out is not offered');
    }

    public function test_the_days_left_are_counted_with_the_database_clock_the_filter_uses(): void
    {
        $gift = $this->gift();
        $row = UserGift::create(['user_id' => $this->me->id, 'gift_id' => $gift->id, 'quantity' => 1, 'expire' => 2]);
        $offset = now()->utcOffset() + 120; // a database clock 2 hours ahead of the app's
        $zone = sprintf('%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv(abs($offset), 60), abs($offset) % 60);
        $before = DB::selectOne('SELECT @@session.time_zone AS z')->z;
        // every connection the request may read with (a server can split reads from writes), not only the one the test writes with
        $pdos = [];
        foreach ([DB::connection()->getPdo(), DB::connection()->getReadPdo()] as $pdo) {
            $pdos[spl_object_id($pdo)] = $pdo;
        }
        $setZone = function (string $z) use ($pdos): void {
            foreach ($pdos as $pdo) {
                $pdo->exec("SET time_zone = '{$z}'");
            }
        };
        $setZone($zone);
        try {
            // granted 23 hours ago by the app's clock (25 hours left by it, 2 days): the app writes its own wall clock as text, and the database
            // that keeps the row reads it by ITS clock, 2 hours ahead. A TIMESTAMP column takes the text in the session zone, a DATETIME keeps it as
            // written: written inside the zone, both kinds hold the same moment, so the row is 25 hours old by the database clock either way
            DB::table('user_gifts')->where('id', $row->id)->update(['created_at' => now()->subHours(23)->toDateTimeString()]);
            $rows = collect($this->getJson('api/gifts/v2?type=-1')->assertOk()->json('data'))->keyBy('id');
        } finally {
            $setZone($before);
        }

        $this->assertSame(1, (int) $rows[$gift->id]['expire'], 'by the database clock that kept the row there are 23 hours left, one day; the app clock would say two');
    }

    public function test_the_categories_come_in_sort_order_with_their_localised_title(): void
    {
        GiftCategory::query()->delete();
        $b = GiftCategory::factory()->create(['title' => ['en' => 'second', 'ar' => 'ثاني'], 'sort' => 2]);
        $a = GiftCategory::factory()->create(['title' => ['en' => 'first', 'ar' => 'أول'], 'sort' => 1]);

        $data = $this->getJson('api/gift-categories')->assertOk()->json('data');

        $this->assertSame([$a->id, $b->id], array_column($data, 'id'));
        $this->assertSame(['first', 'second'], array_column($data, 'title'), 'the app locale picks the title');
    }

    public function test_my_gifts_totals_what_the_user_sent_per_gift_and_refuses_an_unknown_user(): void
    {
        $g1 = $this->gift(['price' => 10]);
        $g2 = $this->gift(['price' => 50]);
        $to = User::factory()->create();
        foreach ([[$g1, 10], [$g1, 15], [$g2, 50]] as [$g, $price]) {
            GiftLog::create([
                'giftId' => $g->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => $price, 'sender_id' => $this->me->id, 'receiver_id' => $to->id,
                LedgerNames::OWNER_COLUMN => 0, LedgerNames::PLACE_COLUMN => 0, 'agency_id' => 0, 'app_profit_coins' => 0,
            ]);
        }

        $data = $this->getJson('api/my_gifts')->assertOk()->assertJsonPath('success', true)->json('data');

        $this->assertSame([$g2->id, $g1->id], array_column(array_column($data, 'gift'), 'id'), 'biggest total first, one row per gift');
        $this->assertSame(['50', '25'], array_column($data, 'num'));

        $this->getJson('api/my_gifts?user_id=999999999')->assertStatus(404);
    }
}
