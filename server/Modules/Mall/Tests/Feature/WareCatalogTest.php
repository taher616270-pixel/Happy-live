<?php

namespace Modules\Mall\Tests\Feature;

use Modules\Mall\Contracts\WareCatalog;
use Modules\Mall\Support\NullPorts\NullWareCatalog;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** The catalogue port the store sells from: on sale = enabled and bought (4) or won (6); the Null offers nothing. */
class WareCatalogTest extends TestCase
{
    use DatabaseTransactions;

    private function ware(int $type, int $getType, int $enable = 1): int
    {
        return (int) DB::table('wares')->insertGetId([
            'name' => 'WC-W', 'enable' => $enable, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => $getType, 'price' => 1,
            'expire' => 7, 'num' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_on_sale_is_enabled_bought_or_won_and_of_the_asked_kind(): void
    {
        $bought = $this->ware(4, 4);
        $won = $this->ware(4, 6);
        $this->ware(4, 1);
        $this->ware(4, 4, 0);
        $this->ware(5, 4);

        $ids = app(WareCatalog::class)->onSale(4)->whereIn('id', [$bought, $won])->pluck('id')->sort()->values()->all();
        $this->assertSame([$bought, $won], $ids);
        $this->assertSame(0, app(WareCatalog::class)->onSale(4)->where('get_type', 1)->count(), 'a vip level item is not on sale');
        $this->assertSame(0, app(WareCatalog::class)->onSale(4)->where('enable', 0)->count());
    }

    public function test_for_sale_finds_one_product_only_when_it_is_on_sale(): void
    {
        $catalog = app(WareCatalog::class);
        $on = $this->ware(6, 4);
        $off = $this->ware(6, 4, 0);

        $this->assertSame($on, $catalog->forSale($on)?->id);
        $this->assertNull($catalog->forSale($off));
        $this->assertNull($catalog->forSale(999999999));
    }

    public function test_of_type_ignores_the_sale_conditions(): void
    {
        $off = $this->ware(12, 1, 0);

        $this->assertContains($off, app(WareCatalog::class)->ofType(12)->pluck('id')->all());
    }

    public function test_without_the_bag_nothing_is_on_sale(): void
    {
        $this->ware(4, 4);
        $null = new NullWareCatalog();

        $this->assertSame(0, $null->onSale(4)->count());
        $this->assertNull($null->forSale(1));
        $this->assertSame(0, $null->ofType(4)->count());
    }

    /** A server without the bag has no wares table: the Null catalogue answers every kind of read without sending one query. */
    public function test_the_null_catalogue_reads_without_touching_the_database(): void
    {
        $null = new NullWareCatalog();
        $sent = [];
        DB::listen(function ($q) use (&$sent) {
            $sent[] = $q->sql;
        });

        $list = $null->onSale(4)->where('price', '>', 0)->whereIn('get_type', [4, 6])->orderBy('id');
        $this->assertCount(0, $list->get());
        $this->assertNull($list->first());
        $this->assertFalse($list->exists());
        $this->assertSame(0, $list->count());
        $this->assertSame([], $list->pluck('id')->all());
        $this->assertSame(0, $list->paginate(10)->total());
        $this->assertNull($null->find(1));
        $this->assertSame(0, $null->total());

        $this->assertSame([], $sent, 'no query may be sent without the wares table');
    }

    public function test_the_catalogue_finds_one_product_and_counts_them_all(): void
    {
        $off = $this->ware(4, 1, 0);
        $catalog = app(WareCatalog::class);

        $this->assertSame($off, (int) $catalog->find($off)?->id, 'find does not care whether it is on sale');
        $this->assertNull($catalog->find(2147483000));
        $this->assertSame(DB::table('wares')->count(), $catalog->total());
    }
}
