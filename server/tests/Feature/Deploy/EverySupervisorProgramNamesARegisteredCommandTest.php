<?php

namespace Tests\Feature\Deploy;

use Illuminate\Support\Facades\Artisan;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * A supervisor program that runs `php artisan <command>` for a command nobody registered dies at once and supervisor starts it again every few
 * seconds: on one server `app:handling-room-stream-requests` did that 2598 times and filled the disk. Every command a program of an enabled
 * feature runs must be an Artisan command the booted app knows.
 *
 * The check is proven on fixture modules of the test's own, then run over the enabled modules of this tree (none on the base alone). That the
 * voice rooms ship their stream consumer is the voice rooms' own test.
 */
final class EverySupervisorProgramNamesARegisteredCommandTest extends TestCase
{
    /**
     * @param callable(string):bool $enabled is the module (folder name) installed and on
     * @return array<string, list<string>> the artisan commands each program file of an enabled module runs (queue workers are the framework's)
     */
    private function commandsByFile(string $modulesRoot, callable $enabled): array
    {
        $found = [];
        foreach (glob($modulesRoot . '/*/deploy/supervisor/*/*.conf') ?: [] as $file) {
            $module = basename(dirname($file, 4));
            if (! $enabled($module)) {
                continue;
            }
            foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
                if (preg_match('/^\s*command\s*=.*\bartisan\s+([a-z][\w:\-]*)/i', $line, $m) && ! str_starts_with($m[1], 'queue:')) {
                    $found[$module . '/' . basename($file)][] = $m[1];
                }
            }
        }

        return $found;
    }

    /** @return list<string> "<module>/<file> runs artisan <command>" for every command no provider registers */
    private function unregistered(array $programs): array
    {
        $known = array_keys(Artisan::all());
        $missing = [];
        foreach ($programs as $file => $commands) {
            foreach ($commands as $command) {
                if (! in_array($command, $known, true)) {
                    $missing[] = "{$file} runs artisan {$command}";
                }
            }
        }

        return $missing;
    }

    public function test_the_check_reads_the_programs_of_enabled_modules_only_and_names_a_command_nobody_registered(): void
    {
        $root = sys_get_temp_dir() . '/supervisor-programs-' . bin2hex(random_bytes(4));
        $files = [
            'Good/deploy/supervisor/app/worker.conf' => "[program:good]\ncommand=php /var/www/artisan feature:assets\n",
            'Good/deploy/supervisor/app/queue.conf' => "[program:queue]\ncommand=php /var/www/artisan queue:work --sleep=1\n",
            'Broken/deploy/supervisor/app/consumer.conf' => "[program:broken]\ncommand=php /var/www/artisan app:no-such-command-anywhere\n",
            'Off/deploy/supervisor/app/consumer.conf' => "[program:off]\ncommand=php /var/www/artisan app:also-not-registered\n",
        ];
        try {
            foreach ($files as $rel => $body) {
                @mkdir(dirname($root . '/' . $rel), 0777, true);
                file_put_contents($root . '/' . $rel, $body);
            }
            $programs = $this->commandsByFile($root, fn (string $module) => $module !== 'Off');

            $this->assertSame(['Broken/consumer.conf' => ['app:no-such-command-anywhere'], 'Good/worker.conf' => ['feature:assets']], $this->sorted($programs), 'a queue worker is the framework\'s, a module that is off runs nothing');
            $this->assertSame(['Broken/consumer.conf runs artisan app:no-such-command-anywhere'], $this->unregistered($programs));
        } finally {
            foreach (array_keys($files) as $rel) {
                @unlink($root . '/' . $rel);
            }
        }
    }

    public function test_every_command_a_program_of_an_enabled_feature_runs_is_registered(): void
    {
        $programs = $this->commandsByFile(base_path('Modules'), fn (string $module) => Module::has($module) && Module::isEnabled($module));

        $this->assertSame([], $this->unregistered($programs), 'these supervisor programs run a command no provider registers: supervisor restarts them forever');
    }

    private function sorted(array $programs): array
    {
        ksort($programs);

        return $programs;
    }
}
