<?php

namespace Modules\Live\Tests\Feature\Regression;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\DetectsAdminExceptionPanel;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The live-rooms list's tabs (popular by `hot`, new within three days, hidden, country), the gifts of a stream on its profile (the rows of `gift_logs` whose
 * `room_id` is the stream's id, 15 to a page), and the delete of a stream taking its viewers with it (`live_session_viewers` has no foreign key).
 */
class LiveStreamsTabsGiftsAndDeleteTest extends RegressionTestCase
{
    use \Modules\Live\Tests\Support\OpensTheLiveSwitch;
    use \Modules\Live\Tests\Support\SignsIntoThePanel;
    use DetectsAdminExceptionPanel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLiveSwitch();
        foreach (['f_live__streams', 'live_session_viewers', 'gift_logs', 'countries', 'admin_users', 'admin_roles', 'admin_role_users', 'admin_permissions', 'admin_role_permissions'] as $t) {
            if (! Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }
    }

    /** the ids of $ids in the order the list shows them, for one request */
    private function orderShown(array $query, array $ids): array
    {
        $response = $this->get('/admin/live-rooms?' . http_build_query($query));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertNoAdminExceptionPanel($response, '/admin/live-rooms');
        $body = (string) $response->getContent();

        $at = [];
        foreach ($ids as $id) {
            $position = strpos($body, '/admin/live-rooms/' . $id . '"');
            if ($position !== false) {
                $at[$id] = $position;
            }
        }
        asort($at);

        return array_keys($at);
    }

    public function test_the_popular_tab_orders_by_hot_the_new_tab_keeps_the_last_three_days_and_the_country_tab_lists_the_country(): void
    {
        $country = $this->insertCountry();
        $cold = $this->seedStream($country, true, 0, ['hot' => 1, 'created_at' => now()->subDays(10)])['id'];
        $hottest = $this->seedStream($country, true, 0, ['hot' => 900, 'created_at' => now()->subDays(9)])['id'];
        $warm = $this->seedStream($country, true, 0, ['hot' => 50, 'created_at' => now()->subDays(8)])['id'];
        $fresh = $this->seedStream($country, true, 0, ['hot' => 0, 'created_at' => now()->subHour()])['id'];
        $this->loginAsPlatformAdmin();
        $ids = [$cold, $hottest, $warm, $fresh];

        $this->assertSame([$hottest, $warm, $cold, $fresh], $this->orderShown(['tab' => 'popular', 'country' => $country], $ids), 'popular: hot, highest first');
        $this->assertSame([$fresh], $this->orderShown(['tab' => 'last_create', 'country' => $country], $ids), 'new: only what was made in the last three days');
        $this->assertEqualsCanonicalizing($ids, $this->orderShown(['tab' => 'country', 'country' => $country], $ids), 'country: the streams of the country');
        $this->assertEqualsCanonicalizing($ids, $this->orderShown(['tab' => 'all', 'country' => $country], $ids), 'all');
    }

    public function test_the_hidden_tab_lists_only_owners_who_wear_the_live_pack_and_nothing_when_no_feature_knows_it(): void
    {
        if (\App\Support\UserExtensions::scopeFor('holdingLivePack') !== null) {
            $this->markTestSkipped('the Mall feature registers who wears a live pack in this run: the hidden tab then follows its packs, not this test\'s expectation of none.');
        }
        $country = $this->insertCountry();
        $stream = $this->seedStream($country, true, 1)['id'];
        $this->loginAsPlatformAdmin();

        $this->assertSame([], $this->orderShown(['tab' => 'hide_room', 'country' => $country], [$stream]), 'no feature says who wears the pack: nobody is hidden');
        $this->assertSame([$stream], $this->orderShown(['tab' => 'all', 'country' => $country], [$stream]));
    }

    private function giftLog(int $roomId, string $name, int $sender, int $receiver): void
    {
        DB::table('gift_logs')->insert([
            'giftId' => 1, 'giftName' => $name, 'giftNum' => 2, 'giftPrice' => 10, 'sender_id' => $sender, 'receiver_id' => $receiver,
            'room_id' => $roomId, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_profile_lists_the_gifts_of_its_stream_15_to_a_page_and_not_another_streams(): void
    {
        $country = $this->insertCountry();
        $stream = $this->seedStream($country);
        $other = $this->seedStream($country);
        $sender = $this->makeUser(['name' => 'QAGIFTSENDER' . uniqid()]);
        $ownerId = (int) DB::table('f_live__streams')->where('id', $stream['id'])->value('owner_id');
        for ($i = 1; $i <= 17; $i++) {
            $this->giftLog($stream['id'], 'QAGIFT-' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), $sender->id, $ownerId);
        }
        $this->giftLog($other['id'], 'QAGIFT-OTHER', $sender->id, $ownerId);
        $this->loginAsPlatformAdmin();

        $count = fn (string $body) => preg_match_all('/QAGIFT-\d\d/', $body);
        $first = $this->get('/admin/live-rooms/' . $stream['id']);
        $second = $this->get('/admin/live-rooms/' . $stream['id'] . '?gifts_page=2');

        $this->assertSame(200, $first->getStatusCode());
        $this->assertNoAdminExceptionPanel($first, 'show');
        $this->assertSame(15, $count((string) $first->getContent()), 'a page of gifts has 15');
        $this->assertSame(2, $count((string) $second->getContent()), 'the 2 left are on the second page');
        $this->assertStringContainsString($sender->name, (string) $first->getContent());
        $this->assertStringNotContainsString('QAGIFT-OTHER', (string) $first->getContent() . (string) $second->getContent(), 'the gifts of another stream are not here');
    }

    public function test_deleting_a_stream_leaves_no_viewer_rows_behind_for_one_or_a_batch(): void
    {
        $country = $this->insertCountry();
        $one = $this->seedStream($country, true, 3)['id'];
        $b1 = $this->seedStream($country, true, 2)['id'];
        $b2 = $this->seedStream($country, false, 1)['id'];
        $kept = $this->seedStream($country, true, 2)['id'];
        $this->loginAsPlatformAdmin();

        $this->delete('/admin/live-rooms/' . $one);
        $this->assertSame(0, DB::table('f_live__streams')->where('id', $one)->count());
        $this->assertSame(0, DB::table('live_session_viewers')->where('room_id', $one)->count(), 'its viewers went with it');

        $this->delete('/admin/live-rooms/' . $b1 . ',' . $b2);
        $this->assertSame(0, DB::table('f_live__streams')->whereIn('id', [$b1, $b2])->count());
        $this->assertSame(0, DB::table('live_session_viewers')->whereIn('room_id', [$b1, $b2])->count(), 'a batch too');

        $this->assertSame(2, DB::table('live_session_viewers')->where('room_id', $kept)->count(), 'the other stream keeps its viewers');
        $this->assertSame(0, DB::table('live_session_viewers')->whereIn('room_id', [$one, $b1, $b2])->count(), 'no viewer row without a stream');
    }
}
