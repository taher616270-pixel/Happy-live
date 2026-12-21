<?php

namespace Tests\Feature\Deploy;

use Illuminate\Support\Facades\Artisan;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * A supervisor program that runs `php artisan <command>` for a command nobody registered dies at once and supervisor starts it again every few
 * seconds: on appgo-test `app:handling-room-stream-requests` did that 2598 times and filled the disk. Every command a program of an enabled
 * feature runs must be an Artisan command the booted app knows.
 */
final class EverySupervisorProgramNamesARegisteredCommandTest extends TestCase
{
    /** @return array<string, list<string>> the artisan commands each program file of an enabled module runs (queue workers are the framework's) */
    private function commandsByFile(): array
    {
        $found = [];
        foreach (glob(base_path('Modules/*/deploy/supervisor/*/*.conf')) ?: [] as $file) {
            $module = basename(dirname($file, 4));
            if (! Module::has($module) || ! Module::isEnabled($module)) {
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

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_every_command_a_program_of_an_enabled_feature_runs_is_registered(): void
    {
        $known = array_keys(Artisan::all());
        $programs = $this->commandsByFile();
        if ($programs === []) {
            $this->markTestSkipped('no enabled feature has a supervisor program in this installation: nothing runs, so nothing can be missing');
        }

        foreach ($programs as $file => $commands) {
            foreach ($commands as $command) {
                $this->assertContains($command, $known, "$file runs `artisan $command`, which no provider registers");
            }
        }
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_rooms_stream_consumer_is_one_of_them(): void
    {
        if (! Module::has('VoiceRooms') || ! Module::isEnabled('VoiceRooms')) {
            $this->markTestSkipped('needs the VoiceRooms feature installed');
        }

        $this->assertSame(['app:handling-room-stream-requests'], $this->commandsByFile()['VoiceRooms/stream-handling.conf'] ?? []);
        $this->assertArrayHasKey('app:handling-room-stream-requests', Artisan::all());
    }
}
