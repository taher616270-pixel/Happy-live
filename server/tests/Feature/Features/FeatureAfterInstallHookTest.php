<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\FeatureValidator;
use App\Features\FirstPartyCatalogue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\FeatureFixture;
use Tests\TestCase;

/**
 * slots.hooks.after_any_install: the commands a feature asks for once the whole install is done. The validator wants the feature's own
 * commands only, the installer runs each command once per install (not once per feature), a feature that is not switched on runs nothing,
 * and a failing command is a warning, not an exception.
 */
final class FeatureAfterInstallHookTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/feature-hooks-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        foreach (['jthooka', 'jthookb', 'jthookc'] as $slug) {
            DB::table('app_features')->where('slug', $slug)->delete();
        }
        $this->rm($this->root);
        parent::tearDown();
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

    /** @param array<string, mixed> $extra */
    private function module(string $dir, string $slug, array $extra = [], ?string $command = null): string
    {
        $path = $this->root . '/Modules/' . $dir;
        mkdir($path, 0777, true);
        file_put_contents($path . '/feature.json', json_encode(array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => $slug . '::feature.name'], 'description' => ['key' => $slug . '::feature.description'],
        ], $extra)));
        file_put_contents($path . '/module.json', json_encode(['name' => $dir, 'providers' => []]));
        FeatureFixture::complete($path);
        if ($command !== null) {
            mkdir($path . '/Console', 0777, true);
            file_put_contents($path . '/Console/SyncCommand.php', "<?php\n\nnamespace Modules\\{$dir}\\Console;\n\nfinal class SyncCommand\n{\n    protected \$signature = '{$command} {--x}';\n}\n");
        }

        return $path;
    }

    /** @return list<string> the codes of the hooks rules the validator raised for this manifest's hooks */
    private function hookCodes(string $path, mixed $hooks): array
    {
        $manifest = json_decode((string) file_get_contents($path . '/feature.json'), true);
        $manifest['slots'] = ['hooks' => $hooks];
        $v = (new FeatureValidator($path, FirstPartyCatalogue::none(), false))->validate($manifest);

        return array_values(array_unique(array_filter(array_column($v, 'code'), fn ($c) => str_starts_with($c, 'hook') || $c === 'unknown_slot' || $c === 'slot_shape')));
    }

    private function installer(array &$ran, int $exit = 0): FeatureInstaller
    {
        return (new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json'))->runHooksWith(function (string $cmd) use (&$ran, $exit): int {
            $ran[] = $cmd;

            return $exit;
        });
    }

    public function test_the_validator_wants_the_features_own_registered_commands_only(): void
    {
        $path = $this->module('Jthooka', 'jthooka', [], 'jthooka:sync');

        $this->assertSame([], $this->hookCodes($path, ['after_any_install' => ['jthooka:sync']]));
        $this->assertSame(['hook_command_not_own'], $this->hookCodes($path, ['after_any_install' => ['other:sync']]), 'another slug');
        $this->assertSame(['hook_command_not_own'], $this->hookCodes($path, ['after_any_install' => ['migrate:fresh']]), 'a command of the base');
        $this->assertSame(['hook_command_not_registered'], $this->hookCodes($path, ['after_any_install' => ['jthooka:ghost']]), 'the right prefix, no such command');
        $this->assertSame(['hook_command'], $this->hookCodes($path, ['after_any_install' => ['jthooka:sync --force']]), 'arguments are not part of a hook');
        $this->assertSame(['hook_unknown'], $this->hookCodes($path, ['before_install' => ['jthooka:sync']]));
        $this->assertSame(['hook_duplicate'], $this->hookCodes($path, ['after_any_install' => ['jthooka:sync', 'jthooka:sync']]));
        $this->assertContains('slot_shape', $this->hookCodes($path, ['jthooka:sync']), 'the slot is an object');
    }

    public function test_each_command_runs_once_per_install_after_the_last_feature_and_is_reported(): void
    {
        $this->module('Jthookb', 'jthookb', ['slots' => ['hooks' => ['after_any_install' => ['jthookb:sync']]]], 'jthookb:sync');
        $this->module('Jthooka', 'jthooka', ['requires' => ['jthookb'], 'slots' => ['hooks' => ['after_any_install' => ['jthooka:sync']]]], 'jthooka:sync');

        $ran = [];
        $installer = $this->installer($ran);
        $plan = $installer->plan('jthooka');
        $this->assertSame([], $plan["errors"]);
        $done = $installer->apply($plan);

        $this->assertSame(['jthookb', 'jthooka'], $done['installed']);
        $this->assertEqualsCanonicalizing(['jthooka:sync', 'jthookb:sync'], $ran, 'one run per command, both features in the plan');
        $this->assertSame(['jthooka:sync' => ['ran' => true, 'ok' => true], 'jthookb:sync' => ['ran' => true, 'ok' => true]], $this->sorted($done['after_install']));
    }

    public function test_a_feature_that_is_not_switched_on_runs_no_hook(): void
    {
        $this->module('Jthooka', 'jthooka', ['slots' => ['hooks' => ['after_any_install' => ['jthooka:sync']]]], 'jthooka:sync');
        $this->module('Jthookc', 'jthookc', ['slots' => ['hooks' => ['after_any_install' => ['jthookc:sync']]]], 'jthookc:sync');

        $ran = [];
        $installer = $this->installer($ran);
        $plan = $installer->plan('jthooka');
        $this->assertSame([], $plan["errors"]);
        $done = $installer->apply($plan);

        $this->assertSame(['jthooka:sync'], $ran, 'jthookc is on disk but was not installed');
        $this->assertSame(['jthooka:sync'], array_keys($done['after_install']));
    }

    public function test_a_failing_hook_is_a_warning_and_the_install_stands(): void
    {
        $this->module('Jthooka', 'jthooka', ['slots' => ['hooks' => ['after_any_install' => ['jthooka:sync']]]], 'jthooka:sync');
        Log::spy();

        $ran = [];
        $installer = $this->installer($ran, 1);
        $plan = $installer->plan('jthooka');
        $this->assertSame([], $plan["errors"]);
        $done = $installer->apply($plan);

        $this->assertSame(['jthooka'], $done['installed']);
        $this->assertSame(['jthooka:sync' => ['ran' => true, 'ok' => false]], $done['after_install']);
        // the hook's own warning, by name: the install also imports the base's app texts, whose report has warnings of its own (i18n.value_rejected)
        Log::shouldHaveReceived('warning')->withArgs(fn ($message) => str_starts_with((string) $message, 'after-install hook jthooka:sync did not finish OK'))->once();
    }

    public function test_a_feature_without_hooks_adds_nothing_to_the_result(): void
    {
        $this->module('Jthooka', 'jthooka');

        $ran = [];
        $installer = $this->installer($ran);
        $plan = $installer->plan('jthooka');
        $this->assertSame([], $plan["errors"]);
        $done = $installer->apply($plan);

        $this->assertSame([], $ran);
        $this->assertArrayNotHasKey('after_install', $done);
    }

    /** @param array<string, mixed> $a */
    private function sorted(array $a): array
    {
        ksort($a);

        return $a;
    }
}
