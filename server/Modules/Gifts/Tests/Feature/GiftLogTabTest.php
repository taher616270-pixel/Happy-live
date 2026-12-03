<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Admin\Support\ProfileTabs;
use App\Models\User;
use Modules\Gifts\Services\GiftLogTab;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Tests\TestCase;
use Modules\Gifts\Support\GiftLedger\LedgerNames;

/**
 * GX1b: the admin profile's gifts tab (moved out of the base). What it computes - the side, the agency and date narrowing, the two
 * totals (received: SUM(giftPrice); sent: SUM(total * giftNum)) and the page of ten - is pinned on the data the view gets, and the
 * place of the tab among the profile tabs on the provider's registration.
 */
final class GiftLogTabTest extends TestCase
{
    use DatabaseTransactions;

    private User $subject;
    private User $other;
    private int $agency = 978001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = User::factory()->create();
        $this->other = User::factory()->create();
    }

    private function gift(array $row): void
    {
        DB::table('gift_logs')->insert(array_merge([
            'giftId' => 1, 'giftName' => 'g', 'giftNum' => 1, 'giftPrice' => 0, 'total' => 0, LedgerNames::OWNER_COLUMN => 0, 'agency_id' => 0,
            'created_at' => '2026-03-10 12:00:00', 'updated_at' => '2026-03-10 12:00:00',
        ], $row));
    }

    /** @return array<string, mixed> the data the tab's view received */
    private function render(string $query): array
    {
        $captured = [];
        View::creator('gifts::profile_gift_log_tab', function ($view) use (&$captured) {
            $captured = $view->getData();
        });
        $request = Request::create('/admin/users/1?' . $query, 'GET');
        $this->app->instance('request', $request);

        GiftLogTab::render($this->subject, $request);

        return $captured;
    }

    public function test_the_receiver_side_sums_the_prices_of_what_the_subject_received(): void
    {
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 100]);
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 50]);
        $this->gift(['receiver_id' => $this->other->id, 'sender_id' => $this->subject->id, 'giftPrice' => 9000, 'total' => 9000]);

        $data = $this->render('tab=gift-log&gift_type=receiver');

        $this->assertSame('receiver', $data['giftType']);
        $this->assertEquals(150, $data['totalGiftCoins']);
        $this->assertEquals(150, $data['diamonds']);
        $this->assertSame(2, $data['giftSLogs']->total());
    }

    public function test_the_sender_side_multiplies_total_by_the_number_of_gifts(): void
    {
        $this->gift(['sender_id' => $this->subject->id, 'receiver_id' => $this->other->id, 'giftPrice' => 10, 'total' => 25, 'giftNum' => 4]);
        $this->gift(['sender_id' => $this->subject->id, 'receiver_id' => $this->other->id, 'giftPrice' => 10, 'total' => 5, 'giftNum' => 1]);
        $this->gift(['sender_id' => $this->other->id, 'receiver_id' => $this->subject->id, 'giftPrice' => 777, 'total' => 777]);

        $data = $this->render('tab=gift-log&gift_type=sender');

        $this->assertSame('sender', $data['giftType']);
        $this->assertEquals(105, $data['totalGiftCoins'], '25*4 + 5*1');
        $this->assertEquals(20, $data['diamonds'], 'the diamonds figure stays the sum of giftPrice');
        $this->assertSame(2, $data['giftSLogs']->total());
    }

    public function test_the_dates_narrow_the_list_and_both_ends_are_whole_days(): void
    {
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 1, 'created_at' => '2026-03-01 00:00:00']);
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 2, 'created_at' => '2026-03-05 23:59:59']);
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 4, 'created_at' => '2026-03-06 00:00:01']);

        $data = $this->render('tab=gift-log&start_at=2026-03-01&end_at=2026-03-05');

        $this->assertEquals(3, $data['totalGiftCoins']);
        $this->assertSame(2, $data['giftSLogs']->total());
    }

    public function test_the_start_date_is_the_start_of_its_day_whatever_time_it_carries(): void
    {
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 1, 'created_at' => '2026-03-01 08:00:00']);

        $this->assertEquals(1, $this->render('tab=gift-log&start_at=' . rawurlencode('2026-03-01 15:00:00') . '&end_at=2026-03-01')['totalGiftCoins']);
    }

    public function test_one_end_of_the_range_alone_is_no_date_filter(): void
    {
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 1, 'created_at' => '2020-01-01 00:00:00']);
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 2, 'created_at' => '2026-03-05 00:00:00']);

        $this->assertEquals(3, $this->render('tab=gift-log&start_at=2026-01-01')['totalGiftCoins']);
    }

    public function test_the_receiver_side_starts_on_the_subjects_agency_and_a_date_filter_drops_that_default(): void
    {
        $this->subject->forceFill(['agency_id' => $this->agency])->saveQuietly();
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 10, 'agency_id' => $this->agency]);
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 20, 'agency_id' => 0]);

        $this->assertEquals(10, $this->render('tab=gift-log')['totalGiftCoins'], 'no filter yet: the agency default');
        $this->assertEquals(30, $this->render('tab=gift-log&start_at=2026-03-01&end_at=2026-03-31')['totalGiftCoins'], 'a date filter: every agency');
        $this->assertEquals(30, $this->render('tab=gift-log&agency_id=0')['totalGiftCoins'], 'an explicit agency_id=0 is no filter at all, not even the default');
    }

    public function test_an_explicit_agency_can_only_narrow_and_a_foreign_one_shows_nothing(): void
    {
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 10, 'agency_id' => $this->agency]);
        $this->gift(['receiver_id' => $this->other->id, 'sender_id' => $this->other->id, 'giftPrice' => 999, 'agency_id' => $this->agency + 1]);

        $this->assertEquals(10, $this->render("tab=gift-log&agency_id={$this->agency}")['totalGiftCoins']);
        $this->assertSame(0, $this->render('tab=gift-log&agency_id=' . ($this->agency + 1))['giftSLogs']->total());
    }

    public function test_the_list_is_newest_first_ten_to_a_page_in_gift_page(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => $i]);
        }

        $first = $this->render('tab=gift-log')['giftSLogs'];
        $second = $this->render('tab=gift-log&gift_page=2')['giftSLogs'];

        $this->assertCount(10, $first);
        $this->assertCount(2, $second);
        $this->assertSame(12, $first->total());
        $this->assertEquals(12, $first->first()->giftPrice, 'newest first');
    }

    public function test_an_unknown_side_is_the_receiver_side_and_never_lists_the_platform(): void
    {
        $this->gift(['receiver_id' => $this->subject->id, 'sender_id' => $this->other->id, 'giftPrice' => 3]);
        $this->gift(['receiver_id' => $this->other->id, 'sender_id' => $this->other->id, 'giftPrice' => 7777]);

        $data = $this->render('tab=gift-log&gift_type=zzz');

        $this->assertSame('receiver', $data['giftType']);
        $this->assertEquals(3, $data['totalGiftCoins']);
    }

    public function test_the_tab_is_the_gifts_features_and_asks_to_sit_after_the_charge_button(): void
    {
        $this->assertSame('gifts', ProfileTabs::registered()['gift-log'] ?? null);

        $tab = collect(ProfileTabs::visibleTo(null))->firstWhere('key', 'gift-log');

        $this->assertNotNull($tab, 'the gift-log tab is listed for an admin with no extra permission');
        // The base keeps no anchor buttons (ProfileTabs::ANCHORS is empty), so the visible list never shows the request. What the gifts ASKED is
        // read from the registration itself: the tab is registered to sit after the charge button.
        $registered = (new \ReflectionProperty(ProfileTabs::class, 'tabs'))->getValue()[ProfileTabs::SURFACE_PROFILE]['gift-log'];
        $this->assertSame('charge', $registered['after']);
        $this->assertSame('gifts', $registered['owner']);
    }
}
