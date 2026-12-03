<?php

namespace Modules\Mall\Tests\Feature\Bag;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Models\Pack;
use Tests\TestCase;

/**
 * The bag's `sendable` is the answer POST send_pack gives, from the one rule (Pack::scopeSendable / isSendable): an app that shows a Send
 * button on a pack the server refuses was the bug (owner prize packs, 2026-11-24).
 */
class BagSendableMatchesSendPackTest extends TestCase
{
    use DatabaseTransactions;

    private User $a;
    private User $b;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        foreach (['a'] as $k) {
            $id = DB::table('users')->insertGetId(['name' => "BSM-$k", 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->$k = User::findOrFail($id);
        }
        Sanctum::actingAs($this->a);
    }

    private function pack(array $over): int
    {
        $ware = DB::table('wares')->insertGetId(['name' => 'BSM-' . uniqid(), 'enable' => 1, 'level' => null, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 10, 'expire' => 30, 'num' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('packs')->insertGetId($over + ['user_id' => $this->a->id, 'type' => 4, 'target_id' => $ware, 'get_type' => 4, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_sendable_in_my_pack_is_what_send_pack_accepts(): void
    {
        $rows = [
            'unopened'       => $this->pack([]),
            'worn'           => $this->pack(['is_used' => 1, 'using' => 1, 'expire' => time() + 86400]),
            'taken off'      => $this->pack(['expire' => time() + 86400]),   // worn once, then taken off: the clock has started
            'permanent'      => $this->pack(['expire' => 0]),
            'is_used only'   => $this->pack(['is_used' => 1]),
            'using only'     => $this->pack(['using' => 1]),
            'vip item' => $this->pack(['vip_user_id' => 999999]),   // unused and unstarted, but it belongs to a subscription: send_pack refuses it
        ];

        $id = DB::table('users')->insertGetId(['name' => 'BSM-b', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $this->b = User::findOrFail($id);
        $r = $this->getJson('/api/user_info/my_pack?type=4');
        $data = collect($r->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(count($rows), $data->count(), 'every seeded pack is listed');

        foreach ($rows as $name => $id) {
            $this->assertIsBool($data[$id]['sendable'], $name);
            $this->assertSame(Pack::query()->whereKey($id)->sendable()->exists(), $data[$id]['sendable'], "$name: field and scope agree");
        }
        $this->assertTrue($data[$rows['unopened']]['sendable']);
        $this->assertSame(1, $data->where('sendable', true)->count(), 'only the unopened pack');

        foreach ($rows as $name => $id) {
            $answer = $this->postJson('/api/send_pack', ['pack_id' => $id, 'to_user_id' => $this->b->id])->status();
            $this->assertSame($data[$id]['sendable'], $answer === 200, "$name: send_pack answered $answer");
        }
    }
}
