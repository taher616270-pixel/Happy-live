<?php

namespace Modules\Mall\Tests\Feature\Bag;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * POST send_pack checks the pack once, then reads it AGAIN under a row lock, with the same rule (Pack::scopeSendable), so a wear that
 * lands between the two cannot be sent away, and a second send cannot race it. Two tests hold the two halves: the pack put on after the first
 * check is refused and stays with its holder; and the second read is a `FOR UPDATE` on the packs.
 */
class SendPackRereadsUnderLockTest extends TestCase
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
        foreach (['a', 'b'] as $k) {
            $id = DB::table('users')->insertGetId(['name' => "SPL-$k", 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
            $this->$k = User::findOrFail($id);
        }
        Sanctum::actingAs($this->a);
    }

    private function pack(): int
    {
        $ware = DB::table('wares')->insertGetId(['name' => 'SPL-' . uniqid(), 'enable' => 1, 'level' => null, 'exp' => 0, 'type' => 4, 'get_type' => 4, 'price' => 10, 'expire' => 30, 'num' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('packs')->insertGetId(['user_id' => $this->a->id, 'type' => 4, 'target_id' => $ware, 'get_type' => 4, 'num' => 1, 'days' => 30, 'expire' => null, 'is_used' => 0, 'using' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_pack_put_on_after_the_first_check_is_refused_and_stays_with_its_holder(): void
    {
        $id = $this->pack();
        $done = false;
        DB::listen(function ($q) use ($id, &$done) {
            // the first plain read of the pack (the check before the lock): the holder wears it right after it, before the lock is taken
            if ($done || ! preg_match('/^select .* from `packs` where /i', $q->sql) || stripos($q->sql, 'for update') !== false) {
                return;
            }
            $done = true;
            DB::table('packs')->where('id', $id)->update(['is_used' => 1, 'using' => 1]);
        });

        $this->postJson('/api/send_pack', ['pack_id' => $id, 'to_user_id' => $this->b->id])->assertStatus(404);

        $this->assertTrue($done, 'the hook ran: the wear landed between the check and the lock');
        $row = DB::table('packs')->where('id', $id)->first();
        $this->assertSame((int) $this->a->id, (int) $row->user_id, 'the pack stayed with its holder');
        $this->assertSame(1, (int) $row->using);
        $this->assertSame(0, DB::table('packs')->where('user_id', $this->b->id)->count());
    }

    public function test_the_second_read_of_the_pack_takes_the_row_lock(): void
    {
        $id = $this->pack();
        $sql = [];
        DB::listen(function ($q) use (&$sql) {
            $sql[] = $q->sql;
        });

        $this->postJson('/api/send_pack', ['pack_id' => $id, 'to_user_id' => $this->b->id])->assertOk();

        $locked = array_values(array_filter($sql, fn ($s) => stripos($s, 'from `packs`') !== false && stripos($s, 'for update') !== false && stripos($s, '`is_used`') !== false));
        $this->assertNotEmpty($locked, 'the pack is read FOR UPDATE with the sendable rule before it moves');
        $this->assertSame((int) $this->b->id, (int) DB::table('packs')->where('id', $id)->value('user_id'));
    }
}
