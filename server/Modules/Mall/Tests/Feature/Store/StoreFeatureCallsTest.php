<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Facades\CustomNotification;
use App\Models\User;
use App\Services\MiscHelperService;
use App\Services\UserService;
use App\Support\FeatureCalls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Providers\MallServiceProvider;
use Tests\Feature\Regression\RegressionTestCase;

/** What the base asks of the store through FeatureCalls: the store answers when it is installed, the base keeps its designed default when it is not */
class StoreFeatureCallsTest extends RegressionTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CustomNotification::spy();
        FeatureCalls::flush();
        MallServiceProvider::registerFeatureCalls();
        \Modules\Mall\Providers\MallServiceProvider::registerBagFeatureCalls();
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    private function ware(int $type, array $x = []): int
    {
        return (int) DB::table('wares')->insertGetId($x + [
            'name' => 'QA-W6-STORE', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 100,
            'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pack(int $userId, int $wareId, int $type, array $x = []): int
    {
        return (int) DB::table('packs')->insertGetId($x + [
            'user_id' => $userId, 'type' => $type, 'get_type' => 4, 'target_id' => $wareId, 'num' => 1, 'days' => 7, 'expire' => null,
            'is_used' => 0, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function send(User $from, User $to, int $packId)
    {
        return app(\Modules\Mall\Services\PackSender::class)->send($from, Request::create('/api/send_pack', 'POST', ['pack_id' => $packId, 'to_user_id' => $to->id]));
    }

    public function test_the_store_registers_its_two_base_calls_under_its_own_name(): void
    {
        $this->assertSame('mall', \App\Support\UserPayload::registered()['membership_ware'] ?? null);
        $this->assertNotSame('mall', \App\Support\UserPayload::registered()['public_id_reserved'] ?? null, 'the special id number is answered by the special id add-on, not by the store');
    }

    public function test_the_vip_ware_is_the_one_of_that_level_and_type_that_is_given_by_the_level(): void
    {
        $given = $this->ware(5, ['level' => 3, 'get_type' => 1]);
        $this->ware(5, ['level' => 3, 'get_type' => 4]);
        $this->ware(5, ['level' => 4, 'get_type' => 1]);

        $this->assertSame($given, (int) \App\Support\UserPayload::value(null, 'membership_ware', 3, null, ['type' => 5])->id);
        $this->assertNull(\App\Support\UserPayload::value(null, 'membership_ware', 3, null, ['type' => 6]));

        Cache::forget('w6-store-vip-ware');
        $this->assertSame($given, (int) \App\Support\UserPayload::value(null, 'membership_ware', 3, null, ['type' => 5])->id);
        Cache::forget('w6-store-vip-ware');
    }

    public function test_an_ordinary_pack_changes_hands_and_keeps_its_sender(): void
    {
        $from = $this->makeUser();
        $to = $this->makeUser();
        $ware = $this->ware(4);
        $packId = $this->pack($from->id, $ware, 4);

        $this->assertSame(200, $this->send($from, $to, $packId)->getStatusCode());

        $row = DB::table('packs')->where('id', $packId)->first();
        $this->assertSame($to->id, (int) $row->user_id);
        $this->assertSame($from->id, (int) $row->sender_id);
        $this->assertSame('send-ware', $row->receive_type);
    }

    public function test_a_used_pack_and_a_stranger_stay_where_they_are(): void
    {
        $from = $this->makeUser();
        $to = $this->makeUser();
        $special = $this->pack($from->id, $this->ware(25, ['value' => '2555555']), 25, ['is_used' => 1]);
        $used = $this->pack($from->id, $this->ware(4), 4, ['is_used' => 1]);

        $this->assertSame(404, $this->send($from, $to, $special)->getStatusCode());
        $this->assertSame(404, $this->send($from, $to, $used)->getStatusCode());
        $this->assertSame(404, $this->send($to, $from, $special)->getStatusCode(), 'a pack that is not yours is not found');
        $this->assertSame([$from->id], DB::table('packs')->whereIn('id', [$special, $used])->pluck('user_id')->map(fn ($i) => (int) $i)->unique()->all());
    }

    public function test_without_the_store_the_base_gets_its_designed_defaults_and_no_pack_moves(): void
    {
        FeatureCalls::flush();
        \App\Support\UserPayload::flush();
        $from = $this->makeUser();
        $to = $this->makeUser();
        $this->ware(25, ['value' => '2987654']);
        $ware = $this->ware(5, ['level' => 3, 'get_type' => 1]);
        $packId = $this->pack($from->id, $this->ware(4), 4);

        $this->assertFalse(\App\Support\UserPayload::value(null, 'public_id_reserved', '2987654', false));
        $this->assertNull(\App\Support\UserPayload::value(null, 'membership_ware', 3, null, ['type' => 5]));
        $this->assertSame($from->id, (int) DB::table('packs')->where('id', $packId)->value('user_id'));
        $this->assertNotNull($ware);
    }
}
