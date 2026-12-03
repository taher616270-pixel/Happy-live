<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Controllers\NotificationSettingsController;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The two Pusher secrets of the third-party settings are the panel's secret boxes (x-panel.secret-input): drawn with no value, saying whether one is
 * saved, and the form the browser posts from them - the boxes empty, the way the page drew them - leaves the stored secrets as they are.
 */
final class PusherSecretBoxesTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;

    private const KEYS = ['pusher_secret', 'pusher_encryption_master_key'];

    protected function setUp(): void
    {
        parent::setUp();
        View::share('errors', new ViewErrorBag());
        $this->logInPanelAdministrator();
    }

    private function store(string $key, string $value): void
    {
        \App\Helpers\Common::withGuardedKeyWrite(fn () => (new SettingsService())->set($key, $value));
        SettingsService::forgetSettingCaches($key);
    }

    private function tab(): string
    {
        $this->app->instance('request', Request::create('/admin/third-party-settings', 'GET', ['svc' => 'tpPusher']));

        return view('admin.settings.third_party', NotificationSettingsController::cardData())->render();
    }

    /** @return array<string, string> what a browser would post from the page: every input at the value it was drawn with */
    private function posted(string $html): array
    {
        $payload = [];
        preg_match_all('#<input\b[^>]*>#', $html, $inputs);
        foreach ($inputs[0] as $tag) {
            if (preg_match('#\sname="(pusher_[a-z_]+)"#', $tag, $name)) {
                $payload[$name[1]] = preg_match('#\svalue="([^"]*)"#', $tag, $value) ? html_entity_decode($value[1]) : '';
            }
        }

        return $payload;
    }

    public function test_both_secrets_are_secret_boxes_that_say_saved_and_never_print_the_value(): void
    {
        $this->store('pusher_secret', 'S3CRET-PUSHER-9');
        $this->store('pusher_encryption_master_key', base64_encode(str_repeat('m', 32)));
        $html = $this->tab();

        foreach (self::KEYS as $key) {
            $this->assertMatchesRegularExpression('#<input type="password" id="' . $key . '" name="' . $key . '" autocomplete="new-password" class="pnl-input"[^>]*placeholder="' . preg_quote(__('admin.secret_saved'), '#') . '" value="">#', $html, "{$key} is a secret box that says a secret is saved");
        }
        $this->assertStringNotContainsString('S3CRET-PUSHER-9', $html);
        $this->assertStringNotContainsString(base64_encode(str_repeat('m', 32)), $html);
        $this->assertMatchesRegularExpression('#<div class="pnl-copyfield">\s*<input type="password" id="pusher_encryption_master_key".*?data-generate-key="32"#s', $html, 'the Generate button sits in the box row');
    }

    public function test_with_nothing_saved_the_boxes_ask_for_the_value(): void
    {
        $this->store('pusher_secret', '');
        $this->store('pusher_encryption_master_key', '');
        $html = $this->tab();

        foreach (self::KEYS as $key) {
            $this->assertMatchesRegularExpression('#id="' . $key . '"[^>]*placeholder="' . preg_quote(__('admin.secret_enter'), '#') . '"#', $html);
        }
    }

    public function test_saving_the_page_as_drawn_keeps_both_stored_secrets(): void
    {
        $key = base64_encode(str_repeat('m', 32));
        $this->store('pusher_secret', 'S3CRET-PUSHER-9');
        $this->store('pusher_encryption_master_key', $key);

        $payload = $this->posted($this->tab());
        $this->assertSame('', $payload['pusher_secret'], 'the box was drawn empty');
        $this->assertSame('', $payload['pusher_encryption_master_key']);

        $request = Request::create('/admin/update-third-party-settings', 'POST', $payload + ['pusher_cluster' => 'mt1', 'redirect_to' => admin_url('third-party-settings') . '?svc=tpPusher']);
        $this->app->instance('request', $request);
        app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);

        $this->assertSame('S3CRET-PUSHER-9', SettingsService::getSettingValue('pusher_secret'));
        $this->assertSame($key, SettingsService::getSettingValue('pusher_encryption_master_key'));
    }
}
