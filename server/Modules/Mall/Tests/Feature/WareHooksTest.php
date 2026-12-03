<?php

namespace Modules\Mall\Tests\Feature;

use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The bag keeps the packs granted from a product in step with the product: retyped with it, removed with it. */
class WareHooksTest extends TestCase
{
    use DatabaseTransactions;

    private function ware(int $type): Ware
    {
        return Ware::create([
            'name' => 'WH-W', 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1,
            'expire' => 7, 'num' => 1,
        ]);
    }

    private function user(): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'WH1', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pack(int $user, int $type, int $target): int
    {
        return (int) DB::table('packs')->insertGetId(['user_id' => $user, 'type' => $type, 'target_id' => $target, 'is_used' => 0, 'using' => 0, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_a_product_retyped_takes_its_packs_with_it(): void
    {
        $ware = $this->ware(4);
        $user = $this->user();
        $mine = $this->pack($user, 4, $ware->id);
        $other = $this->pack($user, 6, $ware->id);

        $ware->update(['type' => 5]);

        $this->assertSame(5, (int) DB::table('packs')->where('id', $mine)->value('type'));
        $this->assertSame(6, (int) DB::table('packs')->where('id', $other)->value('type'), 'a pack of another kind with the same target id is not this product\'s');
    }

    public function test_a_deleted_product_removes_its_packs_and_only_them(): void
    {
        $ware = $this->ware(4);
        $user = $this->user();
        $mine = $this->pack($user, 4, $ware->id);
        $gift = $this->pack($user, 1, $ware->id);

        $ware->delete();

        $this->assertNotNull(DB::table('packs')->where('id', $mine)->value('deleted_at'));
        $this->assertNull(DB::table('packs')->where('id', $gift)->value('deleted_at'), 'a gift pack numbered like the ware survives');
    }
}
