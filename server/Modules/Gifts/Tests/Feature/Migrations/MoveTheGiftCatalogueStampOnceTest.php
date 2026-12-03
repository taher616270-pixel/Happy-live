<?php

namespace Modules\Gifts\Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A phone that holds a copy of the catalogue made before a price edit (EEE: 33 in the panel, 0 on the phone) drops it only when the stamp
 * `gifts_update_at` moves. The migration moves it once at the install, so the phones that missed the old edit read the catalogue again.
 */
class MoveTheGiftCatalogueStampOnceTest extends TestCase
{
    use DatabaseTransactions;

    private function migration(): object
    {
        return require base_path('Modules/Gifts/Database/Migrations/2026_11_15_100000_move_the_gift_catalogue_stamp_once.php');
    }

    public function test_the_stamp_the_phones_compare_moves_forward_on_the_upgrade(): void
    {
        settings()->set('gifts_update_at', 1000);

        $this->migration()->up();

        $this->assertGreaterThan(1000, (int) settings()->get('gifts_update_at'));
        $this->assertEqualsWithDelta(time(), (int) settings()->get('gifts_update_at'), 5);
    }

    public function test_the_send_path_copy_of_a_gift_is_dropped_and_no_gift_is_changed(): void
    {
        $id = DB::table('gifts')->insertGetId(['name' => 'EEE', 'price' => 33, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::put("gift_{$id}", (object) ['id' => $id, 'price' => 0], 3600);

        $this->migration()->up();

        $this->assertNull(Cache::get("gift_{$id}"));
        $this->assertSame(33, (int) DB::table('gifts')->where('id', $id)->value('price'));
    }

    public function test_a_second_run_only_moves_the_stamp_again(): void
    {
        $this->migration()->up();
        $this->migration()->up();

        $this->assertEqualsWithDelta(time(), (int) settings()->get('gifts_update_at'), 5);
    }
}
