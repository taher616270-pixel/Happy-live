<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * The couple-slots card is a product of the store (type 100, given by the couples tier: get_type 100, six slots, 30 days). A server with no such
 * product showed the CP profile nothing to buy. One is added when there is NO product of that shape (any enable, any price), and only then: a
 * product an owner already made, or stopped, is never touched or duplicated. Its price is 0 on purpose: the couples feature sells the card at
 * its own setting (SeatCards::sell passes the price in), so the product's price is only the fallback of a caller that passes none, and a card
 * at 0 is not sold. Safe to run any number of times. down() removes only the row this run added (it is the one product of that exact shape and name at price 0), and only while no pack holds it.
 */
return new class extends Migration
{
    private const NAME = 'Couple slots card';

    public function up(): void
    {
        if (! Schema::hasTable('wares')) {
            return;
        }

        $exists = DB::table('wares')->where('type', 100)->where('get_type', 100)->where('num', 6)->exists();
        if ($exists) {
            return;
        }

        DB::table('wares')->insert([
            'name' => self::NAME,
            'type' => 100,
            'get_type' => 100,
            'num' => 6,
            'expire' => 30,
            'enable' => 1,
            'level' => 0,
            'exp' => 0,
            'price' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('wares')) {
            return;
        }

        $mine = DB::table('wares')->where('type', 100)->where('get_type', 100)->where('num', 6)->where('price', 0)->where('name', self::NAME);
        if ($mine->count() !== 1) {
            return;
        }

        $id = (int) $mine->value('id');
        $held = Schema::hasTable('packs') && DB::table('packs')->where('target_id', $id)->exists();
        if (! $held) {
            DB::table('wares')->where('id', $id)->delete();
        }
    }
};
