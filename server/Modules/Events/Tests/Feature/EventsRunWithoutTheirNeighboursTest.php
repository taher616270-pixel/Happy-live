<?php

namespace Modules\Events\Tests\Feature;


use Modules\CP\Ports\CoupleGiftTotals;
use Modules\Events\Ports\GiftCatalogue;
use Modules\AgencyApp\Support\AgencyDirectories;
use App\Support\FeatureCalls;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use Modules\Events\Ports\NullGiftCatalogue;
use Carbon\Carbon;
use Encore\Admin\Form;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\EventWeeklyCp\Repositories\WeeklyCpRepository;
use Modules\Events\Entities\WeeklyStar;
use Modules\Events\Providers\EventsServiceProvider;
use Modules\Events\Support\GiftBoards;
use Modules\Events\Support\GiftFields;
use Illuminate\Support\Facades\Cache;

/**
 * The events and their add-ons run with the features they only look at switched off (owner, 2026-10-21: no feature or add-on may reach into
 * another's code; what it needs from the neighbour comes through a port, and with no neighbour the port answers "nothing"): no gifts, no VIP,
 * no couples, no agencies, no banners. Each test puts the Null of the neighbour's port in place and proves the event neither throws nor leaves
 * a trace (an empty board, a prize with no tier, no gift picker, no extra row).
 */
