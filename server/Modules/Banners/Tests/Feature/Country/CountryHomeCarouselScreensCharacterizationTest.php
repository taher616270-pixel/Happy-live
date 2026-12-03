<?php

namespace Modules\Banners\Tests\Feature\Country;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The country portal's banner screen (CountryHomeCarouselController) shows a country manager's banners to the users of its
 * own country and costs nothing (owner 2026-11-05): no request button, no wallet touched, and a banner of another country is refused to show,
 * edit, update or delete (a shared one is read-only here).
 */
class CountryHomeCarouselScreensCharacterizationTest extends TestCase
{

    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private int $countryId;
    private int $otherCountryId;
    private int $accountId;
    private array $banners = [];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        DB::table('admin_notifications')->delete();
        DB::table('superadmin_banner_requests')->delete();
    }

    private function country(string $name, int $coins): int
    {
        static $next = 960000;

        return (int) DB::table('countries')->insertGetId([
            'id' => ++$next,
            'name' => $name . uniqid(), 'e_name' => strtolower($name) . uniqid(), 'status' => 1, 'coins' => $coins,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function banner(array $countries, array $displays = []): int
    {
        static $next = 950000;
        $id = (int) DB::table('home_carousels')->insertGetId([
            'id' => ++$next,
            'img' => 'qa/banner.png', 'enable' => 1, 'sort' => 1, 'type' => '0', 'input' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ($countries as $countryId) {
            DB::table('banner_country')->insert(['home_carousel_id' => $id, 'country_id' => $countryId]);
        }

        foreach ($displays as $display) {
            DB::table('home_carousel_displays')->insert([
                'home_carousel_id' => $id, 'display_type' => $display, 'end_at' => now()->addDay(), 'duration' => 24,
                'duration_unit' => 'hours', 'created_at' => now(), 'updated_at' => now(), 'status' => 1,
            ]);
        }

        return $id;
    }

    private function permit(int $roleId, array $slugs): void
    {
        foreach ($slugs as $slug) {
            $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
        }
    }

    private function fixtures(int $coins = 1000): array
    {
        $this->countryId = $this->country('QA-HC', $coins);
        $this->otherCountryId = $this->country('QA-HC-other', 1000);
        $this->banners = [
            'own' => $this->banner([$this->countryId]),
            'foreign' => $this->banner([$this->otherCountryId]),
            'shown' => $this->banner([$this->countryId], ['home_top']),
        ];

        $this->accountId = (int) DB::table('admin_users')->insertGetId([
            'id' => 970001,
            'email' => 'qa-hc-country-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA HC country', 'type' => 'country',
            'country_id' => $this->countryId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-hc-country-' . uniqid(), ['type' => 'country']);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $this->accountId, 'created_at' => now(), 'updated_at' => now()]);
        $this->permit($roleId, ['browse-banner', 'create-banner', 'edit-banner', 'delete-banner', 'action-switch-banner']);
        Admin::flushAllCachedPermissions();

        return ['country' => Admin::findOrFail($this->accountId)];
    }

    private function as(Admin $who)
    {
        // What Octane does before every request: a page's scripts must not pile onto the next page's.
        \App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);

        $this->app['auth']->forgetGuards();
        $this->actingAs($who, 'admin');

        return $this;
    }

    /** @return array<string, array{0: string}> */
    public static function screens(): array
    {
        return ['country portal' => ['portal']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_a_banner_of_another_country_cannot_be_edited_updated_or_deleted(string $screen): void
    {
        $who = $this->fixtures();
        [$prefix, $caller] = ['/country/home-carousel', $who['country']];

        $foreign = $this->banners['foreign'];
        $own = $this->banners['own'];
        $before = (array) DB::table('home_carousels')->where('id', $foreign)->first();

        $this->assertSame(404, $this->as($caller)->get("{$prefix}/{$foreign}/edit")->getStatusCode(), 'edit form');
        $this->assertSame(404, $this->as($caller)->get("{$prefix}/{$foreign}")->getStatusCode(), 'show');

        foreach (['PUT', 'PATCH'] as $method) {
            $response = $this->as($caller)->json($method, "{$prefix}/{$foreign}", ['sort' => 77, 'enable' => 'off', 'type' => 'normal', 'form' => 1, 'input' => 1]);
            $this->assertSame(404, $response->getStatusCode(), "{$method} on another country's banner");
        }

        $this->assertSame(404, $this->as($caller)->deleteJson("{$prefix}/{$foreign}")->getStatusCode(), 'DELETE on another country banner');

        $this->assertSame($before, (array) DB::table('home_carousels')->where('id', $foreign)->first(), 'the other country banner is untouched');

        // control: the screen's own country's banner is still editable and deletable
        $this->assertSame(200, $this->as($caller)->get("{$prefix}/{$own}/edit")->getStatusCode(), 'own edit form');
        $this->assertNotSame(404, $this->as($caller)->json('PUT', "{$prefix}/{$own}", ['sort' => 9, 'type' => 'normal', 'form' => 1, 'input' => 1])->getStatusCode(), 'own update');
        $this->assertNotSame(404, $this->as($caller)->deleteJson("{$prefix}/{$own}")->getStatusCode(), 'own delete');
        $this->assertNull(DB::table('home_carousels')->where('id', $own)->first(), 'and the delete really removed it');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_a_batch_of_ids_with_a_foreign_banner_in_it_touches_nothing(string $screen): void
    {
        $who = $this->fixtures();
        [$prefix, $caller] = ['/country/home-carousel', $who['country']];

        $own = $this->banners['own'];
        $foreign = $this->banners['foreign'];
        $before = (array) DB::table('home_carousels')->where('id', $foreign)->first();

        // Form::destroy/update explode('a,b'); the guard used to see only the first id.
        foreach (["{$own},{$foreign}", "{$foreign},{$own}", "{$own}, {$foreign}", "{$own},{$own},{$foreign}", "{$own},x", "{$own},"] as $batch) {
            $this->assertSame(404, $this->as($caller)->deleteJson("{$prefix}/{$batch}")->getStatusCode(), "DELETE {$batch}");
            $this->assertSame(404, $this->as($caller)->json('PUT', "{$prefix}/{$batch}", ['sort' => 77, 'type' => 'normal', 'form' => 1, 'input' => 1])->getStatusCode(), "PUT {$batch}");
        }

        $this->assertNotNull(DB::table('home_carousels')->where('id', $own)->first(), 'the own banner of a refused batch is kept too');
        $this->assertSame($before, (array) DB::table('home_carousels')->where('id', $foreign)->first(), 'the foreign banner is untouched');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('screens')]
    public function test_a_banner_shared_with_another_country_is_not_changed_or_detached_from_here(string $screen): void
    {
        $who = $this->fixtures();
        [$prefix, $caller] = ['/country/home-carousel', $who['country']];

        $shared = $this->banner([$this->countryId, $this->otherCountryId]);
        $before = (array) DB::table('home_carousels')->where('id', $shared)->first();

        $this->assertSame(403, $this->as($caller)->json('PUT', "{$prefix}/{$shared}", ['sort' => 77, 'type' => 'normal', 'form' => 1, 'input' => 1])->getStatusCode(), 'update');
        $this->assertSame(403, $this->as($caller)->deleteJson("{$prefix}/{$shared}")->getStatusCode(), 'delete');
        $this->assertSame($before, (array) DB::table('home_carousels')->where('id', $shared)->first());
        $this->assertEqualsCanonicalizing([$this->countryId, $this->otherCountryId], DB::table('banner_country')->where('home_carousel_id', $shared)->pluck('country_id')->map(fn ($c) => (int) $c)->all(), 'still shown to both');
    }

    public function test_the_banner_screen_offers_no_request_button_and_a_page_never_touches_a_wallet(): void
    {
        $who = $this->fixtures();

        $grid = $this->as($who['country'])->get('/country/home-carousel')->assertOk()->getContent();
        $this->as($who['country'])->get('/country/home-carousel/create')->assertOk();
        $this->as($who['country'])->get("/country/home-carousel/{$this->banners['own']}/edit")->assertOk();

        $this->assertStringNotContainsString('request-banner', $grid);
        $this->assertStringNotContainsString('ap-banner-config', $grid);
        $this->assertSame(1000, (int) DB::table('countries')->where('id', $this->countryId)->value('coins'));
    }

    public function test_saving_a_banner_never_detaches_another_country_even_when_the_screen_check_is_bypassed(): void
    {
        $who = $this->fixtures();
        $shared = $this->banner([$this->countryId, $this->otherCountryId]);
        $controller = new \Modules\Banners\Admin\Controllers\CountryHomeCarouselController();

        // What the screen refuses is a request for the shared banner; the form's own save must be
        // safe too, whatever reaches it (a future route, a call that skips update()).
        $this->as($who['country']);
        $this->app->instance('request', \Illuminate\Http\Request::create("/country/home-carousel/{$shared}", 'PUT', ['sort' => 4, 'type' => 'normal', 'form' => 1, 'input' => 1]));
        $form = new \ReflectionMethod($controller, 'form');
        $form->setAccessible(true);
        $form->invoke($controller)->update($shared);

        $this->assertEqualsCanonicalizing(
            [$this->countryId, $this->otherCountryId],
            DB::table('banner_country')->where('home_carousel_id', $shared)->pluck('country_id')->map(fn ($c) => (int) $c)->all(),
            'still shown to both countries'
        );
    }
}
