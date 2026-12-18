<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Console\Commands\FeatureCatalogue;
use App\Features\FeatureChannel;
use App\Features\FeatureInstaller;
use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseSignature;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * Phase 2 of the dev channel, the commands and where the channel is read: feature:catalogue --sign-dev [--all-changed] / --sign-release, the frozen
 * registry (bootstrap/cache/features.php) that must not cross channels, and the installer's signature check.
 */
final class DevChannelCommandsTest extends TestCase
{
    private string $root;

    private string $originalBase;

    private string $devSecret;

    private string $devPub;

    private ?string $oldKeyEnv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/dev-channel-cmd-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        mkdir($this->root . '/app/tools', 0777, true);
        file_put_contents($this->root . '/app/tools/ui_kit_guard.py', '# stub');

        $kp = sodium_crypto_sign_keypair();
        $this->devPub = sodium_crypto_sign_publickey($kp);
        $this->devSecret = base64_encode(sodium_crypto_sign_secretkey($kp));
        file_put_contents($this->root . '/signing-dev.pub', base64_encode($this->devPub));
        file_put_contents($this->root . '/dev.key', $this->devSecret);
        ReleaseSignature::$devKeyFile = $this->root . '/signing-dev.pub';
        $this->oldKeyEnv = getenv('FEATURE_DEV_SIGNING_KEY') === false ? null : (string) getenv('FEATURE_DEV_SIGNING_KEY');
        putenv('FEATURE_DEV_SIGNING_KEY=' . $this->root . '/dev.key');

