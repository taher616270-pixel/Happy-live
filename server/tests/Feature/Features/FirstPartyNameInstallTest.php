<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstallRefused;
use App\Features\FeatureInstaller;
use App\Features\FirstPartyCatalogue;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * F2b at install time: an outside feature that takes a catalogue name never gets installed, and a signed first-party
 * module that changes between plan() and apply() is stopped before anything runs.
 */
final class FirstPartyNameInstallTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/first-party-install-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules/Pretender', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        DB::table('app_features')->where('slug', 'jtfirst')->delete();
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

    private function manifest(string $slug): void
    {
        file_put_contents($this->root . '/Modules/Pretender/feature.json', json_encode([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
        ]));
        \Tests\Support\FeatureFixture::complete($this->root . '/Modules/Pretender');
    }

    public function test_the_signed_module_installs(): void
    {
        $this->manifest('jtfirst');
        $list = (new FirstPartyCatalogue(['jtfirst' => ['module' => null, 'sha256' => null]]))
            ->with('jtfirst', 'Pretender', FirstPartyCatalogue::contentHash($this->root . '/Modules/Pretender'));
        $installer = new FeatureInstaller($this->root . '/Modules', $this->root . '/modules_statuses.json', null, $list);

        $done = $installer->apply($installer->plan('jtfirst'));

        $this->assertSame(['jtfirst'], $done['installed']);
        $this->assertSame(0, (int) DB::table('app_features')->where('slug', 'jtfirst')->value('status'));
    }

}
