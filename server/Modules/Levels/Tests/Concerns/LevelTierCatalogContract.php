<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Concerns;

use Modules\Levels\Contracts\LevelTierCatalog;
use Modules\Levels\Contracts\LevelTierData;

/**
 * What every LevelTierCatalog must answer, whoever keeps the ladders. `use` it in the test of the real catalogue
 * (the levels/VIP feature) and implement catalogueWith(): a catalogue holding exactly these rows.
 *
 *   type 1: levels 1 (exp 0), 2 (exp 100), 3 (exp 500)      type 2: level 1 (exp 0)
 *   type 3: levels 1 (exp 50) and 2 (exp 50): a tie on exp
 */
trait LevelTierCatalogContract
{
    /** @param list<LevelTierData> $rows */
    abstract protected function catalogueWith(array $rows): LevelTierCatalog;

    /** @return list<LevelTierData> */
    private function ladder(): array
    {
        return [
            new LevelTierData(3, 1, 3, 500, 'l3.png'),
            new LevelTierData(1, 1, 1, 0, 'l1.png'),
            new LevelTierData(2, 1, 2, 100, 'l2.png'),
            new LevelTierData(4, 2, 1, 0, 'g1.png'),
            new LevelTierData(6, 3, 2, 50, 't2.png'),
            new LevelTierData(5, 3, 1, 50, 't1.png'),
        ];
    }

    public function test_by_type_is_one_ladder_lowest_level_first(): void
    {
        $c = $this->catalogueWith($this->ladder());

        $this->assertSame([1, 2, 3], array_map(fn (LevelTierData $t) => $t->level, $c->byType(1)));
        $this->assertSame([1], array_map(fn (LevelTierData $t) => $t->level, $c->byType(2)));
        $this->assertSame([], $c->byType(9));
    }

    public function test_find(): void
    {
        $c = $this->catalogueWith($this->ladder());

        $this->assertSame('l2.png', $c->find(1, 2)?->img);
        $this->assertEquals(100, $c->find(1, 2)?->exp);
        $this->assertNull($c->find(1, 9), 'no such level: null, not an error');
        $this->assertNull($c->find(9, 1));
    }

    public function test_next_after_and_level_for_exp(): void
    {
        $c = $this->catalogueWith($this->ladder());

        $this->assertSame(2, $c->nextAfter(1, 1)?->level);
        $this->assertNull($c->nextAfter(1, 3), 'the top has nothing above');
        $this->assertNull($c->nextAfter(9, 1));
        $this->assertSame(1, $c->levelForExp(1, 99)?->level);
        $this->assertSame(2, $c->levelForExp(1, 100)?->level, 'exp equal to the start counts (exp <= x)');
        $this->assertSame(3, $c->levelForExp(1, 10_000)?->level);
        $this->assertNull($c->levelForExp(9, 10));
    }

    public function test_two_levels_starting_at_the_same_exp_answer_with_the_higher(): void
    {
        $c = $this->catalogueWith($this->ladder());

        $this->assertSame(2, $c->levelForExp(3, 50)?->level);
        $this->assertSame(2, $c->levelForExp(3, 9_999)?->level);
        $this->assertNull($c->levelForExp(3, 49));
    }

    public function test_a_level_carries_its_names_by_locale(): void
    {
        $t = new LevelTierData(1, 1, 1, 0, null, ['en' => 'Bronze', 'ar' => 'ar-name', 'fr' => ' ']);

        $this->assertSame('ar-name', $t->name('ar'));
        $this->assertSame('Bronze', $t->name('fr'), 'a blank or missing locale: English');
        $this->assertSame('Bronze', $t->name('en'));
        $this->assertNull((new LevelTierData(1, 1, 1, 0))->name('en'));
        $this->assertSame('x', (new LevelTierData(1, 1, 1, 0, null, ['de' => 'x']))->name('ar'), 'no English: any name there is');
    }
}
