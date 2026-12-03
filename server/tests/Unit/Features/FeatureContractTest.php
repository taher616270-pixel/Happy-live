<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureContract;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use PHPUnit\Framework\TestCase;

/**
 * The feature contract (docs/FEATURE-CONTRACT.md): every REQUIRED item has a test that builds the broken module and pins the
 * finding (file and line included), the clean module passes, and the gate refuses a broken one - the base alone is untouched.
 */
final class FeatureContractTest extends TestCase
{
    private string $modules;

    protected function setUp(): void
    {
        $this->modules = sys_get_temp_dir() . '/FeatureContract' . bin2hex(random_bytes(5));
        mkdir($this->modules, 0777, true);
    }

    protected function tearDown(): void
    {
        $this->rm($this->modules);
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    /** a module `Demo` (slug demo) that satisfies every required item */
    private function module(array $slots = [], array $files = [], array $manifest = []): string
    {
        $dir = $this->modules . '/Demo';
        $m = array_replace([
            'contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description'],
            'app_switch' => 'demo', 'slots' => $slots,
        ], $manifest);
        $files += [
            'feature.json' => json_encode($m, JSON_PRETTY_PRINT),
            'module.json' => json_encode(['name' => 'Demo', 'alias' => 'demo']),
            'FEATURE.md' => '# demo', 'CHANGELOG.md' => '# changelog',
            'Resources/lang/en/feature.php' => "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n",
            'Resources/lang/en/api.php' => "<?php\nreturn ['hello' => 'Hello'];\n",
            'Resources/lang/ar/feature.php' => "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n",
            'Tests/Feature/DemoTest.php' => "<?php\nclass DemoTest { public function test_it_works() {} }\n",
        ];
        foreach ($files as $rel => $body) {
            @mkdir(dirname($dir . '/' . $rel), 0777, true);
            file_put_contents($dir . '/' . $rel, $body);
        }

        return $dir;
    }

    private function inspect(): array
    {
        return (new FeatureContract($this->modules, $this->modules))->inspect('Demo');
    }

    private function gaps(string $item): array
    {
        return $this->inspect()['items'][$item]['findings'];
    }

    public function test_a_clean_module_has_no_required_gap(): void
    {
        $this->module(['routes' => ['api' => ['file' => 'Routes/api.php']]], ['Routes/api.php' => '<?php']);
        $this->assertSame([], (new FeatureContract($this->modules, $this->modules))->violations('Demo'));
        $this->assertSame('ok', $this->inspect()['items']['switch']['status']);
        $this->assertSame('na', $this->inspect()['items']['notifications']['status']);
    }

    public function test_api_routes_without_an_app_switch_are_refused(): void
    {
        $this->module(['routes' => ['api' => ['file' => 'Routes/api.php']]], ['Routes/api.php' => '<?php'], ['app_switch' => null]);
        $g = $this->gaps('switch');
        $this->assertCount(1, $g);
        $this->assertSame('Modules/Demo/feature.json', $g[0]['file']);
        $this->assertGreaterThan(0, $g[0]['line']);
    }

    public function test_a_notification_with_no_template_is_found_at_its_line(): void
    {
        $this->module([], ['Services/Sender.php' => "<?php\n\nuse App\\Services\\Notifications\\Notifier;\n\nNotifier::send('demo.ghost_event', 1);\n"]);
        $g = $this->gaps('notifications');
        $this->assertCount(1, $g);
        $this->assertSame('Modules/Demo/Services/Sender.php', $g[0]['file']);
        $this->assertSame(5, $g[0]['line']);
        $this->assertStringContainsString('demo.ghost_event', $g[0]['message']);
    }

    public function test_a_declared_template_clears_the_notification(): void
    {
        $this->module(
            ['notification_types' => [['key' => 'demo.hello', 'audience' => 'user', 'channels' => ['push'], 'texts' => ['en' => ['title' => 't', 'body' => 'b']]]]],
            ['Services/Sender.php' => "<?php\nNotifier::send('demo.hello', 1);\n"],
        );
        $this->assertSame([], $this->gaps('notifications'));
        $this->assertCount(1, $this->gaps('notifications_ar'), 'no Arabic text is an optional gap');
    }

