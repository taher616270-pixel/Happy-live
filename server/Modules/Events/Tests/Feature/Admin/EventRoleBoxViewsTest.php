<?php

namespace Modules\Events\Tests\Feature\Admin;

use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Nwidart\Modules\Facades\Module;
use Modules\Events\Entities\GeneralRole;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #473 (grid/users role views): PkEventRoleView, WeeklyStarRoleView and weeklyCpRole were three copies of one role box;
 * they are wrappers around the <x-events::role-box> component now. Each variant is rendered for real: it must show ITS role (not another
 * screen's), weekly CP must keep its plain link instead of tabs.
 * (Output equality with the old copies was measured by rendering both, in en and ar, with and without a stored role.)
 */
class EventRoleBoxViewsTest extends RegressionTestCase
{
    private const TABS = ['PkEventRoleView' => 'pk_event', 'WeeklyStarRoleView' => 'weekly_star'];

    /** the add-on each role-box view belongs to: a view of an add-on that is not installed has no view namespace and is not part of the screen */
    private const ADD_ON = ['PkEventRoleView' => 'EventPk', 'WeeklyStarRoleView' => 'EventWeeklyStar', 'weeklyCpRole' => 'EventWeeklyCp'];

    private const TYPES = ['pk_event', 'weekly_star', 'weekly_cp'];

    private function signIn(string $lan = 'en'): void
    {
        View::share('errors', new ViewErrorBag());
        $id = DB::table('admin_users')->insertGetId(['email' => 'qa-erb-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-ERB', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::find($id);
        $admin->lan = $lan;
        Auth::login($admin);
    }

    /** the three role boxes live in their add-on's own views; weekly CP's too */
    private const NAMESPACED = [
        'PkEventRoleView' => 'pk_event::PkEventRoleView',
        'WeeklyStarRoleView' => 'weekly_star::WeeklyStarRoleView',
        'weeklyCpRole' => 'event_weekly_cp::weeklyCpRole',
    ];

    /** @return array<string, string> the tab views of the add-ons that are installed */
    private function tabs(): array
    {
        return array_filter(self::TABS, fn (string $type, string $view): bool => Module::isEnabled(self::ADD_ON[$view]), ARRAY_FILTER_USE_BOTH);
    }

    /** @return list<string> every role-box view of the add-ons that are installed */
    private function views(): array
    {
        return array_values(array_filter(array_keys(self::ADD_ON), fn (string $view): bool => Module::isEnabled(self::ADD_ON[$view])));
    }

    private function render(string $view): string
    {
        if (isset(self::ADD_ON[$view]) && ! Module::isEnabled(self::ADD_ON[$view])) {
            $this->markTestSkipped(self::ADD_ON[$view] . ' is not installed: its role box has no view to render.');
        }

        return view(self::NAMESPACED[$view] ?? "admin.grid.users.{$view}")->render();
    }

    public function test_each_screen_offers_to_create_its_own_role_when_it_has_none(): void
    {
        $this->signIn();
        GeneralRole::query()->whereIn('type', self::TYPES)->delete();

        foreach ($this->tabs() as $view => $type) {
            $html = $this->render($view);
            $this->assertStringContainsString("general-rols/create?type={$type}", $html, "{$view} links to its own role type");
            foreach (array_diff(self::TYPES, [$type]) as $other) {
                $this->assertStringNotContainsString("general-rols/create?type={$other}", $html, "{$view} must not carry {$other}'s link");
            }
            $this->assertStringContainsString('pnl-tabs', $html, "{$view} shows the language tabs");
        }
    }

    public function test_each_screen_edits_the_role_of_its_own_type(): void
    {
        $this->signIn();
        GeneralRole::query()->whereIn('type', self::TYPES)->delete();
        $ids = [];
        foreach (self::TYPES as $type) {
            $ids[$type] = GeneralRole::query()->create(['type' => $type, 'desc_en' => "EN {$type}", 'desc_ar' => "AR {$type}"])->id;
        }

        foreach ($this->tabs() as $view => $type) {
            $html = $this->render($view);
            $this->assertStringContainsString("general-rols/{$ids[$type]}/edit", $html, "{$view} edits its own role");
            foreach (array_diff(self::TYPES, [$type]) as $other) {
                $this->assertStringNotContainsString("general-rols/{$ids[$other]}/edit", $html, "{$view} must not edit {$other}'s role");
            }
        }
    }

    /** The language tabs open on the panel's own language: an Arabic admin used to land on the English tab (PK rules page, 12-01). */
    public function test_the_language_tabs_open_on_the_admins_language(): void
    {
        foreach (array_keys($this->tabs()) as $view) {
            foreach (['ar' => 'en', 'en' => 'ar'] as $lan => $other) {
                $this->signIn($lan);
                $html = $this->render($view);
                $this->assertMatchesRegularExpression('/<div id="rule-tab-' . $other . '"\s+hidden/', $html, "{$view}/{$lan}: the other language's pane is hidden");
                $this->assertDoesNotMatchRegularExpression('/<div id="rule-tab-' . $lan . '"\s+hidden/', $html, "{$view}/{$lan}: the admin's own language pane is shown");
            }
        }
    }

    public function test_weekly_cp_shows_its_role_description_as_a_link_in_the_admins_language(): void
    {
        GeneralRole::query()->whereIn('type', self::TYPES)->delete();
        $id = GeneralRole::query()->create(['type' => 'weekly_cp', 'desc_en' => 'EN weekly cp rule', 'desc_ar' => 'AR weekly cp rule'])->id;

        $this->signIn('en');
        $en = $this->render('weeklyCpRole');
        $this->assertStringContainsString("general-rols/{$id}/edit", $en);
        $this->assertStringContainsString('EN weekly cp rule', $en);
        $this->assertStringNotContainsString('AR weekly cp rule', $en);
        $this->assertStringNotContainsString('pnl-tabs', $en, 'weekly CP has a link, not the language tabs');

        $this->signIn('ar');
        $ar = $this->render('weeklyCpRole');
        $this->assertStringContainsString('AR weekly cp rule', $ar);
        $this->assertStringNotContainsString('EN weekly cp rule', $ar);
    }

    public function test_a_role_description_is_escaped_in_both_languages(): void
    {
        GeneralRole::query()->whereIn('type', self::TYPES)->delete();
        GeneralRole::query()->create(['type' => 'weekly_cp', 'desc_en' => '<b>en-bold</b><script>alert(1)</script>', 'desc_ar' => '<i>ar-italic</i>']);

        foreach (['en' => ['<b>en-bold</b>', '&lt;b&gt;en-bold&lt;/b&gt;'], 'ar' => ['<i>ar-italic</i>', '&lt;i&gt;ar-italic&lt;/i&gt;']] as $lan => [$raw, $escaped]) {
            $this->signIn($lan);
            $html = $this->render('weeklyCpRole');
            $this->assertStringNotContainsString($raw, $html, "{$lan}: the description is data, not markup");
            $this->assertStringContainsString($escaped, $html);
            $this->assertStringNotContainsString('<script>alert(1)</script>', $html, "{$lan}: an injected script tag is not rendered");
        }
    }

    public function test_every_role_box_is_balanced_and_carries_no_script_or_style_of_its_own(): void
    {
        $this->signIn();
        GeneralRole::query()->whereIn('type', self::TYPES)->delete();

        foreach ($this->views() as $view) {
            $html = $this->render($view);
            $this->assertSame(substr_count($html, '<div'), substr_count($html, '</div>'), "{$view}: every <div> is closed");
            $this->assertStringNotContainsString('<script>', $html, "{$view}: the role box has no script");
            $this->assertStringNotContainsString('<style>', $html, "{$view}: the role box has no style");
        }
    }

    public function test_the_host_level_screen_uses_the_same_role_box_for_its_own_role(): void
    {
        if (! Module::isEnabled('HostLevel')) {
            $this->markTestSkipped('HostLevel is not installed: the host-level screen and its role box are not there.');
        }
        $this->signIn();
        GeneralRole::query()->whereIn('type', [...self::TYPES, 'host_level'])->delete();
        $none = view('hostlevel::generalRole')->render();
        $id = GeneralRole::query()->create(['type' => 'host_level', 'desc_en' => 'EN host', 'desc_ar' => 'AR host'])->id;
        $one = view('hostlevel::generalRole')->render();

        $this->assertStringContainsString('general-rols/create?type=host_level', $none);
        $this->assertStringContainsString("general-rols/{$id}/edit", $one);
        $this->assertStringContainsString('pnl-tabs', $one);
        $this->assertStringContainsString('admin.roles', str_replace(__('admin.roles'), 'admin.roles', $one), 'the shared box title');
        $this->assertStringNotContainsString('<script>', $one);
        $this->assertStringNotContainsString('<style>', $one, 'the old switch css that nothing on the page used is gone');
        $this->assertSame(substr_count($one, '<div'), substr_count($one, '</div>'));
        $this->assertStringContainsString('language-tabs', (string) file_get_contents(base_path('Modules/HostLevel/Resources/views/generalRole.blade.php')));
    }

    /** The two ids the removed handler listened on. Nothing a role-box page renders carries them. */
    public function test_nothing_renders_the_checkboxes_the_removed_role_box_script_listened_to(): void
    {
        $this->signIn();
        foreach ($this->views() as $view) {
            $html = $this->render($view);
            $this->assertStringNotContainsString('stopChargeCheckbox', $html);
            $this->assertStringNotContainsString('chargeYourselfCheckbox', $html);
        }
        if (Module::isEnabled('HostLevel')) {
            $host = view('hostlevel::generalRole')->render();
            $this->assertStringNotContainsString('stopChargeCheckbox', $host);
            $this->assertStringNotContainsString('chargeYourselfCheckbox', $host);
        }

        // chargeYourselfCheckbox is rendered by no view at all; stopChargeCheckbox only by the three views below, none of which a role-box
        // screen's controller renders.
        $carriers = [];
        foreach ([base_path('resources/views'), ...(glob(base_path('Modules/*/Resources/views')) ?: [])] as $dir) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                $src = str_ends_with($f->getFilename(), '.blade.php') ? (string) file_get_contents($f->getPathname()) : '';
                $this->assertStringNotContainsString('chargeYourselfCheckbox', $src, $f->getPathname());
                if (str_contains($src, 'stopChargeCheckbox')) {
                    $carriers[] = substr(str_replace(DIRECTORY_SEPARATOR, '/', $f->getPathname()), strlen(str_replace(DIRECTORY_SEPARATOR, '/', base_path())) + 1);
                }
            }
        }
        sort($carriers);
        $this->assertSame([
            'Modules/Gifts/Resources/views/admin/close_open_gifts.blade.php', // moved from resources/views/admin/grid/users/closeOpenGifts.blade.php
        ], $carriers);

        foreach ([
            'Modules/EventWeeklyCp/Http/Controllers/web/WeeklyCpController.php',
            'Modules/EventPk/Http/Controllers/web/PkEventController.php', 'Modules/EventWeeklyStar/Http/Controllers/web/WeeklyEventNController.php',
            'Modules/HostLevel/Http/Controllers/web/HostLevelController.php',
        ] as $controller) {
            $src = (string) file_get_contents(base_path($controller));
            foreach (['RoomsChange', 'closeOpenGifts', 'userChargeView'] as $carrier) {
                $this->assertStringNotContainsString($carrier, $src, "{$controller} does not render {$carrier}");
            }
        }
    }
}
