<?php

namespace Modules\Mall\Tests\Feature\Store;

use App\Support\UserPayload;
use Illuminate\Support\Facades\DB;
use Modules\Mall\Services\EloquentWornItems;
use Tests\Feature\Regression\RegressionTestCase;

/** The store answers what a user wears through the WornItems port; without the store nobody wears anything */
class StoreWornItemsTest extends RegressionTestCase
{
    private const TYPE = 4;

    private function pack(int $userId, array $x = []): void
    {
        DB::table('packs')->insert($x + [
            'user_id' => $userId, 'type' => self::TYPE, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'days' => 7,
            'expire' => 0, 'is_used' => 1, 'using' => 0, 'use_num' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_the_store_registers_the_worn_item_flags_part(): void
    {
        $this->assertTrue(UserPayload::has('worn_item_flags'));
        $this->assertSame([5 => false], UserPayload::value(null, 'worn_item_flags', [5], [], ['type' => 4, 'only_used' => true]));
    }

    public function test_has_many_answers_every_asked_id_with_the_same_predicates_as_has(): void
    {
        $worn = $this->makeUser();
        $future = $this->makeUser();
        $expired = $this->makeUser();
        $off = $this->makeUser();
        $stranger = $this->makeUser();
        $this->pack($worn->id);
        $this->pack($future->id, ['expire' => now()->addDay()->timestamp]);
        $this->pack($expired->id, ['expire' => now()->subDay()->timestamp]);
        $this->pack($off->id, ['is_used' => 0]);
        $this->pack($stranger->id, ['type' => 5]);

        $ids = [$worn->id, $future->id, $expired->id, $off->id, $stranger->id];
        $port = new EloquentWornItems();

        $used = $port->hasMany($ids, self::TYPE, true);
        $this->assertSame([$worn->id => true, $future->id => true, $expired->id => false, $off->id => false, $stranger->id => false], $used);
        $this->assertTrue($port->hasMany($ids, self::TYPE)[$off->id], 'owned but switched off counts when only-used is not asked');
        foreach ($ids as $id) {
            $this->assertSame($used[$id], $port->flags([$id], self::TYPE, true, true)[$id], "one asked on its own agrees with hasMany() for $id");
        }
        $this->assertSame([], $port->hasMany([], self::TYPE));
    }

    public function test_without_the_store_the_part_is_not_there(): void
    {
        UserPayload::flush();

        $this->assertFalse(UserPayload::has('worn_item_flags'));
    }
}
