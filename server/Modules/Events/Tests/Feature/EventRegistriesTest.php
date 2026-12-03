<?php

namespace Modules\Events\Tests\Feature;

use Modules\Events\Ports\EventRewardReports;
use Modules\Events\Ports\EventSpotlight;
use App\Models\Admin;
use Encore\Admin\Grid;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use Nwidart\Modules\Facades\Module;
use Modules\Events\Support\EventMedalSources;
use Modules\Events\Support\EventReportTabs;
use Modules\Events\Support\EventRewardKinds;
use Modules\Events\Support\EventSpotlightSources;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The events feature no longer names the classes of its add-ons (weekly star, event period, PK, charge tiers, charge king): each add-on
 * registers its report tab, its previous-winner card, its medal rows and its prize take-back from its own provider, and the feature asks
 * the registries. These tests pin what the feature promises about them:
 *
 *  - the add-ons that are installed answered, in the order the screens always had;
 *  - a kind nobody registered (its add-on is off) answers "nothing", never an error;
 *  - the report screen is driven by ?name=, which an attacker controls: only a registered tab name reaches a grid factory;
 *  - one key belongs to one owner.
 */
class EventRegistriesTest extends TestCase
{
    use DatabaseTransactions, ProvisionsAdminRbac;

    private function pkOn(): bool
    {
        return Module::isEnabled('EventPk');
    }

    private function skipWithoutPk(): void
    {
        if (! $this->pkOn()) {
            $this->markTestSkipped('The PK add-on (EventPk) is not installed: this test is about its tab and its prizes.');
        }
    }

    // ------------------------------------------------------------------ the tabs

    public function test_the_installed_add_ons_registered_their_tabs_in_the_order_the_screen_always_had(): void
    {
        $this->assertSame($this->pkOn() ? ['weekly_star', 'pk_event', 'charges_reports'] : ['weekly_star', 'charges_reports'], EventReportTabs::names());
        $this->assertSame('weekly_star', EventReportTabs::first(), 'the default tab is the first one registered');
        $this->assertSame('admin.weekly_star', EventReportTabs::all()['weekly_star']['label']);
        $this->assertSame('charges reports', EventReportTabs::all()['charges_reports']['label']);
    }

    public function test_a_tab_is_ordered_by_its_order_not_by_when_it_registered(): void
    {
        EventReportTabs::register('zz_first', 'x', -5, 'zz_owner', fn (string $p) => new Grid(new \stdClass()));
        try {
            $this->assertSame('zz_first', EventReportTabs::first());
            $this->assertSame('zz_first', EventReportTabs::names()[0]);
        } finally {
            EventReportTabs::forget('zz_first', 'zz_owner');
        }
        $this->assertSame('weekly_star', EventReportTabs::first());
    }

    public function test_one_tab_name_belongs_to_one_owner(): void
    {
        EventReportTabs::register('zz_tab', 'x', 99, 'owner_a', fn (string $p) => new Grid(new \stdClass()));
        try {
            EventReportTabs::register('zz_tab', 'x', 99, 'owner_a', fn (string $p) => new Grid(new \stdClass())); // the same owner again: quietly
            $this->expectException(LogicException::class);
            EventReportTabs::register('zz_tab', 'x', 99, 'owner_b', fn (string $p) => new Grid(new \stdClass()));
        } finally {
            EventReportTabs::forget('zz_tab', 'owner_a');
        }
    }

    public function test_a_tab_name_that_is_not_a_plain_key_is_refused_at_registration(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        EventReportTabs::register('Store()', 'x', 1, 'o', fn (string $p) => new Grid(new \stdClass()));
    }

    // ------------------------------------------------------------------ ?name= on the report screen