    public function test_a_push_type_nobody_registers_is_found_and_a_provider_constant_clears_it(): void
    {
        $src = "<?php\nclass S { const T = 'demo.type';\n public function go() { Notify::feature('demo', self::T)->to([1])->send([]); } }\n";
        $this->module([], ['Services/S.php' => $src]);
        $this->assertCount(1, $this->gaps('notifications'));
        $this->module([], ['Services/S.php' => $src, 'Providers/P.php' => "<?php\nNotificationTypes::register(S::T, 'k', 'demo');\n"]);
        $this->assertSame([], $this->gaps('notifications'));
    }

    public function test_a_translation_key_with_no_english_text_is_found_and_a_runtime_built_key_is_not(): void
    {
        $this->module([], ['Http/C.php' => "<?php\n\$a = __('demo::api.hello');\n\$b = __('demo::api.missing');\n\$c = __('demo::api.type_' . \$x);\n"]);
        $g = $this->gaps('translations');
        $this->assertCount(1, $g);
        $this->assertSame(3, $g[0]['line']);
        $this->assertStringContainsString('demo::api.missing', $g[0]['message']);
    }

    public function test_a_menu_entry_with_no_declared_permission_is_found(): void
    {
        $this->module(['panel_menu' => [['title' => 'Demo', 'children' => [
            ['title' => 'A', 'uri' => 'demo-a', 'permission' => 'browse-demo'],
            ['title' => 'B', 'uri' => 'demo-b'],
        ]]], 'panel_permissions' => [['key' => 'browse-demo', 'legacy' => true]]]);
        $g = $this->gaps('permissions');
        $this->assertCount(1, $g);
        $this->assertStringContainsString('demo-b', $g[0]['message']);
        $this->module(['panel_menu' => [['title' => 'Demo', 'children' => [['title' => 'A', 'uri' => 'demo-a', 'permission' => 'browse-undeclared']]]]]);
        $this->assertCount(1, $this->gaps('permissions'));
    }

    public function test_a_platform_only_menu_entry_needs_no_declared_permission(): void
    {
        $this->module(['panel_menu' => [['title' => 'Demo', 'children' => [
            ['title' => 'A', 'uri' => 'demo-a', 'platform_only' => true],
        ]]]]);
        $this->assertSame([], $this->gaps('permissions'), 'the sidebar shows it to the platform administrator only: no permission to declare');

        $this->module(['panel_menu' => [['title' => 'Demo', 'children' => [
            ['title' => 'A', 'uri' => 'demo-a', 'platform_only' => false],
        ]]]]);
        $this->assertCount(1, $this->gaps('permissions'), 'false is no platform_only: the entry still needs its permission');

        $this->module(['panel_menu' => [['title' => 'Demo', 'children' => [
            ['title' => 'A', 'uri' => 'demo-a', 'permission' => 'browse-undeclared', 'platform_only' => true],
        ]]]]);
        $this->assertCount(1, $this->gaps('permissions'), 'a permission it does name is still checked');

        $this->module(['panel_menu' => [['title' => 'Demo', 'children' => [
            ['title' => 'A', 'uri' => 'demo-a', 'platform_only' => 'yes'],
        ]]]]);
        $messages = implode(' | ', array_column($this->gaps('permissions'), 'message'));
        $this->assertStringContainsString('platform_only that is not true or false', $messages);
        $this->assertStringContainsString('has no permission', $messages, 'only the boolean true opens the exception');
    }

