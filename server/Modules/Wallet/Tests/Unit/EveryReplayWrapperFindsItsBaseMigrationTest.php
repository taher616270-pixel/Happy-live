<?php

namespace Modules\Wallet\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * A wrapper migration that replays a base migration (BaseMigrationReplay::replay) loads the copy from its OWN module's Database/Replays,
 * then database/migrations, then any module's Database/Migrations. When a feature's tables move to another module the copies move with
 * them and the wrapper left behind requires a file that is not there: `migrate` dies on every fresh install.
 */
class EveryReplayWrapperFindsItsBaseMigrationTest extends TestCase
{
    public function test_every_wrapper_resolves_the_migration_it_replays(): void
    {
        $root = dirname(__DIR__, 4);
        $missing = [];
        foreach (glob($root . '/Modules/*/Database/Migrations/*.php') ?: [] as $wrapper) {
            if (! preg_match_all("/BaseMigrationReplay::replay\(\s*'([^']+)'/", (string) file_get_contents($wrapper), $m)) {
                continue;
            }
            $module = basename(dirname($wrapper, 3));
            foreach ($m[1] as $name) {
                if (is_file("{$root}/Modules/{$module}/Database/Replays/{$name}.php")
                    || is_file("{$root}/database/migrations/{$name}.php")
                    || glob("{$root}/Modules/*/Database/Migrations/{$name}.php")) {
                    continue;
                }
                $missing[] = "{$module}: " . basename($wrapper) . " replays {$name}";
            }
        }

        $this->assertSame([], $missing);
    }
}