    private function signInAdmin(): void
    {
        Cache::put('host_agency', 1);
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-reg-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA REG', 'type' => 'employee',
            ...(Schema::hasColumn('admin_users', 'country_id') ? ['country_id' => 0] : []),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insertOrIgnore(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(Admin::find($id), 'admin');
    }

    /**
     * ?name= used to be checked against a hard-coded list; it is the registered tab names now. The inherited methods of the controller
     * (store() above all: EnforceResourcePermission binds the create- check to the ROUTE action, not to the method) must stay unreachable.
     */
    public function test_only_a_registered_tab_name_reaches_a_grid(): void
    {
        $this->signInAdmin();

        foreach (['store', 'grid', 'response', 'getMiddleware', 'WEEKLY_STAR', 'nope', '../x'] as $name) {
            $this->get('/admin/event-reports?name=' . rawurlencode($name))->assertNotFound();
        }
        $this->get('/admin/event-reports?name[]=weekly_star')->assertNotFound();

        $this->get('/admin/event-reports?name=weekly_star')->assertOk();
        $page = $this->get('/admin/event-reports')->assertOk()->assertSee('?name=charges_reports', false);
        $this->pkOn() ? $page->assertSee('?name=pk_event', false) : $page->assertDontSee('?name=pk_event', false);
    }

    public function test_a_tab_whose_add_on_is_off_is_not_listed_and_is_a_404(): void
    {
        $this->skipWithoutPk();
        $this->signInAdmin();
        $pk = EventReportTabs::all()['pk_event'];
        EventReportTabs::forget('pk_event', 'pk_event');
        try {
            $this->get('/admin/event-reports?name=pk_event')->assertNotFound();
            $this->get('/admin/event-reports')->assertOk()->assertDontSee('?name=pk_event', false)->assertSee('?name=weekly_star', false);
        } finally {
            EventReportTabs::register('pk_event', $pk['label'], $pk['order'], $pk['owner'], $pk['grid']);
        }
    }

    // ------------------------------------------------------------------ the previous winner card

    public function test_a_kind_nobody_registered_answers_the_empty_card(): void
    {
        $this->assertSame([null, null, '', ''], app(EventSpotlight::class)->previousWinnerCard('no_such_kind'));
        $this->assertSame([null, null, '', ''], EventSpotlightSources::answer('weekly_cp_not_installed'));
    }

    public function test_a_registered_kind_answers_through_the_port(): void
    {
        EventSpotlightSources::register('zz_kind', 'zz_owner', fn (): array => ['a.png', 'b.png', 'One', 'Two']);
        try {
            $this->assertSame(['a.png', 'b.png', 'One', 'Two'], app(EventSpotlight::class)->previousWinnerCard('zz_kind'));
            $this->expectException(LogicException::class);
            EventSpotlightSources::register('zz_kind', 'other_owner', fn (): array => [null, null, '', '']);
        } finally {
            EventSpotlightSources::forget('zz_kind', 'zz_owner');
        }
    }

    public function test_the_installed_add_ons_answer_their_own_kinds(): void
    {
        // the previous winner of an empty database is the empty card, but the kinds are registered: they ran their closure without an error
        foreach (['weekly_star', 'pk_event', 'charge_event'] as $kind) {
            $this->assertSame([null, null, '', ''], app(EventSpotlight::class)->previousWinnerCard($kind), $kind);
        }
    }

    // ------------------------------------------------------------------ the medal rows

    public function test_medal_sources_come_out_in_the_order_the_tab_always_had(): void
    {
        $calls = [];
        EventMedalSources::register('zz_early', 5, 'zz_owner', function (array $append) use (&$calls): array {
            $calls[] = 'early';

            return [['name' => 'early']];
        });
        EventMedalSources::register('zz_late', 500, 'zz_owner', function (array $append) use (&$calls): array {
            $calls[] = 'late';

            return [['name' => 'late']];
        });
        try {
            $rows = [];
            foreach (EventMedalSources::all() as $source) {
                $rows = array_merge($rows, $source([]));
            }
            $this->assertSame(['early', 'late'], array_values(array_filter(array_column($rows, 'name'), fn ($n) => in_array($n, ['early', 'late'], true))));
            $this->assertSame(['early', 'late'], $calls);
        } finally {
            EventMedalSources::forget('zz_early', 'zz_owner');
            EventMedalSources::forget('zz_late', 'zz_owner');
        }
    }

    // ------------------------------------------------------------------ the prizes

    public function test_taking_back_a_prize_of_a_kind_nobody_registered_says_not_found(): void
    {
        $service = app(EventRewardReports::class);

        $this->assertSame('events::dashboard.reward_winner_not_found', $service->reclaimOrReason('no_such_kind', 1));
        $this->assertFalse($service->reclaim('no_such_kind', 1));
        $this->assertSame(['items' => [], 'total' => 0], $service->list('no_such_kind', null, 10, 1));
    }

    public function test_the_pk_add_ons_prize_kinds_are_registered_and_a_missing_row_is_a_no_op(): void
    {
        $this->skipWithoutPk();
        $this->assertNotNull(EventRewardKinds::reclaim('pk'), 'the PK add-on registered its take-back');
        $this->assertNotNull(EventRewardKinds::list('pk_event'), 'and its prize list');
        $this->assertNull(EventRewardKinds::reclaim('weekly'), 'the weekly prizes are the events feature\'s own table: no registration');

        // a row that is not there (taken by a concurrent submit): a no-op, not a failure
        $this->assertNull(app(EventRewardReports::class)->reclaimOrReason('pk', (int) DB::table('reward_winner_pks')->max('id') + 1000));
        $this->assertSame(['items' => [], 'total' => 0], app(EventRewardReports::class)->list('pk_event', (int) DB::table('reward_winner_pks')->max('id') + 1000, 10, 1));
    }

    public function test_a_prize_kind_belongs_to_one_owner(): void
    {
        EventRewardKinds::registerList('zz_list', 'owner_a', fn (?int $id, int $perPage, int $page): array => ['items' => [], 'total' => 0]);
        try {
            $this->expectException(LogicException::class);
            EventRewardKinds::registerList('zz_list', 'owner_b', fn (?int $id, int $perPage, int $page): array => ['items' => [], 'total' => 0]);
        } finally {
            EventRewardKinds::forget('owner_a');
        }
    }
}