    public function test_a_screen_whose_controller_checks_nothing_is_only_reported(): void
    {
        $screen = fn (string $ctl) => ['panel_screens' => [['id' => 'demo', 'path' => 'demo', 'scope' => 'global', 'controller' => 'Modules\\Demo\\Http\\' . $ctl]]];
        $has = fn () => array_filter($this->gaps('menu'), fn ($g) => str_contains($g['message'], 'no permission of its own'));
        $this->module($screen('Open'), ['Http/Open.php' => "<?php
class Open { function index() { return 1; } }
"]);
        $this->assertCount(1, $has());
        $this->assertSame([], $this->gaps('permissions'), 'a file read cannot prove a screen ungated (admin.rbac may gate it by route): optional');
        $this->module($screen('Guarded'), ['Http/Guarded.php' => "<?php
class Guarded { public \$permission_name = 'browse-demo'; }
"]);
        $this->assertCount(0, $has());
    }

    public function test_only_a_real_file_upload_raises_the_uploads_gap_not_a_service_store_call(): void
    {
        $notUpload = "<?php\nclass C { public function a() { return \$this->taskService->store(\$data); }\n public function b() { return Storage::exists('x'); } }\n";
        $this->module([], ['Http/Controllers/C.php' => $notUpload]);
        $this->assertCount(0, $this->gaps('uploads'));

        foreach ([
            "\$request->file('x')->store('p');",
            "\$f = \$r->file('x'); \$f->storeAs('p', 'n');",
            "request()->file('x')->move(\$dir);",
            "Storage::disk('public')->putFileAs('p', \$f, 'n');",
            "Storage::put('p', \$bytes);",
            "function up(UploadedFile \$f) { \$f->move('d'); }",
        ] as $i => $code) {
            $this->module([], ['Http/Controllers/C.php' => "<?php\nclass C { public function a(\$request, \$r) { {$code} } }\n"]);
            $g = $this->gaps('uploads');
            $this->assertCount(1, $g, "case {$i}: {$code}");
            $this->assertSame('Modules/Demo/Http/Controllers/C.php', $g[0]['file']);
        }
    }

    public function test_a_created_table_the_feature_does_not_list_is_found_but_a_table_in_down_is_not(): void
    {
        $mig = "<?php\nreturn new class {\n public function up() {\n  Schema::create('demo_rows', function () {});\n  Schema::create('demo_other', function () {});\n }\n public function down() {\n  Schema::create('demo_back', function () {});\n }\n};\n";
        $this->module(['data' => ['tables' => ['demo_rows']]], ['Database/Migrations/2026_01_01_000000_create.php' => $mig]);
        $g = $this->gaps('tables');
        $this->assertCount(1, $g);
        $this->assertStringContainsString('demo_other', $g[0]['message']);
        $this->assertSame('Modules/Demo/Database/Migrations/2026_01_01_000000_create.php', $g[0]['file']);
    }

    public function test_a_screen_controller_or_scheduled_command_with_no_file_is_found(): void
    {
        $this->module([
            'panel_screens' => [['id' => 'demo', 'path' => 'demo', 'scope' => 'global', 'controller' => 'Modules\\Demo\\Http\\Nope']],
            'schedules' => [['command' => 'demo:ghost', 'cron' => '* * * * *']],
        ]);
        $this->assertCount(2, $this->gaps('files'));
    }

    public function test_a_screen_that_does_not_use_the_kit_is_found_at_its_line(): void
    {
        $this->module([], ['Resources/views/page.blade.php' => "<div>\n<span style=\"color:red\">x</span>\n</div>\n"]);
        $g = $this->gaps('ui_kit');
        $this->assertNotSame([], $g);
        $this->assertSame('Modules/Demo/Resources/views/page.blade.php', $g[0]['file']);
        $this->assertSame(2, $g[0]['line']);
    }

    public function test_the_gate_refuses_a_broken_module_and_names_the_gap(): void
    {
        $dir = $this->module([], ['Services/Sender.php' => "<?php\nNotifier::send('demo.ghost_event', 1);\n"]);
        $manifest = json_decode((string) file_get_contents($dir . '/feature.json'), true);
        $codes = array_column((new FeatureValidator($dir, FirstPartyCatalogue::none()))->validate($manifest), 'code');
        $this->assertContains('contract_notifications', $codes);
        $v = array_values(array_filter((new FeatureValidator($dir, FirstPartyCatalogue::none()))->validate($manifest), fn ($x) => $x['code'] === 'contract_notifications'));
        $this->assertSame('Modules/Demo/Services/Sender.php:2', $v[0]['path']);
        $this->assertNotContains('contract_notifications', array_column((new FeatureValidator($dir, FirstPartyCatalogue::none(), false))->validate($manifest), 'code'), 'the remover validates without the contract: a broken feature can still be removed');
    }

    public function test_optional_gaps_never_fail_the_gate(): void
    {
        $dir = $this->module(['panel_menu' => [['title' => 'D', 'children' => [['title' => 'A', 'uri' => 'a', 'permission' => 'browse-a']]]], 'panel_permissions' => [['key' => 'browse-a', 'legacy' => true]]], ['FEATURE.md' => '']);
        unlink($dir . '/CHANGELOG.md');
        $this->assertNotSame([], $this->gaps('docs'));
        $this->assertSame([], (new FeatureContract($this->modules, $this->modules))->violations('Demo'));
    }

    public function test_the_base_alone_has_nothing_to_refuse(): void
    {
        $this->assertSame([], (new FeatureContract($this->modules, $this->modules))->dirs());
    }

    public function test_a_feature_that_asks_for_nothing_owes_only_its_name_and_its_tests(): void
    {
        $dir = $this->modules . '/Bare';
        mkdir($dir, 0777, true);
        file_put_contents($dir . '/feature.json', json_encode(['contract' => '2.1', 'slug' => 'bare', 'kind' => 'feature', 'version' => '1.0.0']));
        $codes = array_unique(array_column((new FeatureContract($this->modules, $this->modules))->violations('Bare'), 'code'));
        sort($codes);
        $this->assertSame(['contract_feature_text', 'contract_tests'], $codes, 'nothing else is owed when nothing asks for it');
        $this->assertSame('na', (new FeatureContract($this->modules, $this->modules))->inspect('Bare')['items']['notifications']['status']);
    }

    public function test_tests_must_be_real_tests_of_the_feature_not_an_empty_file(): void
    {
        $dir = $this->module();
        $this->assertSame([], $this->gaps('tests'));
        $this->assertSame(1, $this->inspect()['items']['tests']['count']);
        file_put_contents($dir . '/Tests/Feature/DemoTest.php', "<?php" . chr(10) . "class DemoTest { }" . chr(10));
        $g = $this->gaps('tests');
        $this->assertCount(1, $g);
        $this->assertStringContainsString('no test method', $g[0]['message']);
        unlink($dir . '/Tests/Feature/DemoTest.php');
        $this->assertStringContainsString('no *Test.php', $this->gaps('tests')[0]['message']);
        $this->assertContains('contract_tests', array_column((new FeatureContract($this->modules, $this->modules))->violations('Demo'), 'code'), 'a missing test is a REQUIRED gap');
    }

    public function test_a_server_installs_the_module_the_deploy_ships_without_its_tests_folder(): void
    {
        $dir = $this->module();
        $manifest = json_decode((string) file_get_contents($dir . '/feature.json'), true);
        $signedHash = \App\Features\FirstPartyCatalogue::contentHash($dir);
        $this->assertNotContains('contract_tests', array_column((new FeatureValidator($dir, FirstPartyCatalogue::none()))->validate($manifest), 'code'), 'with its tests the module passes signing');

        foreach (array_reverse($this->filesUnder($dir . '/Tests')) as $path) {
            is_dir($path) ? rmdir($path) : unlink($path);
        }
        rmdir($dir . '/Tests');

        $this->assertSame($signedHash, \App\Features\FirstPartyCatalogue::contentHash($dir), 'the signed hash does not depend on a Tests folder');
        $this->assertContains('contract_tests', array_column((new FeatureValidator($dir, FirstPartyCatalogue::none()))->validate($manifest), 'code'), 'signing still demands the tests');
        $this->assertNotContains('contract_tests', array_column((new FeatureValidator($dir, FirstPartyCatalogue::none(), true, true))->validate($manifest), 'code'), 'installing does not');
    }

    /** @return list<string> */
    private function filesUnder(string $dir): array
    {
        $out = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $f) {
            $out[] = $f->getPathname();
        }

        return $out;
    }

    public function test_the_feature_name_and_description_must_be_translated_in_english_and_arabic(): void
    {
        $dir = $this->module();
        $this->assertSame([], $this->gaps('feature_text'));
        unlink($dir . '/Resources/lang/ar/feature.php');
        $g = $this->gaps('feature_text');
        $this->assertCount(2, $g, 'name and description both lack Arabic');
        $this->assertStringContainsString('ar text', $g[0]['message']);
        $this->assertContains('contract_feature_text', array_column((new FeatureContract($this->modules, $this->modules))->violations('Demo'), 'code'));
        $this->module([], [], ['name' => null, 'description' => null]);
        $this->assertCount(2, $this->gaps('feature_text'), 'a manifest with no name or description is a gap too');
    }
    public function test_a_retired_glossary_word_in_a_feature_text_is_a_required_gap_in_either_language(): void
    {
        $dir = $this->module();
        $this->assertSame([], $this->gaps('terminology'), 'a clean module owes nothing');

        file_put_contents($dir . '/Resources/lang/en/api.php', "<?php\nreturn ['hello' => 'Hello', 'sent' => 'Check your e-mail'];\n");
        $g = $this->gaps('terminology');
        $this->assertCount(1, $g);
        $this->assertSame('Modules/Demo/Resources/lang/en/api.php', $g[0]['file']);
        $this->assertStringContainsString("'api.sent' says 'e-mail': use Email", $g[0]['message']);

        mkdir($dir . '/Resources/lang', 0777, true);
        file_put_contents($dir . '/Resources/lang/ar.json', json_encode(['demo::mail' => 'اكتب الإيميل'], JSON_UNESCAPED_UNICODE));
        $g = $this->gaps('terminology');
        $this->assertCount(2, $g);
        $this->assertSame('Modules/Demo/Resources/lang/ar.json', $g[0]['file']);
        $this->assertContains('contract_terminology', array_column((new FeatureContract($this->modules, $this->modules))->violations('Demo'), 'code'), 'required, not a warning');
    }

    public function test_a_secret_marked_in_the_code_must_be_declared_in_the_manifest(): void
    {
        $this->module([], ['Providers/DemoProvider.php' => "<?php

class DemoProvider
{
    public function register()
    {
        \App\Support\SettingsGuard::secrets('demo', ['demo_api_key', 'demo_hook_secret']);
    }
}
"]);

        $g = $this->gaps('secrets');
        $this->assertCount(2, $g);
        $this->assertSame('Modules/Demo/Providers/DemoProvider.php', $g[0]['file']);
        $this->assertStringContainsString("'demo_api_key' is marked as a secret", $g[0]['message']);
        $this->assertSame('missing', $this->inspect()['items']['secrets']['status']);

        $this->module(['data' => ['secrets' => ['settings' => ['demo_api_key', 'DEMO_HOOK_SECRET']]]], ['Providers/DemoProvider.php' => "<?php

class DemoProvider
{
    public function register()
    {
        \App\Support\SettingsGuard::secrets('demo', ['demo_api_key', 'demo_hook_secret']);
    }
}
"]);
        $this->assertSame([], $this->gaps('secrets'));
        $this->assertSame('ok', $this->inspect()['items']['secrets']['status']);
    }

    public function test_a_third_party_panel_field_marked_secret_must_be_declared_too(): void
    {
        $this->module([], ['Providers/PanelProvider.php' => "<?php

\App\Admin\Support\PanelSlots::register('settings.third_party_key', 'demo', 'demo', [
    'key' => 'demo_client_secret',
    'label' => 'Client secret',
    'secret' => true,
]);
"]);

        $g = $this->gaps('secrets');
        $this->assertCount(1, $g);
        $this->assertStringContainsString("'demo_client_secret'", $g[0]['message']);
    }

    public function test_the_secrets_item_is_optional_for_now_and_a_module_without_secrets_owes_nothing(): void
    {
        $this->module();

        $this->assertSame('na', $this->inspect()['items']['secrets']['status']);
        $this->assertFalse($this->inspect()['items']['secrets']['required']);
        $this->assertSame([], (new FeatureContract($this->modules, $this->modules))->violations('Demo'));
    }
}

