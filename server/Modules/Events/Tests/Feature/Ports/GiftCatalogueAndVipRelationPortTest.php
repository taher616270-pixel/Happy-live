<?php

namespace Modules\Events\Tests\Feature\Ports;

use Modules\Events\Ports\GiftCatalogue;
use Modules\Events\Ports\NullGiftCatalogue;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Events\Entities\WeeklyStar;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Selectables\Gifts;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The port the events read the gifts through: GiftCatalogue (the gifts an event row picked and the admin picker). The real one answers from the gifts feature's tables; the Null one answers "nothing" on tables every server has, and never
 * throws. (The VIP tier a prize points at is no longer a relation of the prize row: the prize kinds name it through Rewards, which
 * EventPrizeListsRenderTest renders.)
 */
final class GiftCatalogueAndVipRelationPortTest extends TestCase
{
    use DatabaseTransactions, FillsRows;

    private function event(): WeeklyStar
    {
        return WeeklyStar::create(['type' => 'weekly_star', 'start_date' => now()->toDateString()]);
    }

    public function test_the_real_catalogue_relates_the_gifts_an_event_picked_through_its_own_pivot(): void
    {
        if (! \App\Support\FeatureSwitch::isOn('gifts')) {
            $this->markTestSkipped('The gifts feature is switched off on this server (app_features.gifts = 0): the events pick their gifts through it.');
        }
        $catalogue = app(GiftCatalogue::class);
        $mine = $this->fillRow('gifts', ['name' => 'GCP-mine']);
        $other = $this->fillRow('gifts', ['name' => 'GCP-other']);
        $event = $this->event();

        $this->assertTrue($catalogue->installed());
        $this->assertSame(Gifts::class, $catalogue->picker());

        $relation = $catalogue->pivot($event, 'weekly_star_gifts', 'weekly_star_id', 'gift_id');
        $relation->sync([$mine]);

        $this->assertInstanceOf(Gift::class, $relation->getRelated());
        $this->assertSame([$mine], $event->fresh()->gifts->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([$mine], DB::table('weekly_star_gifts')->where('weekly_star_id', $event->id)->pluck('gift_id')->map(fn ($id) => (int) $id)->all());
        $this->assertNotContains($other, $event->gifts->pluck('id')->all());
    }

    public function test_the_null_catalogue_relates_nothing_even_where_the_pivot_has_rows(): void
    {
        $null = new NullGiftCatalogue();
        $gift = $this->fillRow('gifts');
        $event = $this->event();
        DB::table('weekly_star_gifts')->insert(['weekly_star_id' => $event->id, 'gift_id' => $gift, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertFalse($null->installed());
        $this->assertNull($null->picker());
        $this->assertCount(0, $null->pivot($event, 'weekly_star_gifts', 'weekly_star_id', 'gift_id')->get());
        $this->assertSame(0, $null->pivot($event, 'weekly_star_gifts', 'weekly_star_id', 'gift_id')->count());
    }
}
