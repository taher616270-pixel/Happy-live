<?php

namespace Modules\Mall\Tests\Feature\Wear;

use Modules\Mall\Services\MallService;
use App\Helpers\UserCommon;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * #696 (owner 10-07): the duration of a WORN item (frame, bubble, entrance, mic, wabble ...) starts at its FIRST WEAR, not at the
 * purchase / the grant. Every way of getting one writes `days` and leaves `expire` NULL (the unopened state; 0 means PERMANENT in this
 * code base, so it is never written for this); WearService::wear() (firstWearExpire) starts the clock then.
 */
class FirstWearStartsTheClockTest extends TestCase
{
    use \Modules\Mall\Tests\Support\FakesTheWallet;

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeWallet();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Queue::fake();
        Http::fake();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function user(int $coinBalance = 0): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'FWQA', 'uid' => random_int(10000000, 99999999), 'coin_balance' => $coinBalance, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(int $type, int $days = 30, int $num = 0): Ware
    {
        return Ware::query()->findOrFail(DB::table('wares')->insertGetId(['name' => 'FW-' . uniqid(), 'enable' => 1, 'level' => null, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 10, 'expire' => $days, 'num' => $num, 'created_at' => now(), 'updated_at' => now()]));
    }

    /** @return array<string, array{0:int}> */
    public static function wornTypes(): array
    {
        return ['frame 4' => [4], 'bubble 5' => [5], 'entrance 6' => [6], 'wabble 12' => [12]];
    }

    /** the pack sat in the bag for 10 days: then it is put on */
    private function wearAfterTenDays(User $u, Pack $pack): Pack
    {
        $old = now()->subDays(10);
        DB::table('packs')->where('id', $pack->id)->update(['created_at' => $old, 'updated_at' => $old]);

        return app(WearService::class)->wear($u, Pack::findOrFail($pack->id), WearSource::Bag);
    }

    private function assertClockStartedNow(Pack $worn, int $days): void
    {
        $this->assertEqualsWithDelta(time() + $days * 86400, (int) $worn->expire, 10, 'the end is NOW + days, not the purchase + days');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wornTypes')]
    public function test_a_purchase_leaves_the_clock_unstarted_until_the_first_wear(int $type): void
    {
        $u = $this->user(1000);
        $ware = $this->ware($type, 30);

        $this->assertSame(200, app(MallService::class)->buyWares($u, $ware->id, 1)->getStatusCode());
        $pack = Pack::query()->where('user_id', $u->id)->firstOrFail();

        $this->assertNull($pack->expire, 'bought: no end yet');
        $this->assertSame(30, (int) $pack->days);
        $this->assertSame(0, (int) $pack->is_used);

        $this->assertClockStartedNow($this->wearAfterTenDays($u, $pack), 30);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wornTypes')]
    public function test_a_gift_sent_from_the_store_is_unstarted_for_the_receiver(int $type): void
    {
        $from = $this->user(1000);
        $to = $this->user();
        $ware = $this->ware($type, 30);

        $this->assertSame(200, app(MallService::class)->sendWare($from, $ware->id, $to->id, 1)->getStatusCode());
        $pack = Pack::query()->where('user_id', $to->id)->firstOrFail();

        $this->assertNull($pack->expire);
        $this->assertSame(30, (int) $pack->days);
        $this->assertClockStartedNow($this->wearAfterTenDays($to, $pack), 30);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wornTypes')]
    public function test_a_panel_grant_of_a_worn_item_is_unstarted_and_off(int $type): void
    {
        $u = $this->user();
        $ware = $this->ware($type, 30);

        // exactly what WareDedicateAction does
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($u, $ware, 7, null, 'wares-dash-dedicate', 0, ['dash_user_id' => 1] + WearService::grantAttributes($type, 7)));
        $pack = Pack::query()->where('user_id', $u->id)->firstOrFail();

        $this->assertNull($pack->expire);
        $this->assertSame(7, (int) $pack->days);
        $this->assertSame(0, (int) $pack->is_used);
        $this->assertClockStartedNow($this->wearAfterTenDays($u, $pack), 7);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wornTypes')]
    public function test_the_old_dedicate_action_off_writes_no_clock_and_on_starts_it_at_the_grant_wear(int $type): void
    {
        $off = $this->user();
        $on = $this->user();
        $ware = $this->ware($type, 30);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($off, $ware, 7, null, 'dash-dedicate', 0, WearService::startingAttributes(7, false, $type)));
        $p = Pack::query()->where('user_id', $off->id)->firstOrFail();
        $this->assertNull($p->expire, 'not put on: no clock');
        $this->assertSame(0, (int) $p->is_used);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($on, $ware, 7, null, 'dash-dedicate', 0, WearService::startingAttributes(7, true, $type)));
        $q = Pack::query()->where('user_id', $on->id)->firstOrFail();
        $this->assertSame(1, (int) $q->is_used);
        $this->assertClockStartedNow($q, 7);   // put on at the grant: that IS its first wear
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wornTypes')]
    public function test_a_reward_or_a_plain_grant_is_unstarted(int $type): void
    {
        $a = $this->user();
        $b = $this->user();
        $ware = $this->ware($type, 30);

        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addWareToUser($a, $ware, 5, null, 'reward', 0));
        $this->assertTrue(app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($b, $ware, 5, null, 'reward'));

        foreach ([$a, $b] as $u) {
            $pack = Pack::query()->where('user_id', $u->id)->firstOrFail();
            $this->assertNull($pack->expire);
            $this->assertSame(5, (int) $pack->days);
            $this->assertClockStartedNow($this->wearAfterTenDays($u, $pack), 5);
        }
    }

    public function test_the_wabble_is_not_a_switched_on_privilege_any_more(): void
    {
        $this->assertNotContains(12, WearService::SWITCHED_ON_AT_GRANT);
        $this->assertSame(['is_used' => 0, 'using' => 0], WearService::grantAttributes(12, 10));
    }

    public function test_a_privilege_with_no_slot_still_runs_from_its_grant(): void
    {
        $a = WearService::startingAttributes(10, true, 8);
        $this->assertEqualsWithDelta(time() + 10 * 86400, $a['expire'], 5, 'a privilege is not worn: its clock is the grant');
    }

    // ───────────── what the bag is sent ─────────────

    public function test_the_bag_sends_days_always_and_the_end_only_once_worn(): void
    {
        $u = $this->user(1000);
        $ware = $this->ware(12, 30);
        $this->assertSame(200, app(MallService::class)->buyWares($u, $ware->id, 1)->getStatusCode());
        $pack = Pack::query()->where('user_id', $u->id)->firstOrFail();
        Sanctum::actingAs($u);

        $row = collect($this->getJson('/api/user_info/my_pack?type=12')->assertStatus(200)->json('data'))->firstWhere('id', $pack->id);
        $this->assertSame(30, $row['days']);
        $this->assertSame('30', (string) $row['expire'], 'unstarted: the days, as the app always read it');
        $this->assertFalse($row['is_used']);

        app(WearService::class)->wear($u, $pack, WearSource::Bag);
        $row = collect($this->getJson('/api/user_info/my_pack?type=12')->assertStatus(200)->json('data'))->firstWhere('id', $pack->id);
        $this->assertSame(30, $row['days'], 'the whole duration stays');
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} /', (string) $row['expire'], 'worn: the end, as a date');
        $this->assertTrue($row['is_used']);
    }
}
