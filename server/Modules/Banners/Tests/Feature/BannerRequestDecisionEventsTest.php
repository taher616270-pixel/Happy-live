<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Modules\Banners\Contracts\BannerMarketplace;
use Modules\Banners\Support\NullPorts\NullBannerMarketplace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Events\BannerRequestApproved;
use Modules\Banners\Events\BannerRequestRejected;
use Modules\Banners\Services\BannerMarketplaceService;
use Modules\Banners\Services\BannerRequestDecisions;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The banners feature decides a placement request; the country that filed and paid for it hears about it by an event and does its
 * own part (rings the bell). Banners moves no coin and imports nothing of the country; the country imports nothing of banners but the
 * port. A rejection gives no coin back, to anybody (owner 2026-11-12).
 *
 *  - the decision is taken once, only from pending, and the event is fired once, after the commit
 *  - a listener that throws never undoes the decision
 *  - a rejection, a replay of its event and a rejection after a failed placement all leave the country's coins and the ledger as they were
 *  - without the banners feature the country's banner screens answer 404 as if they did not exist
 *  - the two features do not name each other's classes
 */
final class BannerRequestDecisionEventsTest extends RegressionTestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();

        if (! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped('the paid banner requests of the country accounts need the country features (admin_positions)');
        }
    }

    /** @return array{request:int, country:int, manager:int, banner:int} */
    private function pendingRequest(int $coinsPaid = 500, int $countryCoins = 0, string $placement = 'display_qa_strip_b', int $hours = 2): array
    {
        $row = ['name' => 'BD-C-' . uniqid(), 'e_name' => 'BD-C', 'coins' => $countryCoins];
        foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'B-' . uniqid(), 'iso3' => 'B3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0'] as $col => $val) {
            if (Schema::hasColumn('countries', $col)) {
                $row[$col] = $val;
            }
        }
        $country = DB::table('countries')->insertGetId($row);

        $manager = DB::table('admin_users')->insertGetId([
            'email' => 'bd-cm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'BD-CM', 'type' => 'country',
            'country_id' => $country, 'di' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // the QA schema keeps an FK from the request's user_id to users.id; production stores the admin id there
        if (! DB::table('users')->where('id', $manager)->exists()) {
            DB::table('users')->insert([
                'id' => $manager, 'name' => 'BD-FK', 'email' => 'bd-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
                'uid' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $banner = DB::table('home_carousels')->insertGetId(array_merge(
            ['created_at' => now(), 'updated_at' => now(), 'type' => 'normal', 'input' => 0],
            Schema::hasColumn('home_carousels', 'enable') ? ['enable' => 0] : [],
            Schema::hasColumn('home_carousels', 'img') ? ['img' => ''] : []
        ));

        $request = DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $manager, 'home_carousel_id' => $banner, 'coins_deducted' => $coinsPaid, 'status' => 'pending',
            'notes' => $placement, 'hours' => $hours, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['request' => $request, 'country' => $country, 'manager' => $manager, 'banner' => $banner];
    }

    private function adminId(): int
    {
        return DB::table('admin_users')->insertGetId([
            'email' => 'bd-decider-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'BD-Decider', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function coins(int $country): int
    {
        return (int) DB::table('countries')->where('id', $country)->value('coins');
    }

    private function decisions(): BannerRequestDecisions
    {
        return app(BannerRequestDecisions::class);
    }

    private function refundRows(int $request): int
    {
        return Schema::hasTable('country_banner_refunds') ? DB::table('country_banner_refunds')->where('request_id', $request)->count() : 0;
    }

    private function ledgerLines(int $country): int
    {
        return DB::table('charges')->where('user_id', $country)->where('user_type', 'country')->count();
    }

    public function test_an_approval_fires_one_event_after_the_commit_and_a_replay_fires_none(): void
    {
        Event::fake([BannerRequestApproved::class, BannerRequestRejected::class]);
        $f = $this->pendingRequest(500, 0, 'display_qa_strip_b', 3);
        $admin = $this->adminId();

        $row = $this->decisions()->approve($f['request'], $admin, 'Decider');

        $this->assertSame('approved', $row->status);
        $this->assertTrue(DB::table('home_carousel_displays')->where('home_carousel_id', $f['banner'])->where('display_type', 'qa_strip_b')->exists(), 'the banner is on show');
        Event::assertDispatchedTimes(BannerRequestApproved::class, 1);
        Event::assertDispatched(BannerRequestApproved::class, fn ($e) => $e->requestId === $f['request'] && $e->bannerId === $f['banner']
            && $e->requesterId === $f['manager'] && $e->coinsPaid === 500 && $e->hours === 3 && $e->placement === 'display_qa_strip_b'
            && $e->decidedById === $admin && $e->decidedByName === 'Decider');

        $this->assertNull($this->decisions()->approve($f['request'], $admin, 'Decider'), 'a replay is turned away');
        $this->assertNull($this->decisions()->reject($f['request'], $admin, 'Decider'), 'and a reject cannot follow an approve');
        Event::assertDispatchedTimes(BannerRequestApproved::class, 1);
        Event::assertNotDispatched(BannerRequestRejected::class);
        $this->assertSame('approved', DB::table('superadmin_banner_requests')->where('id', $f['request'])->value('status'));
    }

    public function test_a_rejection_fires_one_event_that_carries_what_was_paid_and_when_it_was_decided(): void
    {
        Event::fake([BannerRequestApproved::class, BannerRequestRejected::class]);
        $f = $this->pendingRequest(750);
        $admin = $this->adminId();

        $this->decisions()->reject($f['request'], $admin, 'Decider');

        Event::assertDispatchedTimes(BannerRequestRejected::class, 1);
        Event::assertDispatched(BannerRequestRejected::class, fn ($e) => $e->requestId === $f['request'] && $e->coinsPaid === 750
            && $e->requesterId === $f['manager'] && $e->decidedById === $admin
            && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d\.\d{6}$/', $e->decidedAt) === 1);
        $this->assertNull($this->decisions()->reject($f['request'], $admin, 'Decider'));
        $this->assertNull($this->decisions()->approve($f['request'], $admin, 'Decider'));
        Event::assertDispatchedTimes(BannerRequestRejected::class, 1);
        Event::assertNotDispatched(BannerRequestApproved::class);
        $this->assertFalse(DB::table('home_carousel_displays')->where('home_carousel_id', $f['banner'])->exists(), 'a rejected request puts nothing on show');
    }

    public function test_a_listener_that_throws_never_undoes_the_decision(): void
    {
        $f = $this->pendingRequest(500, 0);
        Event::listen(BannerRequestRejected::class, function () {
            throw new \RuntimeException('a listener failed');
        });

        $row = $this->decisions()->reject($f['request'], $this->adminId(), 'Decider');

        $this->assertSame('rejected', $row->status, 'the decision stands');
        $this->assertSame('rejected', DB::table('superadmin_banner_requests')->where('id', $f['request'])->value('status'));
    }

    public function test_a_rejection_gives_the_country_nothing_back_whatever_runs_twice(): void
    {
        $f = $this->pendingRequest(500, 100);
        $admin = $this->adminId();
        $lines = $this->ledgerLines($f['country']);

        $row = $this->decisions()->reject($f['request'], $admin, 'Decider');

        $this->assertNotNull($row);
        $this->assertSame(100, $this->coins($f['country']), 'the 500 that were paid are not credited back');
        $this->assertSame(0, $this->refundRows($f['request']));
        $this->assertSame($lines, $this->ledgerLines($f['country']), 'no ledger line is written');

        // the same event again (a duplicate delivery): still nothing
        event(new BannerRequestRejected($f['request'], $f['banner'], $f['manager'], 500, 2, 'display_qa_strip_b', $admin, 'Decider', '2026-10-19 10:00:00.000001', 1, 'country', $f['country']));

        $this->assertSame(100, $this->coins($f['country']));
        $this->assertSame($lines, $this->ledgerLines($f['country']));
    }

    public function test_an_approval_whose_placement_cannot_be_written_rejects_the_request_and_refunds_nothing(): void
    {
        $f = $this->pendingRequest(500, 100);
        $admin = $this->adminId();
        $lines = $this->ledgerLines($f['country']);
        \Illuminate\Support\Facades\DB::table('home_carousel_displays')->insert([
            'home_carousel_id' => $f['banner'], 'display_type' => 'qa_strip_b', 'duration' => 2, 'duration_unit' => 'months', 'status' => 1,
            'created_at' => now(), 'end_at' => now()->addMonths(2),
        ]);
        Event::listen('eloquent.updating: ' . \Modules\Banners\Entities\HomeCarouselDisplay::class, fn () => false);

        try {
            $this->decisions()->approve($f['request'], $admin, 'Decider');
            $this->fail('the approval must not succeed when the placement was not written');
        } catch (\Modules\Banners\Services\BannerPlacementNotApplied) {
        }

        $this->assertSame('rejected', DB::table('superadmin_banner_requests')->where('id', $f['request'])->value('status'));
        $this->assertSame(100, $this->coins($f['country']), 'the 500 coins are not given back');
        $this->assertSame(0, $this->refundRows($f['request']));
        $this->assertSame($lines, $this->ledgerLines($f['country']));
    }

    public function test_a_zero_coin_request_moves_no_coin(): void
    {
        $f = $this->pendingRequest(0, 40);

        $this->decisions()->reject($f['request'], $this->adminId(), 'Decider');

        $this->assertSame(40, $this->coins($f['country']));
        $this->assertSame(0, $this->refundRows($f['request']));
    }

    public function test_without_the_banners_feature_the_country_screens_answer_404(): void
    {
        $this->app->bind(BannerMarketplace::class, NullBannerMarketplace::class);

        foreach ([
            \Modules\Banners\Admin\Controllers\CountryHomeCarouselController::class,
        ] as $class) {
            $controller = $this->app->make($class);
            $banners = new \ReflectionMethod($controller, 'banners');
            $banners->setAccessible(true);

            try {
                $banners->invoke($controller);
                $this->fail("$class reached the banners feature although it is not there");
            } catch (HttpException $e) {
                $this->assertSame(404, $e->getStatusCode(), $class);
            }
        }

        $null = new NullBannerMarketplace();
        $this->assertFalse($null->available());
        $this->assertSame(['found' => 0, 'shared' => false], $null->countryScope(1, [1]));
    }

    public function test_the_real_port_is_bound_when_the_feature_is_on(): void
    {
        $this->assertInstanceOf(BannerMarketplaceService::class, app(BannerMarketplace::class));
        $this->assertTrue(app(BannerMarketplace::class)->available());
    }

    public function test_the_port_files_a_request_with_who_paid(): void
    {
        $f = $this->pendingRequest(500, 0, 'display_qa_strip_b');
        $port = app(BannerMarketplace::class);
        // the admin notification links to the requests screen: a panel route, which this test does not boot
        \Illuminate\Support\Facades\Route::get('admin/country-banner-requests', fn () => '')->name('admin.country-banner-requests.index');
        app('router')->getRoutes()->refreshNameLookups();
        $sibling = DB::table('admin_users')->insertGetId([
            'email' => 'bd-sub-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'BD-SUB', 'type' => 'sub_country',
            'country_id' => $f['country'], 'parent_id' => $f['manager'], 'di' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $id = $port->file($f['banner'], $sibling, 'BD-SUB', 'display_qa_strip_b', 4, 48, 'country', $f['country']);

        $row = DB::table('superadmin_banner_requests')->where('id', $id)->first();
        $this->assertSame(['pending', 'display_qa_strip_b', 4, 48, $sibling], [$row->status, $row->notes, (int) $row->hours, (int) $row->coins_deducted, (int) $row->user_id]);
        $this->assertSame(['country', $f['country'], 1], [$row->payer_type, (int) $row->payer_id, (int) $row->paid_round]);
    }

    private function bannerOf(int $request): int
    {
        return (int) DB::table('superadmin_banner_requests')->where('id', $request)->value('home_carousel_id');
    }

    public function test_the_port_scopes_a_banner_to_the_countries_that_show_it(): void
    {
        $places = new \ReflectionProperty(\App\Support\StripPlaces::class, 'places');
        $before = $places->getValue();
        \App\Support\StripPlaces::flush();
        \App\Support\StripPlaces::announce('qa_strip_a', 'qa', 'QA strip A', country: true);
        try {
            $this->scopesABannerToTheCountriesThatShowIt();
        } finally {
            $places->setValue(null, $before);
        }
    }

    private function scopesABannerToTheCountriesThatShowIt(): void
    {
        $f = $this->pendingRequest();
        $other = $this->pendingRequest();
        $port = app(BannerMarketplace::class);

        $this->assertSame(['found' => 0, 'shared' => false], $port->countryScope($f['country'], [$f['banner']]));

        $port->showInCountry($port->bannerModel()->newQuery()->findOrFail($f['banner']), $f['country'], 5, 2);
        $this->assertSame(['found' => 1, 'shared' => false], $port->countryScope($f['country'], [$f['banner']]));
        $display = DB::table('home_carousel_displays')->where('home_carousel_id', $f['banner'])->where('display_type', 'qa_strip_a')->first();
        $this->assertSame(['days', 5], [$display->duration_unit, (int) $display->duration]);

        $port->showInCountry($port->bannerModel()->newQuery()->findOrFail($f['banner']), $other['country'], 5, 2);
        $this->assertTrue($port->countryScope($f['country'], [$f['banner']])['shared'], 'a banner another country shows too is not this country\'s to change');

        $ids = $port->bannerModel()->newQuery()->tap(fn ($q) => $port->scopeToCountry($q, $other['country']))->pluck('id')->all();
        $this->assertContains($f['banner'], $ids);
    }

    public function test_the_two_features_do_not_name_each_others_classes(): void
    {
        $root = dirname(__DIR__, 4);
        $offences = [];
        $scan = function (string $dir, callable $skip, string $needle, string $label) use (&$offences, $root) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$dir", \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                $rel = ltrim(substr($path, strlen($root)), '/');
                if ($file->getExtension() !== 'php' || $skip($rel)) {
                    continue;
                }
                $src = (string) file_get_contents($path);
                if (preg_match($needle, $src, $m)) {
                    $offences[] = "$label: $rel ({$m[0]})";
                }
            }
        };

        // banners names nothing of the country (its old migrations' comments aside)
        $scan('Modules/Banners', fn ($rel) => str_contains($rel, '/Database/Migrations/') || str_contains($rel, '/Tests/'),'/Modules\\\\Country\\\\(?!Entities\\\\CountryBannerRequest\b)|CountryAccountHelper|EntityWalletService/', 'banners->country');
        // the country and the shared screens reach banners through the port only
        $scan('Modules/AdminPositions/Country', fn ($rel) => str_contains($rel, '/Database/Migrations/'), '/use Modules\\\\Banners\\\\(?!Contracts\\\\)|[^\'"]\\\\?Modules\\\\Banners\\\\(Entities|Services|Admin|Http)/', 'country->banners');
        $scan('app/Admin/Controllers', fn ($rel) => false, '/Modules\\\\Banners\\\\/', 'screens->banners');

        $this->assertSame([], $offences);
    }
}
