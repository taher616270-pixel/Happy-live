<?php

declare(strict_types=1);

namespace Tests\Feature\Sync;

use App\Console\Commands\SyncingMigrateCommand;
use Illuminate\Contracts\Events\Dispatcher;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * `migrate` on an existing install ends with the sync; when the sync fails the command must exit non-zero (a deploy gate reads the code),
 * and its message says the migrations stay applied.
 */
final class MigrateExitCodeAfterSyncTest extends TestCase
{
    /** @return array{0:int,1:string,2:int} exit code, output, how many times the sync ran */
    private function runCommand(bool $sync, int $migrateExit, array|\Throwable $syncResult): array
    {
        $cmd = new class($this->app->make('migrator'), $this->app->make(Dispatcher::class), $sync, $migrateExit, $syncResult) extends SyncingMigrateCommand {
            public int $syncRuns = 0;

            public function __construct($migrator, $dispatcher, private bool $sync, private int $migrateExit, private array|\Throwable $syncResult)
            {
                parent::__construct($migrator, $dispatcher);
            }

            protected function shouldSync(): bool
            {
                return $this->sync;
            }

            protected function migrate(): int
            {
                return $this->migrateExit;
            }

            protected function runSync(callable $say): array
            {
                $this->syncRuns++;
                if ($this->syncResult instanceof \Throwable) {
                    throw $this->syncResult;
                }

                return $this->syncResult;
            }
        };
        $cmd->setLaravel($this->app);
        $out = new BufferedOutput();
        $code = $cmd->run(new ArrayInput([]), $out);

        return [$code, $out->fetch(), $cmd->syncRuns];
    }

    public function test_a_failed_sync_makes_migrate_exit_non_zero_and_says_the_migrations_are_applied(): void
    {
        [$code, $out] = $this->runCommand(true, 0, ['ok' => false, 'failed' => ['seeders'], 'warnings' => []]);

        $this->assertNotSame(0, $code);
        $this->assertStringContainsString('seeders', $out);
        $this->assertStringContainsString('migrations ARE applied', $out);
    }

    public function test_a_sync_that_throws_makes_migrate_exit_non_zero(): void
    {
        [$code, $out] = $this->runCommand(true, 0, new \RuntimeException('boom'));

        $this->assertNotSame(0, $code);
        // the text of the exception goes to the log (#380), the operator reads its class
        $this->assertStringContainsString('RuntimeException', $out);
        $this->assertStringNotContainsString('boom', $out);
        $this->assertStringContainsString('migrations ARE applied', $out);
    }

    public function test_a_good_sync_exits_zero(): void
    {
        [$code, , $runs] = $this->runCommand(true, 0, ['ok' => true, 'failed' => [], 'warnings' => ['w']]);

        $this->assertSame(0, $code);
        $this->assertSame(1, $runs);
    }

    public function test_without_a_sync_the_exit_is_the_migrations_own(): void
    {
        [$ok, , $runsOk] = $this->runCommand(false, 0, ['ok' => false, 'failed' => ['x'], 'warnings' => []]);
        [$bad, , $runsBad] = $this->runCommand(false, 1, ['ok' => true, 'failed' => [], 'warnings' => []]);
        [$badWithSync, , $runsAfterFail] = $this->runCommand(true, 1, ['ok' => true, 'failed' => [], 'warnings' => []]);

        $this->assertSame(0, $ok);
        $this->assertSame(1, $bad);
        $this->assertSame(1, $badWithSync);
        $this->assertSame([0, 0, 0], [$runsOk, $runsBad, $runsAfterFail], 'no sync ran');
    }
}
