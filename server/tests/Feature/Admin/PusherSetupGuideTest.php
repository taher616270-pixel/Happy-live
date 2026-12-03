<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Admin\Controllers\NotificationSettingsController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\LogsInPanelAdministrator;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Concerns\WithoutFeatureSlots;
use Tests\TestCase;

/**
 * Third Party > Pusher explains itself to the developer who bought the code: the steps, the App Settings to set at Pusher and why,
 * the encryption master key (made here, not by Pusher), and a test of the connection.
 */
final class PusherSetupGuideTest extends TestCase
{
    use DatabaseTransactions;
    use LogsInPanelAdministrator;
    use ProvisionsAdminRbac;
    use WithoutFeatureSlots;

    protected function setUp(): void
    {
        parent::setUp();
        // the base's rows only: a feature open on the test runner (Chat adds two) is not the base
        $this->withoutFeatureSlots(\App\Support\PusherSetup::REQUIREMENTS);
        View::share('errors', new ViewErrorBag());
        $this->logInPanelAdministrator();
    }

    private function tab(): string
    {
        $this->app->instance('request', Request::create('/admin/third-party-settings', 'GET', ['svc' => 'tpPusher']));

        return view('admin.settings.third_party', NotificationSettingsController::cardData())->render();
    }

    /** @return array<string,string> */
    private function lang(string $lang): array
    {
        return (array) json_decode((string) file_get_contents(resource_path("lang/{$lang}.json")), true);
    }

    public function test_the_tab_opens_with_the_steps_to_follow_before_the_boxes(): void
    {
        $html = $this->tab();

        $this->assertStringContainsString('class="pnl-steps pnl-steps--stacked"', $html);
        $this->assertStringContainsString('Create a Pusher account and an app', $html);
        $this->assertStringContainsString('choose the cluster closest to your users', $html);
        $this->assertStringContainsString('App ID, Key, Secret and Cluster', $html);
        $this->assertStringContainsString('href="https://dashboard.pusher.com"', $html);
        $this->assertLessThan(strpos($html, 'name="pusher_app_id"'), strpos($html, 'pnl-steps--stacked'), 'the steps come before the boxes');
        $this->assertStringNotContainsString('is-current', substr($html, (int) strpos($html, 'pnl-steps--stacked'), 1500), 'none of the steps is "under way"');
    }

    public function test_the_steps_are_translated_and_keep_the_pusher_words_in_english(): void
    {
        $ar = $this->lang('ar');
        foreach (['Create a Pusher account and an app', 'Sign up at pusher.com, create an app of type Channels and choose the cluster closest to your users.', 'From App Keys at Pusher copy App ID, Key, Secret and Cluster into the boxes below, then save.'] as $text) {
            $this->assertNotSame($text, $ar[$text] ?? $text, "{$text} has an Arabic text");
        }
        $this->assertStringContainsString('Pusher', $ar['Create a Pusher account and an app']);
        $this->assertStringContainsString('App ID', $ar['From App Keys at Pusher copy App ID, Key, Secret and Cluster into the boxes below, then save.']);
        $this->assertStringContainsString('Secret', $ar['From App Keys at Pusher copy App ID, Key, Secret and Cluster into the boxes below, then save.']);
    }

    public function test_the_app_settings_table_lists_what_the_base_needs_and_says_why(): void
    {
        $html = $this->tab();

        $this->assertStringContainsString('Set the App Settings', $html);
        $this->assertSame(
            [['Force TLS', 'Turn on'], ['Enable subscription counting', 'Leave off'], ['Enable authorized connections', 'Leave off']],
            $this->rows($html),
        );
        $this->assertStringContainsString('Every connection to Pusher is encrypted.', $html);
        $this->assertStringNotContainsString('Enable client events', $html, 'without a feature that needs it the base lists no row of it');
        $this->assertStringNotContainsString('Enable watchlist events', $html);
    }

    /** @return list<array{string,string}> the setting names and what they are set to, as the table prints them */
    private function rows(string $html): array
    {
        preg_match_all('#<b dir="ltr">([^<]+)</b></td>\s*<td[^>]*><span class="pnl-badge[^"]*">([^<]+)</span>#', $html, $m, PREG_SET_ORDER);

        return array_map(static fn (array $r): array => [$r[1], $r[2]], $m);
    }

