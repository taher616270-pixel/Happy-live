<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\Banners\Services\BannerPlacementNotApplied;
use Modules\Banners\Services\BannerRequestDecisions;
use Tests\TestCase;

/**
 * The account that filed a banner request hears about the decision through the feature call `country.notify` (the positions feature owns the bell and
 * registers the call): one array, once per decision, after the commit. Nobody owns the call: nothing rings and the decision stands. A call that throws
 * never undoes the decision.
 */
final class BannerRequestRingsTheBellTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    /** @var array<string,mixed> the registry as it was */
    private array $callsBefore = [];

    /** @var list<array<string,mixed>> */
    private array $rung = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
        \App\Models\AppFeature::query()->updateOrCreate(['slug' => 'banners_splash'], ['name' => 'banners_splash', 'status' => 1]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->callsBefore = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->rung = [];
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->callsBefore);
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    private function owner(?\Closure $fn = null): void
    {
        $registry = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls = $registry->getValue();
        unset($calls['country.notify']);
        $registry->setValue(null, $calls);
        FeatureCalls::register('country.notify', 'banners_splash', $fn ?? function (array $args) {
            $this->rung[] = $args;
        });
    }

    private function nobodyOwns(): void
    {
        $registry = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls = $registry->getValue();
        unset($calls['country.notify']);
        $registry->setValue(null, $calls);
    }

    /** @return array{request:int, banner:int, account:int} */
    private function pending(int $coins = 500, string $placement = 'display_qa_strip_b', int $hours = 2): array
    {
        $account = DB::table('admin_users')->insertGetId([
            'email' => 'bell-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Bell', 'type' => 'country', 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! DB::table('users')->where('id', $account)->exists()) {
            DB::table('users')->insert(['id' => $account, 'name' => 'Bell-FK', 'email' => 'bell-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'uid' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        }
        $banner = DB::table('home_carousels')->insertGetId(['created_at' => now(), 'updated_at' => now(), 'type' => 'normal', 'input' => 0, 'enable' => 0, 'img' => '']);
        $request = DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $account, 'home_carousel_id' => $banner, 'coins_deducted' => $coins, 'status' => 'pending', 'notes' => $placement, 'hours' => $hours,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['request' => $request, 'banner' => $banner, 'account' => $account];
    }

    private function decider(): int
    {
        return DB::table('admin_users')->insertGetId(['email' => 'bell-d-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Bell-D', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function decisions(): BannerRequestDecisions
    {
        return app(BannerRequestDecisions::class);
    }

    public function test_an_approval_rings_the_account_once_with_what_the_bell_needs(): void
    {
        $this->owner();
        $f = $this->pending(500, 'display_qa_strip_b', 3);
        $admin = $this->decider();

        $this->decisions()->approve($f['request'], $admin, 'Decider');

        $this->assertCount(1, $this->rung);
        $this->assertSame([
            'account' => $f['account'],
            'type' => 'banner_request_approved',
            'title' => 'Banner request approved',
            'message' => 'Admin :name (ID: :id) approved the banner request and :coins coins were deducted.',
            'link' => '/home-carousel?itemNotification=' . $f['banner'],
            'data' => ['requested_by' => 'Decider', 'requested_by_id' => $admin, 'item_id' => $f['banner'], 'coins_deducted' => 500, 'hours' => 3],
        ], $this->rung[0]);
        $this->assertSame('approved', DB::table('superadmin_banner_requests')->where('id', $f['request'])->value('status'));

        $this->decisions()->approve($f['request'], $admin, 'Decider');
        $this->decisions()->reject($f['request'], $admin, 'Decider');
        $this->assertCount(1, $this->rung, 'a replay and a late rejection ring nothing');
    }

    public function test_a_rejection_rings_the_account_once_and_says_rejected(): void
    {
        $this->owner();
        $f = $this->pending(750);
        $admin = $this->decider();

        $this->decisions()->reject($f['request'], $admin, 'Decider');

        $this->assertCount(1, $this->rung);
        $this->assertSame('banner_request_rejected', $this->rung[0]['type']);
        $this->assertSame('Banner request rejected', $this->rung[0]['title']);
        $this->assertSame('Admin :name (ID: :id) rejected the banner request.', $this->rung[0]['message']);
        $this->assertSame($f['account'], $this->rung[0]['account']);
        $this->assertSame(750, $this->rung[0]['data']['coins_deducted']);
    }

    public function test_the_texts_are_this_features_strings_in_arabic_and_english(): void
    {
        $this->owner();
        $f = $this->pending();
        $this->decisions()->reject($f['request'], $this->decider(), 'Decider');
        $this->decisions()->approve($this->pending()['request'], $this->decider(), 'Decider');

        foreach ($this->rung as $call) {
            foreach (['title', 'message'] as $field) {
                foreach (['ar', 'en'] as $locale) {
                    $this->assertTrue(app('translator')->hasForLocale($call[$field], $locale), "{$call[$field]} has no text in {$locale}");
                }
            }
        }
        $this->assertCount(2, $this->rung);
    }

    public function test_a_failed_placement_rings_the_rejection_not_the_approval(): void
    {
        $this->owner();
        $f = $this->pending();
        DB::table('home_carousel_displays')->insert([
            'home_carousel_id' => $f['banner'], 'display_type' => 'qa_strip_b', 'duration' => 2, 'duration_unit' => 'months', 'status' => 1,
            'created_at' => now(), 'end_at' => now()->addMonths(2),
        ]);
        Event::listen('eloquent.updating: ' . \Modules\Banners\Entities\HomeCarouselDisplay::class, fn () => false);

        try {
            $this->decisions()->approve($f['request'], $this->decider(), 'Decider');
            $this->fail('the approval must not succeed when the placement was not written');
        } catch (BannerPlacementNotApplied) {
        }

        $this->assertCount(1, $this->rung);
        $this->assertSame('banner_request_rejected', $this->rung[0]['type']);
    }

    public function test_nobody_owns_the_call_so_nothing_rings_and_the_decision_stands(): void
    {
        $this->nobodyOwns();
        $f = $this->pending();

        $row = $this->decisions()->reject($f['request'], $this->decider(), 'Decider');

        $this->assertSame('rejected', $row->status);
        $this->assertSame([], $this->rung);
    }

    public function test_a_bell_that_throws_never_undoes_the_decision_and_is_logged(): void
    {
        $this->owner(function (array $args): void {
            throw new \RuntimeException('the bell is broken');
        });
        Log::spy();
        $f = $this->pending();

        $row = $this->decisions()->approve($f['request'], $this->decider(), 'Decider');

        $this->assertSame('approved', $row->status, 'the decision stands');
        $this->assertSame('approved', DB::table('superadmin_banner_requests')->where('id', $f['request'])->value('status'));
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains((string) $message, 'its bell failed'))->once();
    }
}
