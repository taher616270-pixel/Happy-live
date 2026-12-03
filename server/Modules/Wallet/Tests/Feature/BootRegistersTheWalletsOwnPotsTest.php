<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use Tests\TestCase;

/**
 * A process that booted the wallet alone (a queue worker, a command) has the wallet's own dollar pots, `user` and `agency`, in the registry of the base, and the
 * wallet's name of the refusal of a spend catches a throw by the base's name. Both are done by the wallet's provider at boot: a provider that forgets either one
 * is caught here, in a clean process, where no test and no other provider has done it first.
 */
final class BootRegistersTheWalletsOwnPotsTest extends TestCase
{
    public function test_a_clean_process_with_the_wallet_alone_has_its_pots_and_its_catch(): void
    {
        $statuses = sys_get_temp_dir() . '/wallet-boot-' . bin2hex(random_bytes(4)) . '.json';
        $map = \App\Features\ModuleStatuses::allOff(base_path('Modules'));
        $map['Wallet'] = true;
        file_put_contents($statuses, json_encode((object) $map));
        $env = array_merge(getenv(), [...$this->childCacheEnv(), 'MODULES_STATUSES_FILE' => $statuses, 'APP_ENV' => 'testing', 'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'QUEUE_CONNECTION' => 'sync']);
        try {
            $p = proc_open([PHP_BINARY, base_path('Modules/Wallet/Tests/Support/boot_probe.php')], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, base_path(), $env);
            $this->assertIsResource($p);
            $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($p);
        } finally {
            @unlink($statuses);
        }

        $answer = json_decode(trim((string) preg_replace('/^.*\R(?=\{)/s', '', $out)), true);
        $this->assertIsArray($answer, 'the probe answered: ' . substr($out, -400));
        $this->assertSame(['user', 'agency'], $answer['kinds'], 'the wallet registered its own two kinds at boot');
        $this->assertTrue($answer['caught_by_the_wallet_name'], 'the wallet\'s name of the refusal is loaded at boot, so its catch sees the base\'s throw');
        $this->assertSame(__('wallet::api_responses.insufficient_balance'), $answer['empty_message'], 'the wallet gave its translated sentence to the base at boot');
    }
}