    public function test_a_feature_adds_its_own_row_and_without_it_there_is_none(): void
    {
        \App\Admin\Support\PanelSlots::register(\App\Support\PusherSetup::REQUIREMENTS, 'qa-chat', 'qa-feature', [
            'setting' => 'Enable client events', 'why' => 'Chat sends typing signals straight between the phones.', 'order' => 10,
        ]);
        \App\Admin\Support\PanelSlots::register(\App\Support\PusherSetup::REQUIREMENTS, 'qa-off', 'qa-feature', [
            'setting' => 'Enable hidden thing', 'why' => 'never shown', 'visible' => fn () => false,
        ]);
        \App\Admin\Support\PanelSlots::register(\App\Support\PusherSetup::REQUIREMENTS, 'qa-last', 'qa-feature', [
            'setting' => 'Enable something to leave off', 'why' => 'Not needed.', 'enable' => false, 'order' => 500,
        ]);
        try {
            $rows = $this->rows($this->tab());

            $this->assertSame(
                ['Force TLS', 'Enable subscription counting', 'Enable authorized connections', 'Enable client events', 'Enable something to leave off'],
                array_column($rows, 0),
                'the base first, then the features in their order; a row whose visible() says no is not drawn',
            );
            $this->assertSame('Turn on', $rows[3][1]);
            $this->assertSame('Leave off', $rows[4][1]);
        } finally {
            foreach (['qa-chat', 'qa-off', 'qa-last'] as $key) {
                \App\Admin\Support\PanelSlots::forget(\App\Support\PusherSetup::REQUIREMENTS, $key);
            }
        }
        $this->assertCount(3, $this->rows($this->tab()));
    }

    public function test_the_why_of_each_base_row_is_translated(): void
    {
        $ar = $this->lang('ar');
        foreach (array_column(\App\Support\PusherSetup::requirements(), 'why') as $why) {
            $this->assertNotSame($why, $ar[$why] ?? $why, "{$why} has an Arabic text");
        }
        foreach (['Turn on', 'Leave off', 'Why', 'Setting at Pusher', 'Set it to'] as $word) {
            $this->assertNotSame($word, $ar[$word] ?? $word);
        }
    }

    private function store(string $key, string $value): void
    {
        \App\Helpers\Common::withGuardedKeyWrite(fn () => (new \App\Services\SettingsService())->set($key, $value));
        \App\Services\SettingsService::forgetSettingCaches($key);
    }

    public function test_the_master_key_says_it_is_made_here_and_has_a_generate_button(): void
    {
        $this->store('pusher_encryption_master_key', '');
        $html = $this->tab();

        $this->assertStringContainsString('You make this value yourself, Pusher does not give it', $html);
        $this->assertMatchesRegularExpression('#<button [^>]*data-generate-key="32"[^>]*data-into="pusher_encryption_master_key"#', $html);
        $this->assertStringContainsString('data-done="A new key is in the box. Save to use it."', $html);
        $this->assertStringNotContainsString('data-warn=', $html, 'nothing is saved yet, so nothing to warn about');
        $this->assertStringNotContainsString('Base64 of 32 random bytes, for the end-to-end', $html, 'the old one-line hint is gone');
        $this->assertSame('توليد', $this->lang('ar')['Generate']);
    }

    public function test_with_a_key_already_saved_the_button_warns_that_a_new_one_breaks_the_messages_on_their_way(): void
    {
        $this->store('pusher_encryption_master_key', base64_encode(str_repeat('k', 32)));
        $html = $this->tab();

        $this->assertStringContainsString('data-warn="A key is already saved. A new one makes the encrypted messages still on their way unreadable. Generate a new key anyway?"', $html);
        $this->assertStringNotContainsString(base64_encode(str_repeat('k', 32)), $html, 'the saved key is never printed');
        $warn = 'A key is already saved. A new one makes the encrypted messages still on their way unreadable. Generate a new key anyway?';
        $this->assertNotSame($warn, $this->lang('ar')[$warn] ?? $warn);
    }

