<?php

namespace Modules\Mall\Tests\Feature;

use App\Facades\CustomNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Contracts\OwnedWares;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\Mall\Services\EloquentOwnedWares;
use Modules\Mall\Services\MallService;
use Modules\Mall\Services\StoreTypes;
use Modules\Mall\Support\NullPorts\NullOwnedWares;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner decision 11-03 / one store: what a user OWNS of one kind of product is asked from the OwnedWares port, which answers from the packs:
 * the held ones, the first use that starts the duration, the item a feature grants itself, and the admin's removal. Type 30 stands for any
 * kind a feature offers to the store; the port itself does not care which.
 */
class OwnedWaresPortTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    private const TYPE = 30;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        StoreTypes::offer(self::TYPE, 'owned_wares_test', 75);
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        DB::table('app_features')->updateOrInsert(['slug' => 'owned_wares_test'], ['name' => 'owned_wares_test', 'status' => 1]);
        Cache::forget('app_feature_status_owned_wares_test');
        $this->openTheWallet();
    }

    protected function tearDown(): void
    {
        StoreTypes::flush();
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function port(): OwnedWares
    {
        return app(OwnedWares::class);
    }

    private function ware(int $getType = 4, int $days = 7): Ware
    {
        return Ware::query()->create([
            'name' => 'QA-owned-' . uniqid(), 'show_img' => 'owned/' . uniqid() . '.png', 'enable' => 1, 'level' => 0, 'exp' => 0,
            'type' => self::TYPE, 'get_type' => $getType, 'price' => 100, 'expire' => $days, 'num' => 1,
        ]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function hold(int $userId, Ware $ware, array $attributes = []): Pack
    {
        $row = $attributes + [
            'user_id' => $userId, 'type' => $ware->type, 'get_type' => $ware->get_type, 'target_id' => $ware->id, 'num' => 1, 'is_read' => 1,
            'use_num' => 1, 'days' => 7, 'receive_type' => 'buy-ware',
        ];

        $oldData = array_key_exists('expire', $row) && $row['expire'] !== null && $row['expire'] <= time();
        if ($oldData || (int) $row['days'] < 1) {
            // an item whose time is over, held for good or with no duration is only ever old data: Pack::creating does not write one
            $id = DB::table('packs')->insertGetId($row + ['created_at' => now(), 'updated_at' => now()]);

            return Pack::query()->findOrFail($id);
        }

        return Pack::query()->create($row);
    }

    public function test_it_lists_what_the_user_holds_and_not_what_has_ended(): void
    {
        $user = $this->makeUser();
        $unopened = $this->hold($user->id, $this->ware(), ['expire' => null]);
        $running = $this->hold($user->id, $this->ware(), ['expire' => time() + 3600]);
        $forever = $this->hold($user->id, $this->ware(), ['expire' => 0]);
        $this->hold($user->id, $this->ware(), ['expire' => time() - 5]);
        $otherType = $this->ware();
        $otherType->update(['type' => 4]);
        $this->hold($user->id, $otherType, ['type' => 4, 'expire' => null]);
        $this->hold($this->makeUser()->id, $this->ware(), ['expire' => null]);

        $held = $this->port()->heldBy($user->id, self::TYPE);

        $this->assertSame([$forever->id, $running->id, $unopened->id], array_column($held, 'pack_id'), 'newest first, the ended one is gone, other types and users are not here');
        $this->assertNull($held[2]['expires_at'], 'not started yet');
        $this->assertSame(0, $held[0]['expires_at'], 'held for good (old data)');
        $this->assertSame($running->expire, $held[1]['expires_at']);
        $this->assertSame(['pack_id', 'ware_id', 'name', 'image', 'images', 'expires_at', 'days', 'source'], array_keys($held[0]));
        $this->assertSame(Ware::query()->find($unopened->target_id)->show_img, $held[2]['image']);
        $this->assertSame(7, $held[2]['days']);
    }

    public function test_the_images_of_held_packs_come_in_one_query_and_an_ended_pack_is_not_among_them(): void
    {
        $user = $this->makeUser();
        $unopened = $this->hold($user->id, $this->ware(), ['expire' => null]);
        $runningOwner = $this->makeUser()->id;
        $running = $this->hold($runningOwner, $this->ware(), ['expire' => time() + 3600]);
        $forever = $this->hold($user->id, $this->ware(), ['expire' => 0]);
        $ended = $this->hold($user->id, $this->ware(), ['expire' => time() - 5]);
        $revoked = $this->hold($user->id, $this->ware(5), ['expire' => time() + 3600]);
        $this->port()->revoke($revoked->id);
        $deleted = $this->hold($user->id, $this->ware(), ['expire' => null]);
        $deleted->delete();
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $asked = [$unopened->id => $user->id, $running->id => $runningOwner, $forever->id => $user->id, $ended->id => $user->id, $revoked->id => $user->id, $deleted->id => $user->id, 987654321 => $user->id];
        $images = $this->port()->imagesOfHeld($asked, self::TYPE);

        $this->assertSame(1, $queries);
        $this->assertEqualsCanonicalizing([$unopened->id, $running->id, $forever->id], array_keys($images));
        $this->assertSame(Ware::query()->find($running->target_id)->show_img, $images[$running->id]);
        $this->assertSame(Ware::query()->find($unopened->target_id)->show_img, $images[$unopened->id]);
        $queries = 0;
        $this->assertSame([], $this->port()->imagesOfHeld([], self::TYPE));
        $this->assertSame(0, $queries, 'nothing asked, nothing read');
    }

    public function test_the_images_of_held_packs_are_answered_only_for_the_expected_owner_and_type(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        $mine = $this->hold($owner->id, $this->ware(), ['expire' => null]);
        $private = $this->hold($owner->id, $this->ware(5), ['expire' => time() + 3600]);
        $otherKind = $this->ware();
        $otherKind->update(['type' => 4]);
        $dress = $this->hold($owner->id, $otherKind, ['type' => 4, 'expire' => null]);

        $this->assertSame([], $this->port()->imagesOfHeld([$mine->id => $stranger->id, $private->id => $stranger->id], self::TYPE), 'a pack id of somebody else proves nothing');
        $this->assertSame([], $this->port()->imagesOfHeld([$dress->id => $owner->id], self::TYPE), 'a pack of another type is not answered');
        $this->assertEqualsCanonicalizing([$mine->id, $private->id], array_keys($this->port()->imagesOfHeld([$mine->id => $owner->id, $private->id => $owner->id], self::TYPE)));
        $this->assertSame([$mine->id], array_keys($this->port()->imagesOfHeld([$mine->id => $owner->id, $private->id => $stranger->id], self::TYPE)), 'each pack is checked against its own expected owner');
    }

    public function test_a_product_with_an_open_and_a_locked_picture_answers_both_from_held_by_and_start(): void
    {
        $user = $this->makeUser();
        $ware = $this->ware();
        $ware->update(['img2' => 'seats/locked.png']);
        $pack = $this->hold($user->id, $ware, ['expire' => null]);
        $plain = $this->hold($user->id, $this->ware(), ['expire' => null]);
        $both = ['show_img' => $ware->show_img, 'img2' => 'seats/locked.png'];

        $held = array_column($this->port()->heldBy($user->id, self::TYPE), null, 'pack_id');

        $this->assertSame($both, $held[$pack->id]['images']);
        $this->assertNull($held[$plain->id]['images']['img2']);
        $this->assertSame($ware->show_img, $held[$pack->id]['image'], 'image is still the one picture');
        $this->assertSame($both, $this->port()->start($user->id, $pack->id)['images']);
    }

    public function test_held_by_many_answers_every_user_in_one_query_and_leaves_out_the_one_with_nothing(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();
        $none = $this->makeUser();
        $aOldWare = $this->ware();
        $aNewWare = $this->ware();
        $bWare = $this->ware();
        $aOldWare->update(['name' => 'Seat-A-old', 'img2' => 'seats/a-old-locked.png']);
        $aNewWare->update(['name' => 'Seat-A-new', 'img2' => 'seats/a-new-locked.png']);
        $bWare->update(['name' => 'Seat-B', 'img2' => null]);
        $aOld = $this->hold($a->id, $aOldWare, ['expire' => null, 'days' => 4]);
        $aNew = $this->hold($a->id, $aNewWare, ['expire' => time() + 3600, 'days' => 9]);
        $bOne = $this->hold($b->id, $bWare, ['expire' => 0, 'days' => 5]);
        $this->hold($a->id, $this->ware(), ['expire' => time() - 5]);
        $otherKind = $this->ware();
        $otherKind->update(['type' => 4]);
        $this->hold($none->id, $otherKind, ['type' => 4, 'expire' => null]);
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $many = $this->port()->heldByMany([$a->id, $b->id, $none->id, 987654321, $a->id], self::TYPE);

        $this->assertSame(1, $queries, 'one query for all of them');
        $this->assertEqualsCanonicalizing([$a->id, $b->id], array_keys($many), 'the user with nothing of this kind is not in the answer');
        $this->assertSame([$aNew->id, $aOld->id], array_column($many[$a->id], 'pack_id'), 'newest first, the ended one is gone');
        $this->assertSame([$bOne->id], array_column($many[$b->id], 'pack_id'));
        // the values written to the rows, item by item (heldBy reads through the same query, so it cannot be the yardstick)
        $this->assertSame([
            ['pack_id' => $aNew->id, 'ware_id' => $aNewWare->id, 'name' => 'Seat-A-new', 'image' => $aNewWare->show_img, 'images' => ['show_img' => $aNewWare->show_img, 'img2' => 'seats/a-new-locked.png'], 'expires_at' => (int) $aNew->expire, 'days' => 9, 'source' => 'shop'],
            ['pack_id' => $aOld->id, 'ware_id' => $aOldWare->id, 'name' => 'Seat-A-old', 'image' => $aOldWare->show_img, 'images' => ['show_img' => $aOldWare->show_img, 'img2' => 'seats/a-old-locked.png'], 'expires_at' => null, 'days' => 4, 'source' => 'shop'],
        ], $many[$a->id]);
        $this->assertSame([
            ['pack_id' => $bOne->id, 'ware_id' => $bWare->id, 'name' => 'Seat-B', 'image' => $bWare->show_img, 'images' => ['show_img' => $bWare->show_img, 'img2' => null], 'expires_at' => 0, 'days' => 5, 'source' => 'shop'],
        ], $many[$b->id]);
        $this->assertSame($this->port()->heldBy($a->id, self::TYPE), $many[$a->id], 'the same items heldBy answers');
        $this->assertSame($this->port()->heldBy($b->id, self::TYPE), $many[$b->id]);
        $queries = 0;
        $this->assertSame([], $this->port()->heldByMany([], self::TYPE));
        $this->assertSame(0, $queries, 'nobody asked, nothing read');
    }

    public function test_the_source_comes_from_the_product_the_pack_and_the_sender(): void
    {
        $user = $this->makeUser();
        $bought = $this->hold($user->id, $this->ware(), ['expire' => null]);
        $gift = $this->hold($user->id, $this->ware(), ['expire' => null, 'sender_id' => $this->makeUser()->id, 'receive_type' => 'send-ware']);
        $prize = $this->hold($user->id, $this->ware(2), ['expire' => null, 'receive_type' => 'event']);
        $box = $this->hold($user->id, $this->ware(3), ['expire' => null, 'receive_type' => 'box']);
        $uploaded = $this->hold($user->id, $this->ware(5), ['expire' => null]);

        $sources = array_column($this->port()->heldBy($user->id, self::TYPE), 'source', 'pack_id');

        $this->assertSame('shop', $sources[$bought->id]);
        $this->assertSame('gift', $sources[$gift->id]);
        $this->assertSame('reward', $sources[$prize->id]);
        $this->assertSame('reward', $sources[$box->id]);
        $this->assertSame('upload', $sources[$uploaded->id]);
    }

    public function test_the_first_use_starts_the_duration_from_now_and_nothing_else_moves(): void
    {
        Carbon::setTestNow('2026-11-12 10:00:00');
        $user = $this->makeUser();
        $ware = $this->ware(4, 9);
        $pack = $this->hold($user->id, $ware, ['expire' => null, 'days' => 9]);
        $dressBefore = DB::table('users')->where('id', $user->id)->first();

        $started = $this->port()->start($user->id, $pack->id);

        $this->assertSame(['pack_id' => $pack->id, 'ware_id' => $ware->id, 'image' => $ware->show_img, 'images' => ['show_img' => $ware->show_img, 'img2' => null], 'expires_at' => Carbon::now()->addDays(9)->timestamp], $started);
        $row = DB::table('packs')->where('id', $pack->id)->first();
        $this->assertSame($started['expires_at'], (int) $row->expire, 'written, and not turned into a permanent item');
        $this->assertSame(0, (int) $row->is_used, 'the item is not worn');
        $this->assertEquals($dressBefore, DB::table('users')->where('id', $user->id)->first(), 'no user column moved');
    }

    public function test_a_second_start_answers_the_same_end_and_writes_nothing(): void
    {
        Carbon::setTestNow('2026-11-12 10:00:00');
        $user = $this->makeUser();
        $pack = $this->hold($user->id, $this->ware(), ['expire' => null, 'days' => 5]);
        $first = $this->port()->start($user->id, $pack->id);
        $updatedAt = DB::table('packs')->where('id', $pack->id)->value('updated_at');

        Carbon::setTestNow('2026-11-12 15:30:00');
        $updates = 0;
        DB::listen(function ($query) use (&$updates) {
            if (str_starts_with(strtolower($query->sql), 'update')) {
                $updates++;
            }
        });
        $second = $this->port()->start($user->id, $pack->id);

        $this->assertSame($first, $second);
        $this->assertSame(0, $updates, 'idempotent: no write');
        $this->assertSame($updatedAt, DB::table('packs')->where('id', $pack->id)->value('updated_at'));
    }

    public function test_start_writes_under_a_row_lock_inside_one_transaction_and_never_opens_a_second(): void
    {
        $user = $this->makeUser();
        $pack = $this->hold($user->id, $this->ware(), ['expire' => null]);
        $sql = [];
        DB::listen(function ($query) use (&$sql) {
            $sql[] = strtolower($query->sql);
        });
        // a nested transaction is a SAVEPOINT the query log never shows: the event of its beginning is what tells
        $begun = 0;
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\TransactionBeginning::class, function () use (&$begun) {
            $begun++;
        });

        $this->port()->start($user->id, $pack->id);

        $locked = array_filter($sql, fn ($s) => str_contains($s, 'from `packs`') && str_contains($s, 'for update'));
        $this->assertNotEmpty($locked, 'the pack row is locked before it is read for the write');
        $this->assertSame(0, $begun, 'the caller already holds a transaction: no second one');
        $this->assertSame(1, DB::transactionLevel(), 'the level is the caller\'s');
    }

    public function test_start_refuses_what_is_not_the_users_what_has_ended_what_is_missing_and_a_type_the_store_does_not_know(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $ended = $this->hold($user->id, $this->ware(), ['expire' => time() - 5]);
        $theirs = $this->hold($other->id, $this->ware(), ['expire' => null]);
        $unknown = $this->hold($user->id, $this->ware(), ['expire' => null, 'type' => 99]);
        $noDays = $this->hold($user->id, $this->ware(), ['expire' => null, 'days' => 0]);

        $this->assertNull($this->port()->start($user->id, $ended->id), 'an ended pack');
        $this->assertNull($this->port()->start($user->id, $theirs->id), 'another user\'s pack');
        $this->assertNull($this->port()->start($user->id, 987654321), 'no such pack');
        $this->assertNull($this->port()->start($user->id, $unknown->id), 'a type the store does not know');
        $this->assertNull($this->port()->start($user->id, $noDays->id), 'a pack with no duration is never started as "for good"');

        $this->assertNull(DB::table('packs')->where('id', $theirs->id)->value('expire'), 'nothing was written');
        $this->assertNull(DB::table('packs')->where('id', $noDays->id)->value('expire'));
        $this->assertSame((int) $ended->expire, (int) DB::table('packs')->where('id', $ended->id)->value('expire'));
    }

    public function test_a_pack_held_for_good_starts_as_it_is(): void
    {
        $user = $this->makeUser();
        $pack = $this->hold($user->id, $this->ware(), ['expire' => 0]);

        $this->assertSame(0, $this->port()->start($user->id, $pack->id)['expires_at']);
        $this->assertSame(0, (int) DB::table('packs')->where('id', $pack->id)->value('expire'));
    }

    public function test_grant_own_makes_a_hidden_product_and_a_pack_whose_time_runs_from_now(): void
    {
        Carbon::setTestNow('2026-11-12 10:00:00');
        $user = $this->makeUser();

        $packId = $this->port()->grantOwn($user->id, self::TYPE, 'uploads/mine.png', 'Mine', 14);

        $pack = DB::table('packs')->where('id', $packId)->first();
        $ware = DB::table('wares')->where('id', $pack->target_id)->first();
        $this->assertSame([self::TYPE, 5, 2, 0, 'uploads/mine.png', 14], [(int) $ware->type, (int) $ware->get_type, (int) $ware->enable, (int) $ware->price, $ware->show_img, (int) $ware->expire]);
        $this->assertSame([$user->id, self::TYPE, 5, 1, 14, Carbon::now()->addDays(14)->timestamp], [(int) $pack->user_id, (int) $pack->type, (int) $pack->get_type, (int) $pack->num, (int) $pack->days, (int) $pack->expire]);
        $held = $this->port()->heldBy($user->id, self::TYPE);
        $this->assertSame([$packId], array_column($held, 'pack_id'));
        $this->assertSame('upload', $held[0]['source']);
        $this->assertSame('uploads/mine.png', $held[0]['image']);
    }

    public function test_grant_own_with_no_duration_or_no_image_throws_and_writes_nothing(): void
    {
        $user = $this->makeUser();
        $wares = DB::table('wares')->count();
        $packs = DB::table('packs')->count();

        foreach ([[0, 'a.png'], [-3, 'a.png'], [7, ''], [7, '   ']] as [$days, $image]) {
            try {
                $this->port()->grantOwn($user->id, self::TYPE, $image, 'x', $days);
                $this->fail("days {$days} image '{$image}' was accepted");
            } catch (\InvalidArgumentException) {
                $this->assertSame($wares, DB::table('wares')->count());
                $this->assertSame($packs, DB::table('packs')->count());
            }
        }
    }

    public function test_the_store_neither_lists_nor_sells_an_item_a_user_owns_by_himself(): void
    {
        $owner = $this->makeUser();
        $packId = $this->port()->grantOwn($owner->id, self::TYPE, 'uploads/mine.png', 'Mine', 14);
        $wareId = (int) DB::table('packs')->where('id', $packId)->value('target_id');

        $this->assertNull(app(\Modules\Mall\Contracts\WareCatalog::class)->forSale($wareId));
        $this->assertNotContains($wareId, app(\Modules\Mall\Contracts\WareCatalog::class)->onSale(self::TYPE)->pluck('id')->all());

        $buyer = $this->makeUser(['coin_balance' => 100000]);
        $response = app(MallService::class)->buyWares($buyer, $wareId, 1);

        $this->assertNotSame(200, $response->getStatusCode());
        $this->assertSame(100000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
        $this->assertSame(0, DB::table('packs')->where('user_id', $buyer->id)->count());

        // the same type, put on sale the usual way, is sold: the refusal above is about get_type 5 and not about the type
        $sellable = $this->ware(4);
        $this->assertSame(200, app(MallService::class)->buyWares($buyer, $sellable->id, 1)->getStatusCode());
    }

    public function test_revoke_ends_the_item_now_keeps_the_row_and_answers_false_the_second_time(): void
    {
        $user = $this->makeUser();
        $pack = $this->hold($user->id, $this->ware(5), ['expire' => time() + 86400]);
        $unopened = $this->hold($user->id, $this->ware(5), ['expire' => null]);
        $sql = [];
        DB::listen(function ($query) use (&$sql) {
            $sql[] = strtolower($query->sql);
        });

        $this->assertTrue($this->port()->revoke($pack->id));
        $this->assertTrue($this->port()->revoke($unopened->id));
        $this->assertFalse($this->port()->revoke($pack->id), 'already ended');
        $this->assertFalse($this->port()->revoke(987654321), 'no such pack');

        $this->assertLessThan(time(), (int) DB::table('packs')->where('id', $pack->id)->value('expire'));
        $this->assertNull(DB::table('packs')->where('id', $pack->id)->value('deleted_at'), 'the row stays');
        $this->assertSame([], $this->port()->heldBy($user->id, self::TYPE));
        $this->assertNull($this->port()->start($user->id, $pack->id), 'and it cannot be started again');
        $this->assertNotEmpty(array_filter($sql, fn ($s) => str_contains($s, 'from `packs`') && str_contains($s, 'for update')));
    }

    public function test_revoke_never_ends_a_bought_gifted_or_prize_pack(): void
    {
        $user = $this->makeUser();
        $packs = [
            $this->hold($user->id, $this->ware(4), ['expire' => time() + 86400]),
            $this->hold($user->id, $this->ware(2), ['expire' => null, 'sender_id' => $this->makeUser()->id]),
            $this->hold($user->id, $this->ware(3), ['expire' => null]),
        ];

        foreach ($packs as $pack) {
            $this->assertFalse($this->port()->revoke($pack->id));
            $this->assertSame($pack->expire === null ? null : (int) $pack->expire, DB::table('packs')->where('id', $pack->id)->value('expire') === null ? null : (int) DB::table('packs')->where('id', $pack->id)->value('expire'));
        }
    }

    public function test_grant_own_refuses_without_a_transaction_an_unknown_type_an_unknown_user_and_long_text(): void
    {
        $user = $this->makeUser();
        $wares = DB::table('wares')->count();
        $packs = DB::table('packs')->count();
        $port = $this->port();

        foreach ([
            [$user->id, 999, 'a.png', 'x'],
            [987654321, self::TYPE, 'a.png', 'x'],
            [$user->id, self::TYPE, str_repeat('a', 256), 'x'],
            [$user->id, self::TYPE, 'a.png', str_repeat('n', 256)],
            [$user->id, self::TYPE, 'a.png', '  '],
            [$user->id, self::TYPE, '../a.png', 'x'],
            [$user->id, self::TYPE, 'uploads/../../a.png', 'x'],
            [$user->id, self::TYPE, '/etc/a.png', 'x'],
            [$user->id, self::TYPE, 'https://evil.test/a.png', 'x'],
            [$user->id, self::TYPE, 'javascript:alert(1)', 'x'],
            [$user->id, self::TYPE, 'a<b>.png', 'x'],
            [$user->id, self::TYPE, 'a\b.png', 'x'],
            [$user->id, self::TYPE, "a\nb.png", 'x'],
            [$user->id, self::TYPE, "a.png\0", 'x'],
            [$user->id, self::TYPE, "a/b.png\n", 'x'],
            [$user->id, self::TYPE, "a/b.png\r\n", 'x'],
            [$user->id, self::TYPE, '%2e%2e/x.png', 'x'],
            [$user->id, self::TYPE, 'uploads/%2E%2E/x.png', 'x'],
            [$user->id, self::TYPE, 'a/b.png%00', 'x'],
            [$this->deletedUserId(), self::TYPE, 'a.png', 'x'],
        ] as [$id, $type, $image, $name]) {
            try {
                $port->grantOwn($id, $type, $image, $name, 7);
                $this->fail('accepted');
            } catch (\InvalidArgumentException) {
                $this->assertSame([$wares, $packs], [DB::table('wares')->count(), DB::table('packs')->count()]);
            }
        }

        // the test itself runs inside a transaction: step out of it for the one call that must be refused
        DB::rollBack();
        try {
            $port->grantOwn($user->id, self::TYPE, 'a.png', 'x', 7);
            $this->fail('written outside a transaction');
        } catch (\LogicException $refused) {
            // an InvalidArgumentException is a LogicException too: it must be the transaction that is refused (the user is gone with the rollback)
            $this->assertNotInstanceOf(\InvalidArgumentException::class, $refused);
            $this->assertStringContainsString('transaction', $refused->getMessage());
        } finally {
            DB::beginTransaction();
        }
    }

    private function deletedUserId(): int
    {
        $user = $this->makeUser();
        $user->delete();
        $this->assertNotNull(DB::table('users')->where('id', $user->id)->value('deleted_at'), 'the fixture is a soft-deleted user');

        return $user->id;
    }

    public function test_grant_own_accepts_a_plain_relative_path_with_a_space_a_dot_or_non_latin_letters(): void
    {
        $user = $this->makeUser();

        foreach (['uploads/room backgrounds/my.bg.png', 'uploads/2026/11/خلفية.png', 'a-b_c.webp'] as $image) {
            $packId = $this->port()->grantOwn($user->id, self::TYPE, $image, 'x', 3);
            $this->assertSame($image, $this->port()->heldBy($user->id, self::TYPE)[0]['image']);
            $this->assertGreaterThan(0, $packId);
        }
    }

    public function test_revoke_of_an_item_that_had_already_ended_changes_nothing(): void
    {
        $user = $this->makeUser();
        $ended = $this->hold($user->id, $this->ware(5), ['expire' => time() - 3600]);

        $this->assertFalse($this->port()->revoke($ended->id));
        $this->assertSame((int) $ended->expire, (int) DB::table('packs')->where('id', $ended->id)->value('expire'));
    }

    public function test_the_null_port_holds_nothing_and_refuses_a_grant(): void
    {
        $null = new NullOwnedWares();

        $this->assertSame([], $null->heldBy(1, self::TYPE));
        $this->assertSame([], $null->heldByMany([1, 2], self::TYPE));
        $this->assertSame([], $null->imagesOfHeld([1 => 1], self::TYPE));
        $this->assertNull($null->start(1, 1));
        $this->assertFalse($null->revoke(1));
        $this->expectException(\LogicException::class);
        $null->grantOwn(1, self::TYPE, 'a.png', 'a', 7);
    }

    public function test_the_bag_binds_the_real_port(): void
    {
        $this->assertInstanceOf(EloquentOwnedWares::class, $this->port());
    }
}
