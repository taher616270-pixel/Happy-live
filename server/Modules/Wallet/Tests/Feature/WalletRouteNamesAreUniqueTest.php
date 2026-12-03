<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Tests\TestCase;

/**
 * A route name is used once: `php artisan route:cache` refuses a second route with a name another one holds, and a buyer who caches his routes stops there.
 * The wallet's `admin.withdrawals.approve` / `.reject` (the user withdrawals queue) was also the name of the same two routes of the Withdrawal add-on, so any
 * server with both features could not cache. The composition here is the wallet with the add-on, in a child process with its own statuses file and its own routes (TestCase::childCacheEnv: no drive letter)
 * cache path (the real bootstrap/cache is not touched).
 */
class WalletRouteNamesAreUniqueTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/wallet-route-names-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    /** @return array{0:int,1:string} */
    private function child(array $args, array $modules): array
    {
        $map = \App\Features\ModuleStatuses::allOff(base_path('Modules'));
        foreach ($modules as $module) {
            $map[$module] = true;
        }
        $statuses = $this->dir . '/modules_statuses.json';
        file_put_contents($statuses, json_encode((object) $map));
        $env = array_merge(getenv(), [
            ...$this->childCacheEnv(),
            'MODULES_STATUSES_FILE' => $statuses,
            'APP_ENV' => 'testing',
            'CACHE_DRIVER' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ]);
        $p = proc_open([PHP_BINARY, '-d', 'memory_limit=2G', 'artisan', ...$args], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
        $this->assertIsResource($p);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return [proc_close($p), (string) preg_replace('/\e\[[0-9;]*m/', '', $out)];
    }

    public function test_the_wallet_with_its_withdrawal_add_on_caches_its_routes(): void
    {
        [$code, $out] = $this->child(['route:cache'], ['Wallet', 'Withdrawal']);

        $this->assertSame(0, $code, 'route:cache: ' . substr($out, -600));
        $this->assertFileExists($this->childCacheDir() . '/routes.php');
    }

    public function test_no_route_of_the_wallet_alone_shares_its_name(): void
    {
        [$code, $out] = $this->child(['route:cache'], ['Wallet']);

        $this->assertSame(0, $code, 'route:cache: ' . substr($out, -600));
    }
}
