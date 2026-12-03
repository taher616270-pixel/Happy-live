<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Tests\Feature;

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
 * Every sign-in method's Third Party card (Google, Apple, Huawei, Facebook, TikTok, X, Snapchat and the phone providers) names the `login` group,
 * so the Third Party page draws them as ONE tab with a section each, and an old link to one card opens that tab.
 */
final class LoginCardsAreOneTabTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    private const LOGIN_CARDS = ['google_login', 'apple_login', 'huawei_login', 'login_facebook', 'login_tiktok', 'login_x', 'login_snapchat', 'phone_firebase', 'phone_twilio', 'phone_whatsapp'];

    /** @return list<string> the sign-in cards of the add-ons installed here */
    private function installed(): array
    {
        return array_values(array_filter(self::LOGIN_CARDS, fn (string $key): bool => PanelSlots::get('settings.third_party', $key) !== null));
    }

    private function page(string $svc, ?string $card = null): string
    {
        View::share('errors', new ViewErrorBag());
        $this->logInPanelAdministrator();
        $this->app->instance('request', Request::create('/admin/third-party-settings', 'GET', array_filter(['svc' => $svc, 'card' => $card])));

        return view('admin.settings.third_party', NotificationSettingsController::cardData())->render();
    }

    /** the first form field the card draws (its own, not the token) */
    private function fieldOf(string $key): string
    {
        $html = view(PanelSlots::get('settings.third_party', $key)['view'])->render();
        preg_match_all('/name="([a-z][a-z0-9_]*)"/', $html, $m);
        $this->assertNotEmpty($m[1], "{$key} draws a field");

        return $m[1][0];
    }

    public function test_every_installed_login_card_names_the_login_group(): void
    {
        $this->assertNotEmpty($this->installed());
        foreach ($this->installed() as $key) {
            $this->assertSame('login', PanelSlots::get('settings.third_party', $key)['group'] ?? null, $key);
        }
        $this->assertSame('Login', PanelSlots::get('settings.third_party_group', 'login')['label']);
    }

    public function test_the_login_cards_are_one_tab_with_a_pill_each(): void
    {
        $html = $this->page('tp-group-login');

        $this->assertSame(1, substr_count($html, 'svc=tp-group-login"'), 'one tab for all the login methods');
        foreach ($this->installed() as $key) {
            $this->assertStringContainsString('svc=tp-group-login&amp;card=' . $key . '"', $html, "{$key} is a pill of the tab");
            $this->assertStringNotContainsString('svc=tp-' . $key . '" role="tab"', $html, "{$key} has no tab of its own");
        }
    }

    public function test_each_pill_opens_its_own_card_alone(): void
    {
        $fields = [];
        foreach ($this->installed() as $key) {
            $fields[$key] = $this->fieldOf($key);
        }
        foreach ($fields as $key => $field) {
            $html = $this->page('tp-group-login', $key);
            $this->assertStringContainsString('name="' . $field . '"', $html, "{$key} shows its field");
            foreach ($fields as $other => $otherField) {
                if ($otherField !== $field) {
                    $this->assertStringNotContainsString('name="' . $otherField . '"', $html, "{$key} is alone: {$other} is not on the page");
                }
            }
        }
    }

    public function test_an_old_link_to_one_card_opens_the_login_tab_on_that_card(): void
    {
        $html = $this->page('tp-google_login');

        $this->assertMatchesRegularExpression('#aria-selected="true" class="pnl-tab is-active"><i class="fas fa-right-to-bracket"></i><span>Login</span>#', $html);
        $this->assertStringContainsString('name="google_client_id"', $html);
    }
}
