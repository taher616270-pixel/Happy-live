<?php

namespace Modules\Vip\Tests\Feature\Wear;

use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Mall\Services\Wear\WearService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\SpecialId\Entities\SpecialHistory;
use Modules\SpecialId\Entities\SpecialIdNumber;
use Modules\SpecialId\Services\SpecialIdKeeper;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Helpers\VipCommon;
use Modules\Vip\Repositories\UserVipRepository;
use Tests\TestCase;

/**
 * #630 batch 3: the last writers of packs.is_used outside WearService. Each test was run on the code BEFORE the change
 * (the ones that say "same before and after" passed there too), so the conversion keeps what the writer did.
 *
 *  - a special ID (type 25) (#722): the pack waits in the bag; WearService's first wear starts the clock and writes users.special_id
 *  - VipCommon::deactivateOldUserPacks / EloquentVipBag::giveOne, UserCommon::addWareToUser (a grant that opens a pack it holds)
 *  - the dead UserVipRepository::updateIsUsed* chain is gone
 */
class WearBatch3WritersTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;

    use \Modules\Vip\Tests\Support\RequiresTheStore;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_caller_asking_for_is_used_one_gets_nothing_written_when_the_wear_fails',
        'test_a_grant_that_does_not_open_leaves_an_unopened_pack_unopened',
        'test_a_grant_that_opens_an_unopened_bubble_the_user_holds_wears_it_without_counting_a_use',
        'test_a_grant_that_opens_an_unopened_privilege_the_user_holds_switches_it_on',
        'test_a_new_pack_the_grant_asks_to_open_is_worn_and_a_new_privilege_is_on_with_use_num_untouched',
        'test_a_new_couple_card_is_running_when_granted',
        'test_a_new_vip_privilege_pack_is_on_and_a_new_vip_bubble_is_worn_without_counting_a_use',
        'test_activating_a_vip_again_puts_its_existing_pack_back_on_without_counting_a_use',
        'test_an_existing_vip_privilege_pack_is_switched_on_again',
        'test_an_old_vip_pack_that_is_still_on_goes_off_and_the_column_follows',
        'test_an_old_vip_privilege_pack_that_is_still_on_goes_off',
        'test_the_panels_old_dedicate_action_decides_its_start_in_the_wear_service',
    ];

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function user(array $extra = []): User
    {
        $id = DB::table('users')->insertGetId($extra + ['name' => 'WB3', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::withTrashed()->findOrFail($id);
    }

    private function ware(int $type, array $extra = []): Ware
    {
        return Ware::create($extra + ['name' => 'WB3-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => '1.png']);
    }

    private function pack(User $user, Ware $ware, array $extra = []): Pack
    {
        $id = DB::table('packs')->insertGetId($extra + [
            'user_id' => $user->id, 'type' => $ware->type, 'target_id' => $ware->id, 'is_used' => 0, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Pack::findOrFail($id);
    }

    private function col(User $user, string $col): mixed
    {
        return DB::table('users')->where('id', $user->id)->value($col);
    }

    private function row(Pack $pack): object
    {
        return DB::table('packs')->where('id', $pack->id)->first();
    }

    // ───────────── the special id: POST /api/use-special-id (SpecialIdKeeper::wear) ─────────────
    // The special id left the store (owner's decision: the special id is a feature of its own), so these are written on the SpecialId feature's
    // own write path, with the guards the bag's wear had: a stale holder lets go before the UNIQUE index, the clock starts at the first wear, the history is written.

    private function idNumber(int $days = 10): SpecialIdNumber
    {
        return SpecialIdNumber::create(['value' => '7' . random_int(100000, 999999), 'price' => 1, 'days' => $days, 'enable' => 1, 'for_sale' => 1]);
    }

    private function wearVia(User $user, SpecialIdNumber $number, bool $on): \Illuminate\Testing\TestResponse
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/use-special-id', ['item_id' => $number->id, 'used' => $on]);
    }

    public function test_wearing_a_special_id_releases_a_stale_holder_of_the_same_value_first(): void
    {
        $this->requireFeatures('SpecialId');   // the special id is its own feature's: judged where it is installed
        // user_special_ids.value is UNIQUE: the keeper must free the value from a stale holder BEFORE the new row is written, which the index refuses otherwise
        $user = $this->user();
        $number = $this->idNumber();
        app(SpecialIdKeeper::class)->give($number->id, $user->id, 'buy');
        $stale = $this->user();
        DB::table('user_special_ids')->insert(['user_id' => $stale->id, 'value' => $number->value, 'created_at' => now(), 'updated_at' => now()]);

        $this->wearVia($user, $number, true)->assertOk();

        $this->assertSame((string) $number->value, (string) DB::table('user_special_ids')->where('user_id', $user->id)->value('value'));
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $stale->id)->value('value'));
    }

    public function test_a_holder_of_the_value_with_a_running_number_is_not_robbed_by_a_wear(): void
    {
        $this->requireFeatures('SpecialId');   // the special id is its own feature's: judged where it is installed
        $holder = $this->user();
        $thief = $this->user();
        $number = $this->idNumber();
        app(SpecialIdKeeper::class)->give($number->id, $holder->id, 'buy');
        $this->wearVia($holder, $number, true)->assertOk();

        $this->wearVia($thief, $number, true)->assertStatus(404);

        $this->assertSame((string) $number->value, (string) DB::table('user_special_ids')->where('user_id', $holder->id)->value('value'));
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $thief->id)->value('value'));
        $this->assertSame($holder->id, (int) $number->refresh()->holder_user_id);
    }

    public function test_giving_a_special_id_wears_nothing_and_leaves_the_history_alone(): void
    {
        $this->requireFeatures('SpecialId');   // the special id is its own feature's: judged where it is installed
        // #722: the id waits unopened; only the wear writes the clock, user_special_ids and the history
        $user = $this->user();
        $old = $this->idNumber();
        SpecialHistory::create(['user_id' => $user->id, 'ware_id' => $old->id, 'status' => 1]);
        $number = $this->idNumber(7);

        app(SpecialIdKeeper::class)->give($number->id, $user->id, 'admin');

        $number->refresh();
        $this->assertSame($user->id, (int) $number->holder_user_id);
        $this->assertNull($number->started_at);
        $this->assertNull($number->ends_at);
        $this->assertSame(7, (int) $number->days);
        $this->assertNull(DB::table('user_special_ids')->where('user_id', $user->id)->value('value'));
        $this->assertSame(1, (int) SpecialHistory::where('user_id', $user->id)->where('ware_id', $old->id)->value('status'));
        $this->assertNull(SpecialHistory::where('user_id', $user->id)->where('ware_id', $number->id)->value('status'));
    }

    public function test_the_first_wear_of_a_special_id_starts_its_clock_and_mirrors_it_and_writes_the_history(): void
    {
        $this->requireFeatures('SpecialId');   // the special id is its own feature's: judged where it is installed
        $user = $this->user();
        $number = $this->idNumber(10);
        app(SpecialIdKeeper::class)->give($number->id, $user->id, 'buy');

        $this->wearVia($user, $number, true)->assertOk();

        $number->refresh();
        $this->assertEqualsWithDelta(time(), (int) $number->started_at, 5);
        $this->assertEqualsWithDelta(time() + 10 * 86400, (int) $number->ends_at, 5);
        $this->assertSame((string) $number->value, (string) DB::table('user_special_ids')->where('user_id', $user->id)->value('value'));
        $this->assertSame(1, (int) SpecialHistory::where('user_id', $user->id)->where('ware_id', $number->id)->value('status'));

        // a second wear after a take-off does not restart the clock
        $started = (int) $number->started_at;
        DB::table('f_special_id__numbers')->where('id', $number->id)->update(['started_at' => $started - 3600, 'ends_at' => (int) $number->ends_at - 3600]);
        $this->wearVia($user, $number, false)->assertOk();
        $this->wearVia($user, $number, true)->assertOk();
        $this->assertSame($started - 3600, (int) $number->refresh()->started_at);
    }

    public function test_wearing_another_id_turns_the_first_one_off_in_the_history_and_taking_off_clears_the_row(): void
    {
        $this->requireFeatures('SpecialId');   // the special id is its own feature's: judged where it is installed
        $user = $this->user();
        $a = $this->idNumber();
        $b = $this->idNumber();
        app(SpecialIdKeeper::class)->give($a->id, $user->id, 'buy');
        app(SpecialIdKeeper::class)->give($b->id, $user->id, 'buy');

        $this->wearVia($user, $a, true)->assertOk();
        $this->wearVia($user, $b, true)->assertOk();

        $this->assertSame((string) $b->value, (string) DB::table('user_special_ids')->where('user_id', $user->id)->value('value'));
        $this->assertSame(0, (int) SpecialHistory::where('user_id', $user->id)->where('ware_id', $a->id)->value('status'));
        $this->assertSame(1, (int) SpecialHistory::where('user_id', $user->id)->where('ware_id', $b->id)->value('status'));

        $this->wearVia($user, $b, false)->assertOk();

        $this->assertNull(DB::table('user_special_ids')->where('user_id', $user->id)->value('value'));
        $this->assertSame(0, (int) SpecialHistory::where('user_id', $user->id)->where('ware_id', $b->id)->value('status'));
    }

    public function test_the_special_id_model_hooks_write_nothing_about_what_is_worn(): void
    {
        $this->requireFeatures('SpecialId');   // the special id is its own feature's: judged where it is installed
        $src = (string) file_get_contents(base_path('Modules/SpecialId/Entities/UserSpecialId.php'));
        $this->assertDoesNotMatchRegularExpression("/['\"](is_used|special_id)['\"]\s*=>/", $src);
        $this->assertStringNotContainsString('activateSpecialId', (string) file_get_contents(base_path('Modules/Mall/Services/Wear/WearService.php')));
    }

    // ───────────── VipCommon ─────────────

    /** @return array{0: OVip, 1: Ware|null} */
    private function vip(int $type, bool $withWare = true): array
    {
        $level = random_int(100, 250);
        while (OVip::query()->where('level', $level)->exists() || Ware::query()->where('level', $level)->where('get_type', 1)->exists()) {
            $level = random_int(100, 900);
        }
        $vip = OVip::create(['name' => 'WB3-VIP-' . uniqid(), 'level' => $level, 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        $ware = $withWare ? $this->ware($type, ['get_type' => 1, 'level' => $vip->level, 'is_active_for_vip' => 1]) : null;
        $priv = DB::table('vip_privileges')->insertGetId(['name' => 'WB3-PRIV-' . uniqid(), 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
        $vip->privilegs()->attach($priv);

        return [$vip, $ware];
    }

    private function userVip(User $user, OVip $vip, array $extra = []): UserVip
    {
        return UserVip::create($extra + [
            'type' => 0, 'sender_id' => 0, 'user_id' => $user->id, 'vip_id' => $vip->id, 'expire' => null, 'days' => 30, 'qty' => 1,
            'price' => $vip->price, 'total' => $vip->price, 'is_used' => 0, 'using' => 0, 'num_used' => 0,
        ]);
    }

    public function test_a_new_vip_privilege_pack_is_on_and_a_new_vip_bubble_is_worn_without_counting_a_use(): void
    {
        [$vipP, $priv] = $this->vip(13);
        [$vipB, $bubble] = $this->vip(5);
        $user = $this->user();

        VipCommon::handleVipActivation($this->userVip($user, $vipP)->fresh());
        VipCommon::handleVipActivation($this->userVip($user, $vipB)->fresh());

        $p = Pack::query()->where('user_id', $user->id)->where('target_id', $priv->id)->firstOrFail();
        $b = Pack::query()->where('user_id', $user->id)->where('target_id', $bubble->id)->firstOrFail();
        $this->assertSame(1, (int) $this->row($b)->is_used);
        $this->assertSame((int) $bubble->id, (int) $this->col($user, 'dress_2'));
        $this->assertSame((int) $bubble->num, (int) $this->row($b)->use_num, 'a grant is not a use: use_num is the ware\'s own number, as before');
        // the second VIP took the first one off (deactivateOtherUserVips): its privilege pack is off
        $this->assertSame(0, (int) $this->row($p)->is_used);
    }

    public function test_activating_a_vip_again_puts_its_existing_pack_back_on_without_counting_a_use(): void
    {
        [$vip, $bubble] = $this->vip(5);
        $user = $this->user();
        $userVip = $this->userVip($user, $vip);
        VipCommon::handleVipActivation($userVip->fresh());
        $pack = Pack::query()->where('user_id', $user->id)->where('target_id', $bubble->id)->firstOrFail();
        app(WearService::class)->unwear($user, $pack, \Modules\Mall\Services\Wear\WearSource::Bag);
        $this->assertSame(0, (int) $this->row($pack)->is_used);
        $useNum = (int) $this->row($pack)->use_num;

        VipCommon::handleVipActivation($userVip->fresh());   // using = 1 now: a reactivation

        $this->assertSame(1, (int) $this->row($pack)->is_used);
        $this->assertSame($useNum, (int) $this->row($pack)->use_num);
        $this->assertSame((int) $bubble->id, (int) $this->col($user, 'dress_2'));
    }

    public function test_an_existing_vip_privilege_pack_is_switched_on_again(): void
    {
        [$vip, $priv] = $this->vip(13);
        $user = $this->user();
        $userVip = $this->userVip($user, $vip);
        VipCommon::handleVipActivation($userVip->fresh());
        $pack = Pack::query()->where('user_id', $user->id)->where('target_id', $priv->id)->firstOrFail();
        DB::table('packs')->where('id', $pack->id)->update(['is_used' => 0]);

        VipCommon::handleVipActivation($userVip->fresh());

        $this->assertSame(1, (int) $this->row($pack)->is_used);
    }

    public function test_an_old_vip_pack_that_is_still_on_goes_off_and_the_column_follows(): void
    {
        // a pack of a VIP whose row ended while the pack stayed on (legacy shape), and the new VIP has no item of that type
        [$old, $oldBubble] = $this->vip(5);
        [$new] = $this->vip(5, false);   // a level with a bubble privilege and no bubble ware
        $user = $this->user();
        $oldVip = $this->userVip($user, $old, ['expire' => time() - 100, 'is_used' => 1, 'using' => 1]);
        $stale = $this->pack($user, $oldBubble, ['is_used' => 1, 'get_type' => 1, 'vip_user_id' => $oldVip->id]);
        DB::table('users')->where('id', $user->id)->update(['dress_2' => $oldBubble->id]);

        VipCommon::handleVipActivation($this->userVip($user, $new)->fresh());

        $this->assertSame(0, (int) $this->row($stale)->is_used, 'same before and after: the old VIP\'s pack is off');
        $this->assertNull($this->col($user, 'dress_2'), 'new: the column no longer points at the pack that went off');
    }

    public function test_an_old_vip_privilege_pack_that_is_still_on_goes_off(): void
    {
        [$old, $oldPriv] = $this->vip(13);
        [$new] = $this->vip(13, false);
        $user = $this->user();
        $oldVip = $this->userVip($user, $old, ['expire' => time() - 100, 'is_used' => 1, 'using' => 1]);
        $stale = $this->pack($user, $oldPriv, ['is_used' => 1, 'get_type' => 1, 'vip_user_id' => $oldVip->id]);

        VipCommon::handleVipActivation($this->userVip($user, $new)->fresh());

        $this->assertSame(0, (int) $this->row($stale)->is_used);
    }

    // ───────────── UserCommon::addWareToUser: a grant that opens a pack the user holds unopened ─────────────

    public function test_a_grant_that_opens_an_unopened_bubble_the_user_holds_wears_it_without_counting_a_use(): void
    {
        $user = $this->user();
        $ware = $this->ware(5);
        $held = $this->pack($user, $ware, ['expire' => null, 'using' => 0, 'days' => 5, 'use_num' => 3]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'dash-dedicate', 0, ['expire' => time() + 7 * 86400, 'is_used' => 1, 'using' => 1]));

        $row = $this->row($held);
        $this->assertSame(1, (int) $row->is_used);
        $this->assertSame(1, (int) $row->using);
        $this->assertEqualsWithDelta(time() + 12 * 86400, (int) $row->expire, 5);
        $this->assertSame(12, (int) $row->days);
        $this->assertSame(3, (int) $row->use_num, 'a grant is not a use');
        $this->assertSame((int) $ware->id, (int) $this->col($user, 'dress_2'));
        $this->assertNotNull($row->worn_at);
    }

    public function test_a_grant_that_opens_an_unopened_privilege_the_user_holds_switches_it_on(): void
    {
        $user = $this->user();
        $ware = $this->ware(13);
        $held = $this->pack($user, $ware, ['expire' => null, 'using' => 0, 'days' => 5]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'dash-dedicate', 0, ['expire' => time() + 7 * 86400, 'is_used' => 1, 'using' => 1]));

        $row = $this->row($held);
        $this->assertSame(1, (int) $row->is_used);
        $this->assertSame(1, (int) $row->using);
        $this->assertEqualsWithDelta(time() + 12 * 86400, (int) $row->expire, 5);
    }

    public function test_a_new_pack_the_grant_asks_to_open_is_worn_and_a_new_privilege_is_on_with_use_num_untouched(): void
    {
        $user = $this->user();
        $bubble = $this->ware(5);
        $priv = $this->ware(13);
        $attrs = ['expire' => time() + 7 * 86400, 'is_used' => 1, 'using' => 1];

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $bubble, 7, null, 'dash-dedicate', 0, $attrs));
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $priv, 7, null, 'dash-dedicate', 0, $attrs));

        $b = Pack::query()->where('user_id', $user->id)->where('target_id', $bubble->id)->firstOrFail();
        $p = Pack::query()->where('user_id', $user->id)->where('target_id', $priv->id)->firstOrFail();
        $this->assertSame(1, (int) $b->is_used);
        $this->assertSame(0, (int) $b->use_num, 'the column\'s default: a grant is not a use');
        $this->assertSame((int) $bubble->id, (int) $this->col($user, 'dress_2'));
        $this->assertSame(1, (int) $p->is_used);
        $this->assertSame(1, (int) $p->using);
        $this->assertEqualsWithDelta(time() + 7 * 86400, (int) $p->expire, 5);
    }

    public function test_a_grant_creates_the_pack_off_and_the_ratchet_accepts_that_only_because_of_it(): void
    {
        $src = (string) file_get_contents(base_path('Modules/Mall/Services/EloquentPackGrant.php'));
        $this->assertSame(1, substr_count($src, "unset(\$arr['is_used']);"));
        $this->assertLessThan(strpos($src, 'Pack::query()->create($arr)'), strpos($src, "unset(\$arr['is_used']);"), 'dropped BEFORE the create');
    }

    public function test_a_caller_asking_for_is_used_one_gets_nothing_written_when_the_wear_fails(): void
    {
        $user = $this->user();
        $bubble = $this->ware(5);

        // an end in the past: the pack is written, the wear refuses it (an ended pack holds nothing)
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $bubble, 7, null, 'dash-dedicate', 0, ['expire' => time() - 100, 'is_used' => 1, 'using' => 1]));

        $p = Pack::query()->where('user_id', $user->id)->where('target_id', $bubble->id)->firstOrFail();
        $this->assertSame(0, (int) $p->is_used, 'the caller\'s is_used is asked for, not written: only the wear writes it');
        $this->assertNull($this->col($user, 'dress_2'));
    }



    public function test_a_new_couple_card_is_running_when_granted(): void
    {
        $user = $this->user();
        $ware = $this->ware(100, ['num' => 6]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'dash-dedicate', 0));

        $p = Pack::query()->where('user_id', $user->id)->where('target_id', $ware->id)->firstOrFail();
        $this->assertSame(1, (int) $p->is_used);
        $this->assertSame(6, (int) $p->use_num);
    }

    public function test_a_grant_that_does_not_open_leaves_an_unopened_pack_unopened(): void
    {
        $user = $this->user();
        $ware = $this->ware(5);
        $held = $this->pack($user, $ware, ['expire' => null, 'using' => 0, 'days' => 5]);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 7, null, 'x', 0));

        $row = $this->row($held);
        $this->assertSame(0, (int) $row->is_used);
        $this->assertNull($row->expire);
        $this->assertNull($this->col($user, 'dress_2'));
    }

    // ───────────── DedicateAction / dead code / the guard ─────────────

    public function test_the_panels_old_dedicate_action_decides_its_start_in_the_wear_service(): void
    {
        $on = WearService::startingAttributes(10, true);
        $off = WearService::startingAttributes(10, false);

        $this->assertSame(1, $on['is_used']);
        $this->assertSame(0, $off['is_used']);
        $this->assertEqualsWithDelta(time() + 10 * 86400, $on['expire'], 5);
        $this->assertEqualsWithDelta(time() + 10 * 86400, $off['expire'], 5);


        $user = $this->user();
        $ware = $this->ware(5);
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($user, $ware, 10, null, 'dash-dedicate', 0, $on));
        $this->assertSame((int) $ware->id, (int) $this->col($user, 'dress_2'));
    }

}
