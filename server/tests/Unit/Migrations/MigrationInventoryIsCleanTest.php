<?php

namespace Tests\Unit\Migrations;

use PHPUnit\Framework\TestCase;

/**
 * tools/migrations/inventory.php is the guard that no migration is edited after it ran and none is added unrecorded. It was only ever run by
 * hand, so a batch could merge with it red (11-08: 10 problems). This runs it with the suite, so the merge gate sees it.
 */
final class MigrationInventoryIsCleanTest extends TestCase
{
    public function test_the_migration_inventory_check_is_clean(): void
    {
        $root = dirname(__DIR__, 3);
        $process = proc_open([PHP_BINARY, $root . '/tools/migrations/inventory.php'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $root);
        $this->assertIsResource($process);
        $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        $code = proc_close($process);

        $this->assertSame(0, $code, "tools/migrations/inventory.php reports problems (a new migration is recorded with `php tools/migrations/inventory.php --write`; one that already ran is never edited):\n" . $out);
    }
}
