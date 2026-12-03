<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use Tests\TestCase;

/**
 * Owner rule 2026-11-16 (big numbers): a coin value holds up to 9x10^15 (a client puts $1 = 50 million coins). `gifts.price` was an INT,
 * 2,147,483,647 at most. Real column, real rows, the real catalogue answer; the migration's refusal to cut a price on the way back.
 */
class GiftPriceIsABigIntegerTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = __DIR__ . '/../../Database/Migrations/2026_11_16_200000_widen_the_gift_price_to_a_big_integer.php';

    private const BIG = 100_000_000_000;

    public function test_the_price_column_is_a_big_integer(): void
    {
        $type = collect(Schema::getColumns('gifts'))->firstWhere('name', 'price');

        $this->assertSame('bigint', strtolower((string) $type['type_name']));
        $this->assertFalse($type['nullable']);
    }

    public function test_a_price_of_one_hundred_billion_is_saved_read_and_answered_by_the_catalogue(): void
    {
        $section = GiftCategory::create(['type' => 'normal', 'title' => ['en' => 'QA-BIG-' . uniqid()], 'sort' => 1]);
        $id = DB::table('gifts')->insertGetId([
            'name' => 'QA-BIG-' . uniqid(), 'price' => self::BIG, 'type' => 1, 'enable' => 1, 'vip_level' => 0,
            'gift_category_id' => $section->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->assertSame(self::BIG, (int) DB::table('gifts')->where('id', $id)->value('price'));
        $this->assertSame(self::BIG, (int) Gift::findOrFail($id)->price);

        Cache::flush();
        Sanctum::actingAs(User::factory()->create());
        $row = collect($this->getJson('api/gifts/v2?type=' . $section->id)->assertOk()->json('data'))->firstWhere('id', $id);

        $this->assertSame(self::BIG, $row['price']);
    }

    public function test_the_migration_run_again_keeps_every_price_and_the_copy_of_the_old_ones(): void
    {
        $id = DB::table('gifts')->insertGetId(['name' => 'QA-BIG-' . uniqid(), 'price' => self::BIG, 'type' => 1, 'enable' => 1, 'vip_level' => 0, 'created_at' => now(), 'updated_at' => now()]);

        (require self::MIGRATION)->up();

        $this->assertSame(self::BIG, (int) DB::table('gifts')->where('id', $id)->value('price'));
        $this->assertSame(self::BIG, (int) DB::table('f_gifts__price_backup_20261116')->where('gift_id', $id)->value('price'), 'the copy holds the gift (insert ignore: a gift already copied is not touched)');
    }

    public function test_the_way_back_refuses_to_cut_a_price_above_the_int_range(): void
    {
        DB::table('gifts')->insertGetId(['name' => 'QA-BIG-' . uniqid(), 'price' => self::BIG, 'type' => 1, 'enable' => 1, 'vip_level' => 0, 'created_at' => now(), 'updated_at' => now()]);

        try {
            (require self::MIGRATION)->down();
            $this->fail('a price above the INT range must stop the way back');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('cannot go back to INT', $e->getMessage());
        }

        $type = collect(Schema::getColumns('gifts'))->firstWhere('name', 'price');
        $this->assertSame('bigint', strtolower((string) $type['type_name']), 'the column was not touched');
    }
}
