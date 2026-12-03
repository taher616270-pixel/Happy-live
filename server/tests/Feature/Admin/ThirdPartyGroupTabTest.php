<?php

namespace Tests\Feature\Admin;

use App\Admin\Controllers\NotificationSettingsController;
use App\Admin\Support\PanelSlots;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Third Party settings: the cards that name a group (settings.third_party card key `group`) are ONE tab with a pill for each card and ONE card shown at a
 * time (?card=<key>, the first by default); the cards that name none keep a tab of their own. A saved link to one card of a group (?svc=tp-<card>) opens the
 * group's tab with that card selected.
 */
class ThirdPartyGroupTabTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        View::share('errors', new ViewErrorBag());
        View::addNamespace('jtgroup', sys_get_temp_dir() . '/jtgroup-' . getmypid());
        @mkdir(sys_get_temp_dir() . '/jtgroup-' . getmypid() . '/settings', 0777, true);
        foreach (['one', 'two', 'alone'] as $name) {
            file_put_contents(sys_get_temp_dir() . '/jtgroup-' . getmypid() . "/settings/{$name}.blade.php", "<form id=\"form-{$name}\" data-back=\"{{ \$back }}\">card {$name} body</form>");
        }
        PanelSlots::flush();
        PanelSlots::register('settings.third_party_group', 'jtlogin', 'jt', ['label' => 'JT Sign in', 'icon' => 'fa-right-to-bracket']);
        PanelSlots::register('settings.third_party', 'jt_one', 'jt', ['label' => 'JT One', 'icon' => 'fa-one', 'icon_family' => 'fab', 'view' => 'jtgroup::settings.one', 'kit' => true, 'group' => 'jtlogin']);
        PanelSlots::register('settings.third_party', 'jt_two', 'jt', ['label' => 'JT Two', 'icon' => 'fa-two', 'view' => 'jtgroup::settings.two', 'kit' => false, 'group' => 'jtlogin']);
        PanelSlots::register('settings.third_party', 'jt_alone', 'jt', ['label' => 'JT Alone', 'icon' => 'fa-alone', 'view' => 'jtgroup::settings.alone', 'kit' => true]);
    }

    protected function tearDown(): void
    {
        foreach (glob(sys_get_temp_dir() . '/jtgroup-' . getmypid() . '/settings/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir(sys_get_temp_dir() . '/jtgroup-' . getmypid() . '/settings');
        @rmdir(sys_get_temp_dir() . '/jtgroup-' . getmypid());
        parent::tearDown();
    }

    private function page(string $svc, array $query = []): string
    {
        $this->logInPanelAdministrator();
        $this->app->instance('request', Request::create('/admin/third-party-settings', 'GET', ['svc' => $svc] + $query));

        return view('admin.settings.third_party', NotificationSettingsController::cardData())->render();
    }

    public function test_the_cards_of_a_group_are_one_tab_and_the_others_keep_their_own(): void
    {
        $html = $this->page('tp-group-jtlogin');

        $this->assertSame(1, substr_count($html, 'svc=tp-group-jtlogin"'), 'one tab for the group');
        $this->assertStringContainsString('JT Sign in', $html);
        $this->assertStringNotContainsString('?svc=tp-jt_one', $html, 'a card of the group has no tab of its own');
        $this->assertStringNotContainsString('?svc=tp-jt_two', $html);
        $this->assertStringContainsString('svc=tp-jt_alone', $html, 'a card with no group keeps its tab');
        $this->assertStringContainsString('JT Alone', $html);
    }

    public function test_the_group_tab_has_a_pill_for_each_card_and_shows_the_first_card_alone(): void
    {
        $html = $this->page('tp-group-jtlogin');

        $this->assertStringContainsString('pnl-tabs--pill', $html, "the strip of the cards is the kit's pill strip");
        $this->assertStringContainsString('svc=tp-group-jtlogin&amp;card=jt_one"', $html);
        $this->assertStringContainsString('svc=tp-group-jtlogin&amp;card=jt_two"', $html);
        $this->assertMatchesRegularExpression('#class="pnl-tab is-active"><i class="fab fa-one"></i><span>JT One</span>#', $html, 'the first card is the selected pill');
        $this->assertStringContainsString('card one body', $html);
        $this->assertStringNotContainsString('card two body', $html, 'only the selected card is on the page');
        $this->assertStringNotContainsString('pnl-group-section', $html, 'no section wrapper and no repeated title');
        $this->assertSame(1, substr_count($html, '>JT One<'), "the card's name is said once, in its pill");
    }

    public function test_the_card_in_the_url_is_the_one_shown_and_a_wrong_card_falls_back_to_the_first(): void
    {
        $second = $this->page('tp-group-jtlogin', ['card' => 'jt_two']);
        $this->assertStringContainsString('card two body', $second);
        $this->assertStringContainsString('data-back="' . e(admin_url('third-party-settings') . '?svc=tp-group-jtlogin&card=jt_two') . '"', $second, 'a form of the card comes back to the same card');
        $this->assertStringNotContainsString('card one body', $second);
        $this->assertStringContainsString('id="tp-jt_two" class="settings-page"', $second, 'a card that is not a kit card keeps its old wrapper');

        $wrong = $this->page('tp-group-jtlogin', ['card' => 'jt_alone']);   // a card of another tab is not a card of this one
        $this->assertStringContainsString('card one body', $wrong);
        $this->assertStringNotContainsString('card alone body', $wrong);
    }

    public function test_a_saved_link_to_one_card_of_the_group_opens_the_group_tab_at_that_card(): void
    {
        $html = $this->page('tp-jt_two');

        $this->assertMatchesRegularExpression('#aria-selected="true" class="pnl-tab is-active"><i class="fas fa-right-to-bracket"></i><span>JT Sign in</span>#', $html);
        $this->assertStringContainsString('card two body', $html);
        $this->assertStringNotContainsString('card one body', $html);
    }

    public function test_a_card_with_no_group_still_opens_by_its_own_link(): void
    {
        $html = $this->page('tp-jt_alone');

        $this->assertStringContainsString('card alone body', $html);
        $this->assertStringNotContainsString('card one body', $html);
    }
}
