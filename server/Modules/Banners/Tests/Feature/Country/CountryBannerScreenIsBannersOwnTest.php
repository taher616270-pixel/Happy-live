<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature\Country;

use App\Models\Admin;
use App\Models\AppFeature;
use App\Support\BannerEventTargets;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Banners\Admin\Controllers\CountryHomeCarouselController;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The country portal's banner screen is the banners feature's own (owner 2026-11-11): the banners declare it in their feature.json
 * (`portals.country`) with a controller of their own, a country account sees the banners of its country and no other, and the screen is
 * closed with the feature. It needs no `requires` on the portal: where the portal is not installed there is simply no door to it.
 */
final class CountryBannerScreenIsBannersOwnTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();
        $this->setBanners(1);
    }

    protected function tearDown(): void
    {
        $this->setBanners(1);
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    private function setBanners(int $status): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'banners_splash'], ['name' => 'banners_splash', 'status' => $status]);
        Cache::flush();
    }

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return json_decode((string) file_get_contents(base_path('Modules/Banners/feature.json')), true, 512, JSON_THROW_ON_ERROR);
    }

    public function test_the_banners_declare_the_country_portal_screen_with_a_controller_of_their_own(): void
    {
        $screens = array_values(array_filter($this->manifest()['slots']['panel_screens'], fn (array $s): bool => $s['id'] === 'country-home-carousel'));

        $this->assertCount(1, $screens);
        $screen = $screens[0];
        $this->assertSame('country', $screen['scope']);
        $this->assertTrue($screen['portal_only']);
        $this->assertSame(['country'], array_keys($screen['portals']));
        $this->assertSame(['resource', 'home-carousel'], array_slice($screen['portals']['country'][0], 0, 2));
        $this->assertStringStartsWith('Modules\\Banners\\', $screen['controller']);
        $this->assertTrue(class_exists($screen['controller']));
        $this->assertSame(CountryHomeCarouselController::class, $screen['controller']);
    }

    public function test_the_permissions_of_the_screen_are_the_banners_and_open_to_the_country_position(): void
    {
        $byKey = [];
        foreach ($this->manifest()['slots']['panel_permissions'] as $p) {
            $byKey[$p['key']] = $p['default_positions'];
        }

        foreach (['browse-banner', 'action-switch-banner'] as $key) {
            $this->assertContains('country', $byKey[$key] ?? [], $key);
        }
    }

    public function test_the_banners_feature_names_no_other_feature_in_the_screen(): void
    {
        $root = base_path('Modules/Banners/Admin/Controllers');
        foreach (['CountryHomeCarouselController.php', 'Concerns/CountryBannerScreenTrait.php'] as $file) {
            $text = (string) file_get_contents($root . '/' . $file);
            $this->assertStringNotContainsString('AdminPositions', $text, $file);
            $this->assertDoesNotMatchRegularExpression('/weekly_star|charge_event|event_period|weekly_cp|pk_event/', $text, $file . ' names an event kind');
        }
    }

    public function test_the_form_offers_only_the_announced_event_kinds_and_nothing_else(): void
    {
        $account = $this->account($this->country());

        $fields = $this->formFields($account);
        $this->assertNotContains('owner_id', array_keys($fields), 'no owner picker: the banners have no type that needs one');
        $this->assertSame(['normal', 'link'], array_keys($this->optionsOf($fields['type'])), 'no kind announced: no event choice, only the two plain types');

        BannerEventTargets::announce('qa_kind', 'qa', 'QA kind');
        $fields = $this->formFields($account);
        $this->assertSame(['normal', 'link', 'event'], array_keys($this->optionsOf($fields['type'])));
        $this->assertSame(['qa_kind'], array_keys($this->optionsOf($fields['event_type'])));
    }

    public function test_a_country_account_sees_the_banners_of_its_country_and_no_other(): void
    {
        $mine = $this->country();
        $other = $this->country();
        $account = $this->account($mine);
        $own = $this->banner($mine, 'own.png', $x);
        $foreign = $this->banner($other, 'foreign.png', $x);
        $shared = $this->banner($mine, 'shared.png', $x, [$other]);

        $this->as($account);
        $controller = app(CountryHomeCarouselController::class);
        $grid = (new \ReflectionMethod($controller, 'grid'))->invoke($controller);
        $ids = $grid->model()->buildData(false);

        $listed = collect($ids)->pluck('id')->map(fn ($i) => (int) $i)->all();
        $this->assertContains($own, $listed);
        $this->assertContains($shared, $listed, 'a shared banner is listed (read-only: changing it is 403)');
        $this->assertNotContains($foreign, $listed);
    }

    public function test_the_screen_is_closed_with_the_feature(): void
    {
        $account = $this->account($this->country());

        $this->setBanners(1);
        $this->assertNotSame(403, $this->as($account)->get('/country/home-carousel')->getStatusCode(), 'open: the screen answers');

        // a screen of a closed feature answers 403 in every portal (FeatureScreenGuard)
        $this->setBanners(0);
        $this->as($account)->get('/country/home-carousel')->assertForbidden();
        $this->as($account)->get('/country/home-carousel/create')->assertForbidden();
    }

    /** @return array<string, \Encore\Admin\Form\Field> */
    private function formFields(Admin $account): array
    {
        $this->as($account);
        $controller = app(CountryHomeCarouselController::class);
        $form = (new \ReflectionMethod($controller, 'form'))->invoke($controller);

        return collect($form->builder()->fields())->mapWithKeys(fn ($f) => [$f->column() => $f])->all();
    }

    /** @return array<string, string> */
    private function optionsOf(object $field): array
    {
        return (new \ReflectionProperty($field, 'options'))->getValue($field);
    }

    private function flushPanelState(): void
    {
        Cache::flush();
    }

    private function country(): int
    {
        return (int) DB::table('countries')->insertGetId([
            'name' => 'QA-BS-' . uniqid(), 'e_name' => 'QA-BS-' . uniqid(), 'status' => 1, 'coins' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function account(int $country): Admin
    {
        $id = max((int) DB::table('users')->max('id'), (int) DB::table('admin_users')->max('id')) + 1000 + random_int(1, 500);
        DB::table('admin_users')->insert([
            'id' => $id, 'email' => 'qa-bs-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA BS country', 'type' => 'country',
            'country_id' => $country, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $role = $this->adminRoleId('qa-bs-country-' . uniqid(), ['type' => 'country']);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['browse-banner', 'create-banner', 'edit-banner', 'delete-banner', 'action-switch-banner'] as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    /** @param  list<int>  $alsoIn */
    private function banner(int $country, string $img, ?string &$imgOut, array $alsoIn = []): int
    {
        $imgOut = $img;
        $id = (int) DB::table('home_carousels')->insertGetId(['img' => $img, 'enable' => 1, 'sort' => 1, 'type' => 'normal', 'input' => 0, 'created_at' => now(), 'updated_at' => now()]);
        foreach (array_merge([$country], $alsoIn) as $c) {
            DB::table('banner_country')->insert(['home_carousel_id' => $id, 'country_id' => $c]);
        }

        return $id;
    }

    private function as(Admin $who): self
    {
        \App\Listeners\ResetLaravelAdminStateBeforeOctaneRequest::reset($this->app);
        $this->app['auth']->forgetGuards();
        $this->actingAs($who, 'admin');

        return $this;
    }
}
