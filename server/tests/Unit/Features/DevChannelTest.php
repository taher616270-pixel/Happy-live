<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureChannel;
use App\Features\FirstPartyCatalogue;
use App\Features\ReleaseRefused;
use App\Features\ReleaseSignature;
use App\Features\ReleaseSigner;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 of the dev channel (the core): a dev build is signed by a DEV key of its own, lives in signature.dev.json, has no release ledger,
 * and is accepted ONLY on a server whose channel is `dev`. A release server never reads it, whatever the file says.
 */
final class DevChannelTest extends TestCase
{
    private string $root;

    private string $releasePub;

    private string $releaseSecret;

    private string $devPub;

    private string $devSecret;

    private string $devPubFile;

    private ?object $hadConfig = null;

    private string|false $hadEnv = false;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/dev-channel-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/Alpha/Http', 0777, true);
        mkdir($this->root . '/app/tools', 0777, true);
        file_put_contents($this->root . '/app/tools/ui_kit_guard.py', '# stub');
        file_put_contents($this->root . '/Modules/Alpha/feature.json', "{\n\"slug\": \"alpha\"\n}\n");
        file_put_contents($this->root . '/Modules/Alpha/Http/A.php', "<?php\n// a\n");

        $kp = sodium_crypto_sign_keypair();
        $this->releasePub = sodium_crypto_sign_publickey($kp);
        $this->releaseSecret = base64_encode(sodium_crypto_sign_secretkey($kp));
        $kp = sodium_crypto_sign_keypair();
        $this->devPub = sodium_crypto_sign_publickey($kp);
        $this->devSecret = base64_encode(sodium_crypto_sign_secretkey($kp));
        $this->devPubFile = $this->root . '/signing-dev.pub';
        file_put_contents($this->devPubFile, base64_encode($this->devPub));
        ReleaseSignature::$devKeyFile = $this->devPubFile;
        FeatureChannel::$override = null;
        // the server that runs this (a development server) sets FEATURES_CHANNEL=dev for itself: a test of "no override" means the default channel, not the machine's setting
        $container = \Illuminate\Container\Container::getInstance();
        $this->hadConfig = $container->bound('config') ? $container->make('config') : null;
        $this->hadEnv = getenv('FEATURES_CHANNEL');
        putenv('FEATURES_CHANNEL');
        $container->instance('config', new \Illuminate\Config\Repository(['features' => ['channel' => 'release']]));