    public function test_the_button_makes_32_random_bytes_in_base64_and_asks_first_when_a_key_is_saved(): void
    {
        $node = trim((string) @shell_exec(PHP_OS_FAMILY === 'Windows' ? 'where node 2>NUL' : 'command -v node'));
        if ($node === '') {
            $this->markTestSkipped('needs node to run the panel script');
        }
        preg_match('#/\* ---- Make a secret value.*?\}\)\(\);#s', (string) file_get_contents(public_path('js/panel-kit.js')), $block);
        $this->assertNotEmpty($block, 'the script has the generate block');
        $script = tempnam(sys_get_temp_dir(), 'gen') . '.js';
        file_put_contents($script, <<<'JS'
const attrs = {warn: process.argv[2] === 'warn'};
const box = {value: '', dispatchEvent() {}};
const button = {getAttribute: (n) => ({'data-generate-key': '32', 'data-into': 'k', 'data-done': 'done', 'data-warn': attrs.warn ? 'sure?' : null})[n] ?? null};
let click, asked = 0, toasts = [];
global.document = {addEventListener: (t, f) => { click = f; }, getElementById: () => box};
global.window = global; global.Event = class {};
if (!global.crypto) { global.crypto = require('node:crypto').webcrypto; } // node 18 has no global crypto (a browser always does)
global.adminToast = (o) => toasts.push(o.message);
global.adminConfirm = (o) => { asked++; return Promise.resolve(true); };
JS . $block[0] . <<<'JS'

click({target: {closest: () => button}});
setTimeout(() => console.log(JSON.stringify({value: box.value, asked, toasts})), 20);
JS);
        try {
            foreach (['plain', 'warn'] as $mode) {
                $out = json_decode((string) shell_exec('node ' . escapeshellarg($script) . ' ' . $mode), true);
                $this->assertTrue(\App\Services\RealtimeGate::validMasterKey($out['value']), "{$mode}: the box holds base64 of exactly 32 bytes");
                $this->assertSame($mode === 'warn' ? 1 : 0, $out['asked'], "{$mode}: asks only when a key is saved");
                $this->assertSame(['done'], $out['toasts']);
            }
        } finally {
            @unlink($script);
        }
    }

    private function pusherThatAnswers(?int $failWith): \Pusher\Pusher
    {
        $client = \Mockery::mock(\Pusher\Pusher::class);
        $call = $client->shouldReceive('getChannels')->once();
        $failWith === null ? $call->andReturn((object) ['channels' => []]) : $call->andThrow(new \Pusher\ApiErrorException('{"secret":"S3CRET-PUSHER"} from Pusher', $failWith));

        return $client;
    }

    private function outcome(?\Pusher\Pusher $client): array
    {
        \App\Services\RealtimeGate::useClient($client);
        try {
            return \App\Support\PusherSetup::test();
        } finally {
            \App\Services\RealtimeGate::useClient(null);
            \Mockery::close();
        }
    }

    public function test_the_connection_test_tells_each_outcome_in_a_sentence_and_never_repeats_what_pusher_said(): void
    {
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            $this->store($row, '');
        }
        config(['broadcasting.connections.pusher.key' => '', 'broadcasting.connections.pusher.secret' => '', 'broadcasting.connections.pusher.app_id' => '', 'broadcasting.connections.pusher.cluster' => '']);

        $this->assertSame(['ok' => false, 'message' => 'Fill in App ID, Key, Secret and Cluster, save them, then test the connection.'], $this->outcome(null));
        $this->assertSame(['ok' => true, 'message' => 'Pusher answered: the App ID, Key, Secret and Cluster work.'], $this->outcome($this->pusherThatAnswers(null)));
        foreach ([401, 403, 404] as $code) {
            $refused = $this->outcome($this->pusherThatAnswers($code));
            $this->assertFalse($refused['ok']);
            $this->assertStringStartsWith('Pusher refused these keys.', $refused['message'], (string) $code);
        }
        $this->assertStringStartsWith('Could not reach Pusher.', $this->outcome($this->pusherThatAnswers(0))['message']);
        $this->assertSame('Pusher answered with an error. Try again in a moment.', $this->outcome($this->pusherThatAnswers(500))['message']);
        foreach ([0, 401, 500] as $code) {
            $this->assertStringNotContainsString('S3CRET-PUSHER', $this->outcome($this->pusherThatAnswers($code))['message']);
        }

