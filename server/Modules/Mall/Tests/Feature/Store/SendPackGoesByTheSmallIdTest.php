<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 2026-11-05: a gift goes by the small id (users.id), which never changes and never repeats. The number shown on a name
 * (uid, a worn special id) is only for finding and picking a person; after the pick, every execution goes by users.id.
 */
class SendPackGoesByTheSmallIdTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    /** the payload parts as the boot left them: the test gives the public number its part and takes it back */
    private array $payloadParts = [];

    protected function tearDown(): void
    {
        (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->setValue(null, $this->payloadParts);
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // a store alone shows the id as the number, where the look and the id cannot differ; the public number is a part an add-on gives
        $this->payloadParts = (new \ReflectionProperty(\App\Support\UserPayload::class, 'parts'))->getValue();
        \App\Support\UserPayload::register('uid', 'profile', fn ($userId) => (string) DB::table('users')->where('id', $userId)->value('uid'));
        $this->openTheWallet();
        Queue::fake();
        Http::fake();
        \App\Facades\CustomNotification::spy();
        \App\Facades\RedisService::swap(new class { public function __call($m, $a) { return null; } });
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    /** the sender holds an unopened pack; returns [sender, pack id] */
    private function senderWithAPack(array $senderAttrs = []): array
    {
        $a = $this->makeUser($senderAttrs);
        $wareId = (int) DB::table('wares')->insertGetId([
            'name' => 'SP-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => 100, 'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $pid = (int) DB::table('packs')->insertGetId([
            'user_id' => $a->id, 'type' => 4, 'target_id' => $wareId, 'get_type' => 4, 'num' => 1, 'days' => 7,
            'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$a, $pid];
    }

    public function test_the_number_5000_shown_on_a_name_does_not_steer_a_gift_to_the_user_whose_small_id_is_5000(): void
    {
        // C shows the number 5000 (his uid, as a worn special id would) and has the lower id; the small id 5000 is B's
        $c = $this->makeUser(['id' => 4000, 'uid' => '5000']);
        $b = $this->makeUser(['id' => 5000]);
        [$a, $pid] = $this->senderWithAPack();
        Sanctum::actingAs($a);

        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => 5000])->assertOk();

        $this->assertSame(5000, (int) DB::table('packs')->where('id', $pid)->value('user_id'), 'the gift reached the small id 5000');
        $this->assertSame($b->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'));
        $this->assertSame(0, DB::table('packs')->where('user_id', $c->id)->count(), 'the one who only SHOWS 5000 got nothing');
    }

    public function test_the_shown_number_of_the_receiver_is_not_a_way_to_reach_him(): void
    {
        $b = $this->makeUser(['uid' => '7777001']);
        [$a, $pid] = $this->senderWithAPack();
        Sanctum::actingAs($a);

        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => '7777001'])->assertStatus(404);
        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'touid' => '7777001'])->assertStatus(422);

        $this->assertSame($a->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'));
        $this->assertSame(0, DB::table('packs')->where('user_id', $b->id)->count());
    }

    public function test_a_value_that_is_not_a_whole_id_is_refused_with_422_and_moves_nothing(): void
    {
        [$a, $pid] = $this->senderWithAPack();
        $b = $this->makeUser();
        Sanctum::actingAs($a);

        foreach (['abc', '5abc', '', '0', '-1', '1.5', '5e0', [$b->id], true, null, '99999999999999999999'] as $bad) {
            $this->assertSame(422, $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => $bad])->getStatusCode(), 'to_user_id ' . json_encode($bad));
        }
        $this->postJson('/api/send_pack', ['pack_id' => $pid])->assertStatus(422);

        $this->assertSame($a->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'));
    }

    public function test_a_gift_to_a_real_small_id_still_arrives(): void
    {
        $b = $this->makeUser();
        [$a, $pid] = $this->senderWithAPack();
        Sanctum::actingAs($a);

        $this->postJson('/api/send_pack', ['pack_id' => $pid, 'to_user_id' => (string) $b->id])->assertOk();

        $this->assertSame($b->id, (int) DB::table('packs')->where('id', $pid)->value('user_id'));
    }
}
