<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Admin\Support\ProfileTabData;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;
use Modules\Gifts\Support\GiftLogColumns;

/**
 * P9: the gifts feature serves the gifts tab of the country / region / BD portals' user profile through the 'portal.gifts' loader
 * (Screens\PortalUsersController used to query the gift logs itself). The loader runs here with the real provider registration, on real
 * rows: the date window (in the list AND in the diamonds total), the newest-first order, and the relations the view reads.
 */
final class PortalGiftsLoaderTest extends TestCase
{
    use DatabaseTransactions;

    private User $subject;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->subject, $this->other] = User::factory()->count(2)->create()->all();
        $gift = Gift::create(['name' => 'pg', 'e_name' => 'pg', 'price' => 10, 'type' => 1]);
        $place = random_int(800_000_000, 900_000_000);
        // the id order and the date order disagree on purpose: newest-first means the highest id, not the latest date
        foreach ([
            [9701, 10, '2031-03-10 12:00:00'],
            [9702, 20, '2031-03-01 08:00:00'],
            [9703, 40, '2031-03-10 23:59:59'],
            [9704, 80, '2031-04-05 08:00:00'],
            [9705, 5, '2031-03-10 00:00:00'],
        ] as [$id, $price, $at]) {
            GiftLog::create([
                'id' => $id, 'giftId' => $gift->id, 'giftName' => 'g', 'giftNum' => 3, 'giftPrice' => $price, 'sender_id' => $this->other->id,
                'receiver_id' => $this->subject->id, LedgerNames::OWNER_COLUMN => $this->other->id, LedgerNames::PLACE_COLUMN => $place, 'agency_id' => null,
                'app_profit_coins' => 0, 'created_at' => $at, 'updated_at' => $at,
            ]);
        }
        // not the subject's: never in the tab
        GiftLog::create([
            'id' => 9799, 'giftId' => $gift->id, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 1000, 'sender_id' => $this->other->id,
            'receiver_id' => $this->other->id, LedgerNames::OWNER_COLUMN => $this->other->id, LedgerNames::PLACE_COLUMN => $place, 'agency_id' => null,
            'app_profit_coins' => 0, 'created_at' => '2031-03-10 12:00:00', 'updated_at' => '2031-03-10 12:00:00',
        ]);
    }

    private function load(array $query): array
    {
        $request = Request::create('/portal/users/' . $this->subject->id, 'GET', $query);
        $this->app->instance('request', $request);

        return ProfileTabData::load('portal.gifts', $this->subject, $request);
    }

    public function test_the_loader_is_the_gifts_features(): void
    {
        $this->assertSame('gifts', ProfileTabData::registered()['portal.gifts']);
    }

    public function test_without_a_window_the_list_is_newest_id_first_and_the_total_is_the_prices(): void
    {
        $data = $this->load([]);

        $this->assertSame([9705, 9704, 9703, 9702, 9701], $data['giftSLogs']->pluck('id')->all());
        $this->assertEquals(155, $data['diamonds']);
        $this->assertSame('receiver', $data['giftType']);
    }

    public function test_the_window_keeps_both_days_ends_in_the_list_and_in_the_total(): void
    {
        $data = $this->load(['start_at' => '2031-03-10', 'end_at' => '2031-03-10']);

        $this->assertSame([9705, 9703, 9701], $data['giftSLogs']->pluck('id')->all(), 'the list is the window, newest id first');
        $this->assertEquals(55, $data['diamonds'], 'the total is the window too (5 + 40 + 10)');
    }

    public function test_a_window_with_only_one_end_is_no_window(): void
    {
        $this->assertCount(5, $this->load(['start_at' => '2031-03-10'])['giftSLogs']);
        $this->assertEquals(155, $this->load(['end_at' => '2031-03-10'])['diamonds']);
    }

    public function test_each_row_carries_the_relations_the_view_reads(): void
    {
        $row = $this->load([])['giftSLogs']->first();

        foreach (array_merge(['receiver', 'sender', 'gift', 'agency'], GiftLogColumns::relationNames()) as $relation) {
            $this->assertTrue($row->relationLoaded($relation), "{$relation} must be eager-loaded (one query, not one per row)");
        }
    }
}
