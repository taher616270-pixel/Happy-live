<?php

declare(strict_types=1);

namespace Tests\Unit\Features;

use App\Features\FeatureContract;
use App\Features\FeaturePackages;
use PHPUnit\Framework\TestCase;

/**
 * A module's composer.json asks for packages; composer.lock is what a build installs. A package the lock does not list is a
 * "Class not found" on the buyer's server (appgo-test: chat video, pbmedia/laravel-ffmpeg). The contract item `packages`, the image build
 * (tools/feature-packages.php) and feature:install all stop it before that.
 */
final class FeaturePackagesTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/FeaturePackages' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/Video', 0777, true);
    }

    protected function tearDown(): void
    {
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

    /** @param array<string,string> $require */
    private function moduleRequires(array $require): void
    {
        file_put_contents($this->root . '/Modules/Video/composer.json', json_encode(['name' => 'nwidart/video', 'require' => $require], JSON_PRETTY_PRINT));
    }

    /** @param list<string> $packages */
    private function lock(array $packages): void
    {
        file_put_contents($this->root . '/composer.lock', json_encode([
            'packages' => array_map(static fn (string $n) => ['name' => $n, 'version' => '1.0.0'], $packages),
        ]));
    }

    private function item(): array
    {
        return (new FeatureContract($this->root . '/Modules', $this->root))->inspect('Video')['items']['packages'];
    }

    public function test_a_package_the_lock_does_not_list_is_a_gap_with_the_file_the_line_and_the_command(): void
    {
        $this->moduleRequires(['php' => '^8.3', 'ext-json' => '*', 'acme/video-tools' => '^8.1']);
        $this->lock(['guzzlehttp/guzzle']);

        $item = $this->item();

        $this->assertSame('missing', $item['status']);
        $this->assertTrue($item['required'], 'a feature whose package is not locked is not delivered');
        $this->assertCount(1, $item['findings'], 'php and ext-* are the platform, not packages');
        $this->assertSame('Modules/Video/composer.json', $item['findings'][0]['file']);
        $this->assertSame(6, $item['findings'][0]['line']);
        $this->assertStringContainsString('acme/video-tools', $item['findings'][0]['message']);
        $this->assertStringContainsString('composer update acme/video-tools --no-scripts', $item['findings'][0]['message']);
    }

    public function test_a_locked_package_is_ok_whatever_the_case_and_a_module_without_composer_json_does_not_apply(): void
    {
        $this->moduleRequires(['Acme/Video-Tools' => '^8.1']);
        $this->lock(['acme/video-tools']);
        $this->assertSame('ok', $this->item()['status']);
        $this->assertSame(1, $this->item()['count']);

        unlink($this->root . '/Modules/Video/composer.json');
        $this->assertSame('na', $this->item()['status']);
    }

    public function test_the_gap_is_a_required_violation_so_the_install_and_the_signing_refuse_it(): void
    {
        $this->moduleRequires(['acme/video-tools' => '^8.1']);
        $this->lock([]);

        $codes = array_column((new FeatureContract($this->root . '/Modules', $this->root))->violations('Video'), 'code');

        $this->assertContains('contract_packages', $codes);
    }

    public function test_without_a_base_path_or_a_readable_lock_the_item_stays_quiet(): void
    {
        $this->moduleRequires(['acme/video-tools' => '^8.1']);
        $this->assertSame([], (new FeatureContract($this->root . '/Modules'))->inspect('Video')['items']['packages']['findings']);
        $this->assertSame([], $this->item()['findings'], 'no composer.lock yet: nothing to compare with');
    }

    public function test_a_package_the_vendor_lacks_is_found_with_its_line(): void
    {
        $this->moduleRequires(['acme/video-tools' => '^8.1', 'acme/other' => '^1.0']);

        $missing = FeaturePackages::missingFromVendor($this->root . '/Modules/Video', static fn (string $p) => $p === 'acme/other');

        $this->assertSame(['acme/video-tools'], array_column($missing, 'package'));
        $this->assertSame(4, $missing[0]['line']);
    }

    public function test_the_image_build_script_fails_with_the_command_and_passes_once_the_lock_has_the_package(): void
    {
        $this->moduleRequires(['acme/video-tools' => '^8.1']);
        $this->lock(['guzzlehttp/guzzle']);
        $script = dirname(__DIR__, 3) . '/tools/feature-packages.php';

        [$code, $err] = $this->build($script);
        $this->assertSame(1, $code);
        $this->assertStringContainsString('Modules/Video/composer.json:4', $err);
        $this->assertStringContainsString('composer update acme/video-tools --no-scripts', $err);

        $this->lock(['guzzlehttp/guzzle', 'acme/video-tools']);
        [$code] = $this->build($script);
        $this->assertSame(0, $code);

        unlink($this->root . '/composer.lock');
        [$code] = $this->build($script);
        $this->assertSame(1, $code, 'a project without a readable composer.lock cannot be built');
    }

    /** @return array{0:int,1:string} */
    private function build(string $script): array
    {
        $p = proc_open([PHP_BINARY, $script, $this->root], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);

        return [proc_close($p), $err];
    }
}