        FeatureCatalogue::$appRunner = fn (string $repo, string $slug): array => [0, json_encode(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => []])];
        FeatureChannel::$override = null;
        // the server that runs this (a development server) sets FEATURES_CHANNEL=dev for itself: "no override" here means the default channel, not the machine's setting
        config(['features.channel' => 'release']);
        FirstPartyCatalogue::forget();

        $this->originalBase = $this->app->basePath();
        $this->app->setBasePath($this->root);
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalBase);
        ReleaseSignature::$devKeyFile = null;
        FeatureCatalogue::$appRunner = null;
        FeatureChannel::$override = null;
        putenv($this->oldKeyEnv === null ? 'FEATURE_DEV_SIGNING_KEY' : 'FEATURE_DEV_SIGNING_KEY=' . $this->oldKeyEnv);
        FirstPartyCatalogue::forget();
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

    private function modules(): string
    {
        return $this->root . '/Modules';
    }

    private function module(string $folder, string $slug): string
    {
        $dir = "{$this->modules()}/{$folder}";
        foreach (['en', 'ar'] as $l) {
            mkdir("{$dir}/Resources/lang/{$l}", 0777, true);
            file_put_contents("{$dir}/Resources/lang/{$l}/feature.php", "<?php\nreturn ['name' => '{$slug}', 'description' => 'd'];\n");
        }
        mkdir("{$dir}/Tests", 0777, true);
        file_put_contents("{$dir}/Tests/ATest.php", "<?php\nclass ATest { public function test_it() {} }\n");
        file_put_contents("{$dir}/feature.json", json_encode(['contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.4.0', 'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"]]));
        file_put_contents("{$dir}/CHANGELOG.md", "# Changelog: {$slug}\n\n## [Unreleased]\n- work in progress\n\n## [1.4.0] - 2026-11-01\n- the last release\n");

        return $dir;
    }

    private function change(string $dir): void
    {
        file_put_contents("{$dir}/Resources/lang/en/feature.php", "<?php\nreturn ['name' => 'x', 'description' => 'changed " . bin2hex(random_bytes(3)) . "'];\n");
    }

    /** @return array{0:int,1:string} */
    private function catalogue(array $args): array
    {
        FirstPartyCatalogue::forget();
        $code = Artisan::call('feature:catalogue', $args + ['--app-repo' => $this->root . '/app']);

        return [$code, Artisan::output()];
    }

    private function devDoc(string $dir): ?array
    {
        $file = "{$dir}/signature.dev.json";

        return is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    }

    // ------------------------------------------------------------------ --sign-dev

    public function test_sign_dev_writes_a_dev_build_that_verifies_counts_by_content_and_leaves_the_release_file_alone(): void
    {
        $dir = $this->module('Demo', 'demo');
        file_put_contents("{$dir}/signature.json", '{"keep":"me"}');

        [$code, $out] = $this->catalogue(['slug' => 'demo', '--sign-dev' => true]);

        $this->assertSame(0, $code, $out);
        $doc = $this->devDoc($dir);
        $this->assertNull(ReleaseSignature::devProblem($doc, $this->devPub, 'Demo'));
        $this->assertSame(1, $doc['build']);
        $this->assertSame('1.4.0', $doc['base_version']);
        $this->assertSame('{"keep":"me"}', file_get_contents("{$dir}/signature.json"), 'the release signature is never touched');

        $first = (string) file_get_contents("{$dir}/signature.dev.json");
        $this->catalogue(['slug' => 'demo', '--sign-dev' => true]);
        $this->assertSame($first, (string) file_get_contents("{$dir}/signature.dev.json"), 'the same content signs to the same bytes');

        $this->change($dir);
        [$code] = $this->catalogue(['slug' => 'demo', '--sign-dev' => true]);
        $this->assertSame(0, $code);
        $this->assertSame(2, $this->devDoc($dir)['build'], 'changed content is the next build');
    }

    public function test_sign_dev_without_the_dev_key_writes_nothing_and_fails(): void
    {
        $dir = $this->module('Demo', 'demo');
        putenv('FEATURE_DEV_SIGNING_KEY');

        [$code, $out] = $this->catalogue(['slug' => 'demo', '--sign-dev' => true]);

        $this->assertSame(1, $code);
        $this->assertStringContainsString('FEATURE_DEV_SIGNING_KEY', $out);
        $this->assertFileDoesNotExist("{$dir}/signature.dev.json");
    }

    public function test_sign_dev_all_changed_signs_only_the_modules_the_dev_channel_does_not_accept_as_they_stand(): void
    {
        $demo = $this->module('Demo', 'demo');
        $other = $this->module('Other', 'other');
        $this->catalogue(['slug' => 'demo', '--sign-dev' => true]);
        $this->catalogue(['slug' => 'other', '--sign-dev' => true]);
        $otherBytes = (string) file_get_contents("{$other}/signature.dev.json");
        $this->change($demo);

        [$code, $out] = $this->catalogue(['--sign-dev' => true, '--all-changed' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('dev-signed demo', $out);
        $this->assertStringNotContainsString('dev-signed other', $out);
        $this->assertSame(2, $this->devDoc($demo)['build']);
        $this->assertSame($otherBytes, (string) file_get_contents("{$other}/signature.dev.json"), 'an unchanged module is not re-signed');

        [$code, $out] = $this->catalogue(['--sign-dev' => true, '--all-changed' => true]);
        $this->assertSame(0, $code);
        $this->assertStringContainsString('Nothing changed', $out);
    }

    public function test_sign_dev_all_changed_does_not_replace_a_dev_file_that_does_not_verify_the_module_is_signed_by_name(): void
    {
        $dir = $this->module('Demo', 'demo');
        $this->catalogue(['slug' => 'demo', '--sign-dev' => true]);
        $doc = $this->devDoc($dir);
        $doc['signature'] = base64_encode(str_repeat('x', 64));
        $broken = json_encode($doc);
        file_put_contents("{$dir}/signature.dev.json", $broken);

        // a dev file that does not verify is not a dev signature the team made: the file alone is no reason to sign (the sweep leaves it)
        [$code, $out] = $this->catalogue(['--sign-dev' => true, '--all-changed' => true]);
        $this->assertSame(0, $code, $out);
        $this->assertStringContainsString('Nothing changed', $out);
        $this->assertSame($broken, (string) file_get_contents("{$dir}/signature.dev.json"));

        // the person who means it names the module
        [$code, $out] = $this->catalogue(['slug' => 'demo', '--sign-dev' => true]);
        $this->assertSame(0, $code, $out);
        $this->assertNull(ReleaseSignature::devProblem($this->devDoc($dir), $this->devPub, 'Demo'));
    }

    public function test_sign_dev_all_changed_never_blesses_a_module_that_only_carries_a_garbage_dev_file(): void
    {
        $dir = $this->module('Pretender', 'pretender');
        file_put_contents("{$dir}/signature.dev.json", '{"junk":1}');

        [$code, $out] = $this->catalogue(['--sign-dev' => true, '--all-changed' => true]);

        $this->assertSame(0, $code, $out);
        $this->assertSame('{"junk":1}', (string) file_get_contents("{$dir}/signature.dev.json"), 'a module that was never dev-signed does not get the team signature by carrying a file');
        $this->assertStringNotContainsString('dev-signed pretender', $out);
    }

    public function test_the_signature_options_are_not_mixed(): void
    {
        $this->module('Demo', 'demo');

        foreach ([
            ['slug' => 'demo', '--sign-dev' => true, '--sign' => true],
            ['slug' => 'demo', '--sign-dev' => true, '--sign-release' => true],
            ['slug' => 'demo', '--all-changed' => true],
            ['slug' => 'demo', '--sign-dev' => true, '--all-changed' => true],
            ['--sign-dev' => true],
        ] as $args) {
            [$code] = $this->catalogue($args);
            $this->assertSame(1, $code, json_encode($args));
        }
        $this->assertFileDoesNotExist("{$this->modules()}/Demo/signature.dev.json");
    }

    public function test_sign_release_is_the_same_command_as_sign(): void
    {
        $this->module('Demo', 'demo');
        putenv('FEATURE_SIGNING_KEY');

        [$a, $viaSign] = $this->catalogue(['slug' => 'nosuch', '--sign' => true]);
        [$b, $viaRelease] = $this->catalogue(['slug' => 'nosuch', '--sign-release' => true]);

        $this->assertSame(1, $a);
        $this->assertSame($viaSign, $viaRelease);
        $this->assertStringContainsString("No Modules/*/feature.json with slug 'nosuch'", $viaRelease);
        $this->assertSame(1, $b);
    }

    // ------------------------------------------------------------------ where the channel is read

    /** @return array{0:string,1:string,2:string,3:string} the Alpha module released (release key), changed after, then dev-signed: [modules, statuses, cache file, release public key] */
    private function releasedThenDevBuilt(): array
    {
        $dir = $this->module('Alpha', 'alpha');
        $kp = sodium_crypto_sign_keypair();
        $pub = sodium_crypto_sign_publickey($kp);
        $secret = base64_encode(sodium_crypto_sign_secretkey($kp));
        $hash = FirstPartyCatalogue::contentHash($dir);
        file_put_contents("{$dir}/signature.json", json_encode(ReleaseSignature::sign('alpha', 'Alpha', '1.4.0', $hash, ['1.4.0' => $hash], ['1.4.0' => str_repeat('b', 64)], $secret)));
        $this->change($dir);
        $hash = FirstPartyCatalogue::contentHash($dir);
        file_put_contents("{$dir}/signature.dev.json", json_encode(ReleaseSignature::signDev('alpha', 'Alpha', '1.4.0', $hash, 1, $this->devSecret)));
        file_put_contents($this->root . '/statuses.json', json_encode(['Alpha' => true]));

        return [$this->modules(), $this->root . '/statuses.json', $this->root . '/cache/features.php', $pub];
    }

    private function registry(string $channel, string $pub, string $modules, string $statuses, string $cache): FeatureRegistry
    {
        return new FeatureRegistry($modules, $statuses, $cache, [], FirstPartyCatalogue::fromModules($modules, $pub, null, $channel));
    }

    public function test_a_registry_frozen_on_the_dev_channel_is_never_read_by_a_release_server_and_the_other_way_round(): void
    {
        [$modules, $statuses, $cache, $pub] = $this->releasedThenDevBuilt();

        $this->assertSame(1, $this->registry('dev', $pub, $modules, $statuses, $cache)->cache());
        $this->assertTrue($this->registry('dev', $pub, $modules, $statuses, $cache)->has('alpha'), 'the dev channel loads the dev build');

        $release = $this->registry('release', $pub, $modules, $statuses, $cache);
        $this->assertFalse($release->has('alpha'), 'a release server does not read the registry the dev channel froze');
        $this->assertArrayHasKey('Alpha', $release->failed(), 'the changed module is closed on the release channel');

        $this->assertSame(0, $this->registry('release', $pub, $modules, $statuses, $cache)->cache(), 'frozen on release: nothing loads');
        $this->assertTrue($this->registry('dev', $pub, $modules, $statuses, $cache)->has('alpha'), 'a release freeze does not close the dev channel either');
    }

    public function test_the_installer_signature_check_follows_the_channel(): void
    {
        [$modules, $statuses, , $pub] = $this->releasedThenDevBuilt();

        $asDev = new FeatureInstaller($modules, $statuses, null, FirstPartyCatalogue::fromModules($modules, $pub, null, 'dev'));
        $asRelease = new FeatureInstaller($modules, $statuses, null, FirstPartyCatalogue::fromModules($modules, $pub, null, 'release'));

        $this->assertNull($asDev->signatureProblem('alpha'));
        $this->assertNotNull($asRelease->signatureProblem('alpha'), 'a release server refuses a build that only carries a dev signature');
    }

    public function test_feature_cache_says_which_channel_it_froze_for(): void
    {
        FeatureChannel::$override = 'dev';
        Artisan::call('feature:cache');
        $this->assertStringContainsString('for the dev channel', Artisan::output());
        FeatureChannel::$override = null;
        Artisan::call('feature:cache');
        $this->assertStringContainsString('for the release channel', Artisan::output());
    }
}