        $this->releaseSign('Alpha', 'alpha');   // the module has a release: 1.0.0
    }

    protected function tearDown(): void
    {
        $container = \Illuminate\Container\Container::getInstance();
        if ($this->hadConfig !== null) {
            $container->instance('config', $this->hadConfig);
        } else {
            $container->forgetInstance('config');
            unset($container['config']);
        }
        if ($this->hadEnv !== false) {
            putenv('FEATURES_CHANNEL=' . $this->hadEnv);
        }
        ReleaseSignature::$devKeyFile = null;
        FeatureChannel::$override = null;
        $this->rm($this->root);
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

    private function releaseSign(string $folder, string $slug): void
    {
        $hash = FirstPartyCatalogue::contentHash("{$this->modules()}/{$folder}");
        $doc = ReleaseSignature::sign($slug, $folder, '1.0.0', $hash, ['1.0.0' => $hash], ['1.0.0' => str_repeat('b', 64)], $this->releaseSecret);
        file_put_contents("{$this->modules()}/{$folder}/signature.json", json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    private function devSign(string $folder, string $slug, int $build = 1, ?string $secret = null): array
    {
        $hash = FirstPartyCatalogue::contentHash("{$this->modules()}/{$folder}");
        $doc = ReleaseSignature::signDev($slug, $folder, '1.0.0', $hash, $build, $secret ?? $this->devSecret);
        file_put_contents("{$this->modules()}/{$folder}/signature.dev.json", json_encode($doc, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $doc;
    }

    private function change(string $folder = 'Alpha'): void
    {
        file_put_contents("{$this->modules()}/{$folder}/Http/A.php", "<?php\n// a changed " . bin2hex(random_bytes(3)) . "\n");
    }

    private function catalogue(string $channel): FirstPartyCatalogue
    {
        return FirstPartyCatalogue::fromModules($this->modules(), $this->releasePub, null, $channel);
    }

    // ------------------------------------------------------------------ the channel

    public function test_the_channel_is_release_unless_it_is_exactly_dev(): void
    {
        $this->assertSame('release', FeatureChannel::current());
        FeatureChannel::$override = 'dev';
        $this->assertSame('dev', FeatureChannel::current());
        $this->assertTrue(FeatureChannel::isDev());
        foreach (['Dev', 'DEV', 'development', '', 'release', 'staging'] as $other) {
            FeatureChannel::$override = $other;
            $this->assertSame('release', FeatureChannel::current(), "'{$other}' closes the door");
        }
        $this->assertSame('release', FeatureChannel::normalize(null));
        $this->assertSame('dev', FeatureChannel::normalize('dev'));
    }

    public function test_the_channel_is_read_from_the_configuration_so_a_cached_config_keeps_it_and_the_environment_alone_does_not_matter(): void
    {
        $container = \Illuminate\Container\Container::getInstance();
        $had = $container->bound('config') ? $container->make('config') : null;
        putenv('FEATURES_CHANNEL');   // a cached config (php artisan config:cache) never reads .env again: only config() answers
        try {
            $container->instance('config', new \Illuminate\Config\Repository(['features' => ['channel' => 'dev']]));
            $this->assertSame('dev', FeatureChannel::current());
            $container->instance('config', new \Illuminate\Config\Repository(['features' => ['channel' => 'release']]));
            putenv('FEATURES_CHANNEL=dev');
            $this->assertSame('release', FeatureChannel::current(), 'the configuration wins over a stray environment variable');
            $container->instance('config', new \Illuminate\Config\Repository(['features' => ['channel' => ['dev']]]));
            $this->assertSame('release', FeatureChannel::current(), 'a value that is not the string dev closes the door');
        } finally {
            putenv('FEATURES_CHANNEL');
            if ($had !== null) {
                $container->instance('config', $had);
            }
        }
    }

    public function test_the_channel_files_ship_and_a_malformed_dev_public_key_means_no_dev_build_not_a_crash(): void
    {
        $this->assertFileExists(dirname(__DIR__, 3) . '/config/features.php');
        $this->assertNotNull(ReleaseSignature::devPublicKey(dirname(__DIR__, 3) . '/app/Features/signing-dev.pub'), 'the dev public key that ships is a key');

        foreach (['' => 'empty', 'not base64 !!' => 'garbage', base64_encode(str_repeat('a', 31)) => 'one byte short', base64_encode(str_repeat('a', 33)) => 'one byte long', base64_encode(random_bytes(64)) => 'a secret-sized key'] as $content => $why) {
            $file = $this->root . '/bad-dev.pub';
            file_put_contents($file, $content);
            $this->assertNull(ReleaseSignature::devPublicKey($file), "a {$why} key is no key");
        }
        ReleaseSignature::$devKeyFile = $file;   // the last malformed one
        $this->change();
        $this->devSign('Alpha', 'alpha');   // signed by the real test dev key, which the base no longer trusts
        $catalogue = $this->catalogue('dev');    // must not throw
        $this->assertNotNull($catalogue->problem('alpha', "{$this->modules()}/Alpha"));
        $this->assertNull($catalogue->devBuild('alpha'));
    }

    // ------------------------------------------------------------------ the signature

    public function test_a_dev_build_verifies_by_the_dev_key_and_only_for_its_own_folder(): void
    {
        $doc = $this->devSign('Alpha', 'alpha');

        $this->assertNull(ReleaseSignature::devProblem($doc, $this->devPub, 'Alpha'));
        $this->assertStringContainsString("not 'Beta'", (string) ReleaseSignature::devProblem($doc, $this->devPub, 'Beta'), 'a copy in another folder is refused');
        $this->assertNotNull(ReleaseSignature::devProblem($doc, $this->releasePub, 'Alpha'), 'the release key does not verify a dev build');
        $this->assertStringContainsString('no dev public key', (string) ReleaseSignature::devProblem($doc, null, 'Alpha'), 'no key, no dev build is trusted');
        foreach (['slug' => 'beta', 'base_version' => '9.9.9', 'sha256' => str_repeat('c', 64), 'build' => 7] as $field => $value) {
            $this->assertNotNull(ReleaseSignature::devProblem([$field => $value] + $doc, $this->devPub, 'Alpha'), "a changed {$field} breaks the signature");
        }
    }

    public function test_a_dev_signature_is_not_a_release_signature_and_the_other_way_round(): void
    {
        $dev = $this->devSign('Alpha', 'alpha');
        $release = json_decode((string) file_get_contents("{$this->modules()}/Alpha/signature.json"), true);

        // the dev document carried as the release one: refused by the release rule (its shape and its domain are not a release's)
        $this->assertNotNull(ReleaseSignature::problem($dev, $this->devPub, 'Alpha'));
        $this->assertNotNull(ReleaseSignature::problem($dev, $this->releasePub, 'Alpha'));
        // a release document carried as a dev build: refused too
        $this->assertNotNull(ReleaseSignature::devProblem($release, $this->releasePub, 'Alpha'));
        $this->assertNotNull(ReleaseSignature::devProblem($release, $this->devPub, 'Alpha'));
        // even the RELEASE secret used to sign a dev document does not pass as the dev key's
        $byRelease = ReleaseSignature::signDev('alpha', 'Alpha', '1.0.0', FirstPartyCatalogue::contentHash("{$this->modules()}/Alpha"), 1, $this->releaseSecret);
        $this->assertNotNull(ReleaseSignature::devProblem($byRelease, $this->devPub, 'Alpha'));
    }

    public function test_the_dev_secret_comes_from_its_own_file_and_only_when_it_is_the_pair_of_the_dev_public_key(): void
    {
        $file = $this->root . '/dev.key';
        file_put_contents($file, $this->devSecret);
        putenv('FEATURE_DEV_SIGNING_KEY=' . $file);
        try {
            $this->assertSame($this->devSecret, ReleaseSignature::devSecretKeyFromEnv($this->devPub));
            $this->expectException(ReleaseRefused::class);
            ReleaseSignature::devSecretKeyFromEnv($this->releasePub);   // not the pair
        } finally {
            putenv('FEATURE_DEV_SIGNING_KEY');
        }
    }

    // ------------------------------------------------------------------ what a server accepts

    public function test_a_release_server_never_reads_the_dev_build_and_a_dev_server_accepts_it(): void
    {
        $this->assertNull($this->catalogue('release')->problem('alpha', "{$this->modules()}/Alpha"), 'the release build is fine on both');
        $this->change();
        $this->devSign('Alpha', 'alpha');

        $release = $this->catalogue('release');
        $this->assertStringContainsString('does not match the signed hash', (string) $release->problem('alpha', "{$this->modules()}/Alpha"), 'changed after the release: refused on a release server, dev file or not');
        $this->assertNull($release->devBuild('alpha'));
        $this->assertSame('release', $release->channel());

        $dev = $this->catalogue('dev');
        $this->assertNull($dev->problem('alpha', "{$this->modules()}/Alpha"), 'the dev build of this very content is accepted on a dev server');
        $this->assertSame(1, $dev->devBuild('alpha'));
        $this->assertSame('dev', $dev->channel());
    }

    public function test_the_default_channel_of_the_catalogue_is_the_servers(): void
    {
        $this->change();
        $this->devSign('Alpha', 'alpha');

        FeatureChannel::$override = 'dev';
        $this->assertNull(FirstPartyCatalogue::fromModules($this->modules(), $this->releasePub)->problem('alpha', "{$this->modules()}/Alpha"));
        FeatureChannel::$override = null;
        $this->assertNotNull(FirstPartyCatalogue::fromModules($this->modules(), $this->releasePub)->problem('alpha', "{$this->modules()}/Alpha"));
    }

    public function test_a_dev_build_of_other_content_a_forged_one_and_one_in_a_pretender_folder_are_not_accepted(): void
    {
        $this->change();
        $this->devSign('Alpha', 'alpha');
        $this->change();   // changed again after the dev build
        $this->assertNotNull($this->catalogue('dev')->problem('alpha', "{$this->modules()}/Alpha"), 'content that is not the dev-signed one');

        $this->devSign('Alpha', 'alpha');
        $forged = json_decode((string) file_get_contents("{$this->modules()}/Alpha/signature.dev.json"), true);
        $forged['build'] = 99;
        file_put_contents("{$this->modules()}/Alpha/signature.dev.json", json_encode($forged));
        $this->assertNotNull($this->catalogue('dev')->problem('alpha', "{$this->modules()}/Alpha"), 'a build number edited by hand breaks the signature');

        $this->devSign('Alpha', 'alpha');
        mkdir("{$this->modules()}/Beta");
        file_put_contents("{$this->modules()}/Beta/feature.json", '{"slug":"alpha"}');
        copy("{$this->modules()}/Alpha/signature.dev.json", "{$this->modules()}/Beta/signature.dev.json");
        $this->assertNotNull($this->catalogue('dev')->problem('alpha', "{$this->modules()}/Beta"), 'a dev document dropped into another folder does not hold the name');
    }

    public function test_a_dev_server_without_the_dev_public_key_trusts_no_dev_build(): void
    {
        $this->change();
        $this->devSign('Alpha', 'alpha');
        ReleaseSignature::$devKeyFile = $this->root . '/nowhere.pub';

        $this->assertNotNull($this->catalogue('dev')->problem('alpha', "{$this->modules()}/Alpha"), 'fail closed');
    }

    public function test_a_module_with_no_release_is_a_catalogue_name_through_its_dev_build_on_a_dev_server_only(): void
    {
        mkdir("{$this->modules()}/Gamma/Http", 0777, true);
        file_put_contents("{$this->modules()}/Gamma/feature.json", '{"slug":"gamma"}');
        file_put_contents("{$this->modules()}/Gamma/Http/G.php", "<?php\n// g\n");
        $this->devSign('Gamma', 'gamma');

        $dev = $this->catalogue('dev');
        $this->assertContains('gamma', $dev->names());
        $this->assertNull($dev->problem('gamma', "{$this->modules()}/Gamma"));
        $this->assertSame([], $dev->releases('gamma'), 'no release ledger');
        $this->assertNotContains('gamma', $this->catalogue('release')->names(), 'on a release server it is no catalogue name, no signed build exists');
    }

    public function test_the_content_hash_does_not_count_the_dev_file(): void
    {
        $before = FirstPartyCatalogue::contentHash("{$this->modules()}/Alpha");
        $this->devSign('Alpha', 'alpha');

        $this->assertSame($before, FirstPartyCatalogue::contentHash("{$this->modules()}/Alpha"));
    }

    // ------------------------------------------------------------------ what the signer checks and the build counter

    private function completeModule(string $folder = 'Demo'): string
    {
        $dir = "{$this->modules()}/{$folder}";
        foreach (['en', 'ar'] as $l) {
            mkdir("{$dir}/Resources/lang/{$l}", 0777, true);
            file_put_contents("{$dir}/Resources/lang/{$l}/feature.php", "<?php\nreturn ['name' => 'Demo', 'description' => 'd'];\n");
        }
        mkdir("{$dir}/Tests", 0777, true);
        file_put_contents("{$dir}/Tests/DemoTest.php", "<?php\nclass DemoTest { public function test_it() {} }\n");
        file_put_contents("{$dir}/feature.json", json_encode(['contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => '1.4.0', 'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description']]));
        file_put_contents("{$dir}/CHANGELOG.md", "# Changelog: demo\n\n## [Unreleased]\n- work in progress\n\n## [1.4.0] - 2026-11-01\n- the last release\n");

        return $dir;
    }

    private function clean(): callable
    {
        return fn (string $repo, string $slug): array => [0, json_encode(['covered' => true, 'commit' => 'abc', 'dirty' => false, 'violations' => []])];
    }

    public function test_the_signer_signs_a_dev_build_over_an_unreleased_changelog_and_counts_builds_by_content(): void
    {
        $dir = $this->completeModule();

        $first = ReleaseSigner::signDev($this->modules(), 'demo', $this->root . '/app', $this->clean(), $this->devPub);
        $this->assertSame(['dir' => 'Demo', 'base_version' => '1.4.0', 'build' => 1, 'app_commit' => 'abc'], array_intersect_key($first, array_flip(['dir', 'base_version', 'build', 'app_commit'])));
        $this->assertSame(FirstPartyCatalogue::contentHash($dir), $first['hash']);

        file_put_contents("{$dir}/signature.dev.json", json_encode(ReleaseSignature::signDev('demo', 'Demo', $first['base_version'], $first['hash'], $first['build'], $this->devSecret)));
        $this->assertSame(1, ReleaseSigner::signDev($this->modules(), 'demo', $this->root . '/app', $this->clean(), $this->devPub)['build'], 'the same content keeps its build');

        file_put_contents("{$dir}/Resources/lang/en/feature.php", "<?php\nreturn ['name' => 'Demo', 'description' => 'changed'];\n");
        $this->assertSame(2, ReleaseSigner::signDev($this->modules(), 'demo', $this->root . '/app', $this->clean(), $this->devPub)['build'], 'changed content is the next build');
    }

    public function test_the_signer_refuses_a_dev_build_the_way_a_release_is_refused_where_it_matters(): void
    {
        $dir = $this->completeModule();
        $refuses = function (string $needle, ?callable $runner = null, ?string $repo = null) {
            try {
                ReleaseSigner::signDev($this->modules(), 'demo', $repo ?? $this->root . '/app', $runner ?? $this->clean(), $this->devPub);
            } catch (ReleaseRefused $e) {
                $this->assertStringContainsString($needle, $e->getMessage());

                return;
            }
            $this->fail("must refuse: {$needle}");
        };

        $refuses('--app-repo', null, '');
        $refuses('uncommitted', fn () => [0, json_encode(['covered' => true, 'commit' => 'c', 'dirty' => true, 'violations' => []])]);
        file_put_contents("{$dir}/CHANGELOG.md", "# Changelog: demo\n\n## [Unreleased]\n- x\n\n## [Unreleased]\n- y\n\n## [1.4.0] - 2026-11-01\n- r\n");
        $refuses('appears twice');
        unlink("{$dir}/CHANGELOG.md");
        $refuses('CHANGELOG.md does not exist');
        file_put_contents("{$dir}/CHANGELOG.md", "# Changelog: demo\n\n## [1.4.0] - 2026-11-01\n- r\n");
        file_put_contents("{$dir}/feature.json", json_encode(['contract' => '2.1', 'slug' => 'demo', 'kind' => 'feature', 'version' => 'next', 'name' => ['key' => 'demo::feature.name'], 'description' => ['key' => 'demo::feature.description']]));
        $this->expectException(ReleaseRefused::class);
        ReleaseSigner::signDev($this->modules(), 'demo', $this->root . '/app', $this->clean(), $this->devPub);
    }
}
