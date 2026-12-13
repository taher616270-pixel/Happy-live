<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Targets;

use Illuminate\Support\Facades\Artisan;
use Modules\AgencyApp\Console\CloseTargetWindow;
use Tests\TestCase;

/**
 * The slug `targets` owns the artisan namespace `targets:`, so the command of the agencies engine is `agencies:close-target-window`.
 * The old name `targets:close-window` is an alias of it (cron lines and runbooks keep working) and is not a command of the `targets`
 * namespace (ArtisanNamespaces skips aliases), so the targets add-on can be installed on a server that still has the alias.
 */
final class CloseTargetWindowKeepsItsOldNameTest extends TestCase
{
    public function test_both_names_run_the_same_command(): void
    {
        $all = Artisan::all();

        $this->assertInstanceOf(CloseTargetWindow::class, $all['agencies:close-target-window']);
        $this->assertSame($all['agencies:close-target-window'], $all['targets:close-window']);
        $this->assertSame(['targets:close-window'], $all['agencies:close-target-window']->getAliases());
    }

    public function test_the_schedule_uses_the_new_name(): void
    {
        $commands = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())->map(fn ($e) => (string) $e->command)->implode("\n");

        $this->assertStringContainsString('agencies:close-target-window', $commands);
        $this->assertStringNotContainsString('targets:close-window', $commands);
    }
}
