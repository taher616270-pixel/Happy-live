<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The wallet is on disk but its module is NOT enabled (modules_statuses: Wallet = false, the state after `feature:remove wallet`, which keeps the data):
 * its provider is not loaded, so the call `wallet.forfeit_account` is not even registered. The command that removes the accounts whose restore period is over
 * must NOT go on with the removal: the balances of those accounts would vanish with no ledger line. A real child process with its own statuses file, real
 * committed rows (put back by the test base).
 */
final class AccountForfeitModuleOffTest extends TestCase
{
    private ?int $userId = null;

    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/wallet-off-' . bin2hex(random_bytes(4));
        mkdir($this->dir, 0777, true);
        $statuses = json_decode((string) file_get_contents((string) (getenv('MODULES_STATUSES_FILE') ?: base_path('modules_statuses.json'))), true);
        $statuses['Wallet'] = false;
        file_put_contents($this->dir . '/modules_statuses.json', json_encode($statuses));
        $this->userId = DB::table('users')->insertGetId([
            'name' => 'off-' . uniqid(), 'uid' => 'OFF' . random_int(1000000, 9999999), 'coin_balance' => 5000, 'exchange_diamonds' => 20000,
            'deleted_at' => now()->subDays(61), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        if ($this->userId) {
            DB::table('users')->where('id', $this->userId)->delete();
        }
        @unlink($this->dir . '/modules_statuses.json');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function runCommand(string $statusesFile): array
    {
        $process = new Process([PHP_BINARY, base_path('artisan'), 'users:delete-trashed-users'], base_path(), [
            'DB_DATABASE' => (string) DB::connection()->getDatabaseName(),
            'APP_ENV' => 'testing',
            'MODULES_STATUSES_FILE' => $statusesFile,
        ], null, 300);
        $process->run();

        return [$process->getExitCode() ?? 1, $process->getOutput() . $process->getErrorOutput()];
    }

    public function test_with_the_wallet_module_not_enabled_no_account_is_removed_and_its_balances_stay(): void
    {
        [, $out] = $this->runCommand($this->dir . '/modules_statuses.json');

        $row = DB::table('users')->where('id', $this->userId)->first();
        $this->assertNotNull($row, 'the account was removed with its balances and no record: ' . $out);
        $this->assertSame([5000, 20000], [(int) $row->coin_balance, (int) $row->exchange_diamonds]);
        $this->assertStringContainsString('switched off', $out);
    }
}