class EventsRunWithoutTheirNeighboursTest extends EventsQaTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function withoutGifts(): void
    {
        FeatureCalls::flush();   // the gifts feature answers the ledger calls; without it the board is empty and every total zero
        $this->app->bind(GiftCatalogue::class, NullGiftCatalogue::class);
    }

    private function weeklyEvent(string $type, array $giftIds = []): WeeklyStar
    {
        $event = WeeklyStar::create(['type' => $type, 'start_date' => Carbon::now()->subDays(3)->toDateString(), 'end_date' => Carbon::now()->addDays(4)->toDateString()]);
        foreach ($giftIds as $giftId) {
            DB::table('weekly_star_gifts')->insert(['weekly_star_id' => $event->id, 'gift_id' => $giftId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $event;
    }

    // ---------------------------------------------------------------- no gifts feature

    public function test_without_gifts_an_event_counts_no_gift_and_the_relation_is_safe_to_ask(): void
    {
        $this->withoutGifts();
        $gift = $this->insertGift(10);   // a gift row exists in the table, the feature is just not there to answer
        $event = $this->weeklyEvent('weekly_star', [$gift]);

        $this->assertSame([], $event->gifts->pluck('id')->all(), 'with no gifts feature the event has no gift');
        $this->assertSame([], WeeklyStar::with('gifts')->find($event->id)->gifts->all());
        $this->assertFalse(app(GiftCatalogue::class)->installed());
        $this->assertNull(app(GiftCatalogue::class)->picker());
    }

    public function test_without_gifts_the_event_form_offers_no_gift_picker(): void
    {
        $this->withoutGifts();
        $form = new Form(new WeeklyStar());
        $before = $form->builder()->fields()->count();

        GiftFields::addPicker($form);

        $this->assertSame($before, $form->builder()->fields()->count(), 'no gifts feature: no field to choose gifts from');
    }

    public function test_with_gifts_the_event_form_offers_the_picker(): void
    {
        $form = new Form(new WeeklyStar());
        $before = $form->builder()->fields()->count();
        GiftFields::addPicker($form);
        $this->assertSame($before + 1, $form->builder()->fields()->count());
        $this->assertSame('gifts', $form->builder()->fields()->last()->column());
    }

    public function test_without_gifts_every_board_is_empty_and_every_total_zero(): void
    {
        $this->withoutGifts();
        $user = $this->makeUser();
        $from = Carbon::now()->subDay();
        $to = Carbon::now()->addDay();
        $this->insertGiftLog(['giftId' => 1, 'sender_id' => $user->id, 'receiver_id' => $user->id, 'roomowner_id' => $user->id, 'giftPrice' => 500, 'pk' => 1]);

        foreach (['sender', 'receiver', 'place_owner'] as $side) {
            $this->assertCount(0, GiftBoards::top($side, $from, $to, null, true, 10));
            $this->assertSame(0, GiftBoards::totalOf($side, $user->id, $from, $to, null, true));
            $this->assertSame(['total' => 0, 'rank' => null, 'gap' => null], GiftBoards::standing($side, $user->id, $from, $to, null, true));
        }
    }

    public function test_without_gifts_the_pk_api_answers_with_an_empty_top(): void
    {
        if (! \Nwidart\Modules\Facades\Module::isEnabled('EventPk')) {
            $this->markTestSkipped('The PK add-on (EventPk) is not installed: this test is about its API.');
        }
        $this->withoutGifts();
        $viewer = $this->makeUser();
        DB::table('pk_events')->insert(['start_date' => Carbon::now()->subDay()->toDateString(), 'end_date' => Carbon::now()->addDays(6)->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
        $this->insertGiftLog(['giftId' => 1, 'sender_id' => $viewer->id, 'receiver_id' => $viewer->id, 'roomowner_id' => $viewer->id, 'giftPrice' => 900, 'pk' => 1]);
        Cache::flush();

        Sanctum::actingAs($viewer);
        foreach ([1, 2, 3] as $type) {
            Cache::flush();
            $pk = $this->postJson('api/pk-events/top-pk-events', ['type' => $type]);
            $pk->assertStatus(200);
            $this->assertSame([], $pk->json('data.top'), "PK type {$type}");
        }
    }

    // ---------------------------------------------------------------- no couples feature

    public function test_without_couples_the_weekly_cp_ranks_nobody(): void
    {
        $this->app->bind(CoupleGiftTotals::class, fn () => new class extends \Modules\Events\Tests\Support\FakeCoupleGiftTotals {});
        $viewer = $this->makeUser();
        $event = $this->weeklyEvent('weekly_cp', [$this->insertGift(10)]);
        DB::table('general_roles')->insert(['type' => 'weekly_cp', 'desc_en' => 'x', 'desc_ar' => 'x', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNull(app(WeeklyCpRepository::class)->userCP($viewer->id), 'no couples feature: the viewer is in no couple');
    }

    public function test_without_couples_the_weekly_cp_command_pays_nobody_and_rolls_the_week(): void
    {
        $this->app->bind(CoupleGiftTotals::class, fn () => new class extends \Modules\Events\Tests\Support\FakeCoupleGiftTotals {});
        $event = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->subDays(7)->toDateString(), 'end_date' => now()->toDateString()]);
        DB::table('weekly_star_gifts')->insert(['weekly_star_id' => $event->id, 'gift_id' => $this->insertGift(10), 'created_at' => now(), 'updated_at' => now()]);
        $before = DB::table('weekly_stars')->where('type', 'weekly_cp')->count();

        Artisan::call('weekly-cp-winner');

        $this->assertSame(0, DB::table('weekly_cp_winners')->count());
        $this->assertSame($before + 1, DB::table('weekly_stars')->where('type', 'weekly_cp')->count(), 'the next week is opened');
    }

    // ---------------------------------------------------------------- no banners feature

    public function test_the_banner_relation_is_registered_for_whatever_model_the_banners_feature_applies_it_to(): void
    {
        $banner = new class extends Model {
        };

        (new EventsServiceProvider($this->app))->boot();
        \App\Support\ModelExtensions::apply('banner', $banner::class);

        try {
            $this->assertTrue($banner->isRelation('generalRole'), 'the events add their relation to the banner model the banners feature extends');
        } finally {
            $this->forgetRelationsOf($banner::class);
        }
    }

    /** the relation resolvers are static: an anonymous test model must not stay in them for the tests that scan every registered relation */
    private function forgetRelationsOf(string $class): void
    {
        $property = new \ReflectionProperty(Model::class, 'relationResolvers');
        $property->setAccessible(true);
        $resolvers = $property->getValue();
        unset($resolvers[$class]);
        $property->setValue(null, $resolvers);
    }

    public function test_without_banners_nobody_applies_the_relation_so_no_model_gets_it(): void
    {
        $banner = new class extends Model {
        };

        (new EventsServiceProvider($this->app))->boot();

        $this->assertFalse($banner->isRelation('generalRole'));
    }
}
