<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureRegistry;
use App\Features\FirstPartyCatalogue;
use App\Features\ModuleHashMemo;
use Tests\TestCase;

/** feature:cache freezes what a FULL hash says: a remembered content hash that vouches for a changed module is not believed by it. */
final class FeatureCacheIgnoresAForgedHashMemoTest extends TestCase
{
    private string $root;

    private string $memo;

    private const KEY = 'base64:forged-memo-key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/memo-forged-' . bin2hex(random_bytes(5));
        $this->memo = $this->root . '-memo.json';
        mkdir($this->root . '/Mod/Http', 0777, true);
        file_put_contents($this->root . '/Mod/feature.json', json_encode(['contract' => '2.1', 'slug' => 'zz_forged', 'kind' => 'feature', 'version' => '1.0.0']));
        file_put_contents($this->root . '/Mod/Http/A.php', "<?php\n// aaaa\n");
        file_put_contents($this->root . '/statuses.json', json_encode(['Mod' => true]));
    }

    protected function tearDown(): void
    {
        ModuleHashMemo::useForTests(null, null);
        foreach (['/Mod/Http/A.php', '/Mod/feature.json', '/statuses.json', '/cache/features.php'] as $f) {
            @unlink($this->root . $f);
        }
        foreach (['/Mod/Http', '/Mod', '/cache', ''] as $d) {
            @rmdir($this->root . $d);
        }
        @unlink($this->memo);
        parent::tearDown();
    }

    public function test_feature_cache_hashes_in_full_while_the_boot_scan_trusts_the_memo(): void
    {
        $c = (new FirstPartyCatalogue(['zz_forged' => ['module' => null, 'sha256' => null]]))
            ->with('zz_forged', 'Mod', FirstPartyCatalogue::contentHash($this->root . '/Mod'));
        $signed = $c->entry('zz_forged')['sha256'];
        file_put_contents($this->root . '/Mod/Http/A.php', "<?php\n// evil and longer\n");
        sleep(4);
        ModuleHashMemo::useForTests($this->memo, self::KEY);
        $fp = ModuleHashMemo::fingerprint((string) realpath($this->root . '/Mod'));
        $this->assertNotNull($fp);
        $body = json_encode([str_replace('\\', '/',(string) realpath($this->root . '/Mod')) => ['fp' => $fp, 'hash' => $signed]], JSON_UNESCAPED_SLASHES);
        file_put_contents($this->memo, json_encode(['v' => 1, 'mac' => hash_hmac('sha256', (string) $body, self::KEY), 'body' => $body], JSON_UNESCAPED_SLASHES));
        ModuleHashMemo::useForTests($this->memo, self::KEY);

        $boot = new FeatureRegistry($this->root, $this->root . '/statuses.json', null, [], $c);
        $this->assertArrayHasKey('zz_forged', $boot->all(), 'the boot scan trusts a memo signed under the key (same model as features.php)');

        ModuleHashMemo::useForTests($this->memo, self::KEY);
        $n = (new FeatureRegistry($this->root, $this->root . '/statuses.json', $this->root . '/cache/features.php', [], $c))->cache();
        $this->assertSame(0, $n, 'feature:cache must hash in full and refuse the changed module');
    }
}