        $ar = $this->lang('ar');
        foreach (['Pusher refused these keys. Compare App ID, Key and Secret with App Keys at Pusher, and check that the Cluster is the one of your app.', 'Could not reach Pusher. Check the Cluster and that this server can reach the internet.', 'Pusher answered: the App ID, Key, Secret and Cluster work.', 'Fill in App ID, Key, Secret and Cluster, save them, then test the connection.'] as $text) {
            $this->assertNotSame($text, $ar[$text] ?? $text);
        }
    }

    public function test_the_test_button_posts_to_the_panel_route_that_is_throttled_and_flashes_the_answer(): void
    {
        $this->assertStringContainsString('action="' . admin_url('pusher-settings/test') . '"', $this->tab());

        \App\Services\RealtimeGate::useClient($this->pusherThatAnswers(null));
        try {
            $response = $this->post(admin_url('pusher-settings/test'));
            $response->assertRedirect(admin_url('third-party-settings') . '?svc=tpPusher');
            $this->assertSame('Pusher answered: the App ID, Key, Secret and Cluster work.', session('success')->get('message')[0] ?? null);
        } finally {
            \App\Services\RealtimeGate::useClient(null);
            \Mockery::close();
        }

        $codes = [];
        for ($i = 0; $i < 6; $i++) {
            $codes[] = $this->post(admin_url('pusher-settings/test'))->getStatusCode();
        }
        $this->assertNotContains(429, array_slice($codes, 0, 4), json_encode($codes));
        $this->assertSame(429, $codes[5], 'the sixth test in a minute is refused: ' . json_encode($codes));
    }

    public function test_a_feature_that_needs_pusher_is_named_while_the_keys_are_incomplete(): void
    {
        $root = sys_get_temp_dir() . '/pusher-waiting-' . bin2hex(random_bytes(4));
        mkdir($root . '/Modules/Demo', 0777, true);
        file_put_contents($root . '/Modules/Demo/feature.json', json_encode([
            'contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.0', 'name' => 'Demo Chat', 'requires_services' => ['pusher'],
        ]));
        file_put_contents($root . '/modules_statuses.json', json_encode(['Demo' => true]));
        config(['broadcasting.connections.pusher.key' => '', 'broadcasting.connections.pusher.secret' => '', 'broadcasting.connections.pusher.app_id' => '', 'broadcasting.connections.pusher.cluster' => '']);
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            $this->store($row, '');
        }
        $registry = new \App\Features\FeatureRegistry($root . '/Modules', $root . '/modules_statuses.json', null, [], \App\Features\FirstPartyCatalogue::none());
        try {
            $this->assertSame(['Demo Chat'], \App\Support\ExternalServices::waiting('pusher', $registry));
            $this->assertSame([], \App\Support\ExternalServices::waiting('unknown', $registry));

            $html = view('admin.settings.pusher', ['settings' => [], 'waiting' => ['Demo Chat', 'Voice']])->render();
            $this->assertStringContainsString('pnl-alert pnl-alert--warning', $html);
            $this->assertStringContainsString('These features need Pusher, and its keys are not complete yet: Demo Chat, Voice.', $html);
            $this->assertStringNotContainsString('pnl-alert--warning', view('admin.settings.pusher', ['settings' => [], 'waiting' => []])->render(), 'nothing waits: no notice');

            foreach (['pusher_app_id' => '1', 'pusher_key' => 'k', 'pusher_secret' => 's', 'pusher_cluster' => 'eu'] as $row => $value) {
                $this->store($row, $value);
            }
            $this->assertSame([], \App\Support\ExternalServices::waiting('pusher', $registry), 'with the keys complete nothing is waiting');
        } finally {
            @unlink($root . '/Modules/Demo/feature.json');
            @rmdir($root . '/Modules/Demo');
            @rmdir($root . '/Modules');
            @unlink($root . '/modules_statuses.json');
            @rmdir($root);
        }
    }

    public function test_an_account_without_the_permission_to_edit_the_settings_cannot_run_the_test(): void
    {
        $adminId = \Illuminate\Support\Facades\DB::table('admin_users')->insertGetId([
            'email' => 'qa-viewer-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-Viewer',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('qa-pusher-viewer');
        \Illuminate\Support\Facades\DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        \Encore\Admin\Facades\Admin::guard()->login(\App\Models\Admin::find($adminId));

        $client = \Mockery::mock(\Pusher\Pusher::class);
        $client->shouldReceive('getChannels')->never();
        \App\Services\RealtimeGate::useClient($client);
        try {
            $this->withHeader('X-Requested-With', 'XMLHttpRequest')->post(admin_url('pusher-settings/test'))->assertForbidden();

            // the controller's own check, without the route middleware in front of it
            $request = \Illuminate\Http\Request::create(admin_url('pusher-settings/test'), 'POST', [], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);
            $this->app->instance('request', $request);
            try {
                app(\App\Admin\Controllers\PusherSettingsController::class)->test();
                $this->fail('an account that cannot edit the settings ran the test');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        } finally {
            \App\Services\RealtimeGate::useClient(null);
            \Mockery::close();
        }
    }

    /** @return list<array{string}> */
    public static function hostileClusters(): array
    {
        return [['x@127.0.0.1:9#'], ['127.0.0.1:9'], ['eu/../x'], ['eu.evil.test'], ['EU'], ['e'], [str_repeat('a', 21)], ['eu#'], ['a b']];
    }

    /** @dataProvider hostileClusters */
    public function test_a_cluster_that_is_not_a_plain_name_is_refused_at_save_and_nothing_is_written(string $cluster): void
    {
        $this->store('pusher_cluster', 'eu');
        $keyBefore = \App\Services\SettingsService::getSettingValue('pusher_key'); // null on a bare database, '' where the seeder planted the row
        $request = Request::create('/admin/update-third-party-settings', 'POST', ['pusher_app_id' => '1', 'pusher_key' => 'k', 'pusher_cluster' => $cluster, 'redirect_to' => admin_url('third-party-settings') . '?svc=tpPusher']);
        $this->app->instance('request', $request);
        app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);

        $this->assertSame('eu', \App\Services\SettingsService::getSettingValue('pusher_cluster'), 'the saved cluster is untouched');
        $this->assertSame($keyBefore, \App\Services\SettingsService::getSettingValue('pusher_key'), 'a refused submit is refused whole');
        $this->assertStringStartsWith('The cluster must be a short name', (string) (session('error')?->get('message')[0] ?? ''));
    }

    public function test_plain_cluster_names_are_saved(): void
    {
        foreach (['eu', 'mt1', 'ap-southeast-1', 'us3'] as $cluster) {
            $request = Request::create('/admin/update-third-party-settings', 'POST', ['pusher_cluster' => $cluster, 'redirect_to' => admin_url('third-party-settings') . '?svc=tpPusher']);
            $this->app->instance('request', $request);
            app(\App\Http\Controllers\Api\V1\ConfigController::class)->updateThirdPartySettings($request);
            $this->assertSame($cluster, \App\Services\SettingsService::getSettingValue('pusher_cluster'));
        }
        $this->assertNotSame('The cluster must be a short name of lower-case letters, digits and hyphens, like eu or mt1. Nothing was saved.', $this->lang('ar')['The cluster must be a short name of lower-case letters, digits and hyphens, like eu or mt1. Nothing was saved.']);
    }

    /** @dataProvider hostileClusters */
    public function test_a_cluster_saved_before_the_check_is_not_set_up_and_no_request_is_made(string $cluster): void
    {
        foreach (['pusher_app_id' => '1', 'pusher_key' => 'k', 'pusher_secret' => 's'] as $row => $value) {
            $this->store($row, $value);
        }
        $this->store('pusher_cluster', $cluster);
        config(['broadcasting.connections.pusher.cluster' => '']);

        $this->assertFalse(\App\Services\RealtimeGate::configured());
        $this->assertNull(\App\Services\RealtimeGate::client());
        $this->assertSame(['pusher_key' => '', 'pusher_cluster' => '', 'realtime_enabled' => false], \App\Services\RealtimeGate::publicConfig());
        $this->assertFalse(\App\Support\ExternalServices::available('pusher'));
        $this->assertSame('Fill in App ID, Key, Secret and Cluster, save them, then test the connection.', \App\Support\PusherSetup::test()['message']);
    }

    public function test_a_hostile_cluster_in_the_env_is_not_used_either(): void
    {
        foreach (['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'] as $row) {
            $this->store($row, '');
        }
        config(['broadcasting.connections.pusher.key' => 'k', 'broadcasting.connections.pusher.secret' => 's', 'broadcasting.connections.pusher.app_id' => '1', 'broadcasting.connections.pusher.cluster' => 'x@127.0.0.1:9#']);

        $this->assertNull(\App\Services\RealtimeGate::client());
    }
}
