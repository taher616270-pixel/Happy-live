<?php

namespace Modules\VoiceRooms\Tests\Feature\Deploy;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The rooms ship their stream consumer as a supervisor program (deploy/supervisor/jobs/stream-handling.conf). A program that runs a command
 * nobody registered dies at once and supervisor starts it again every few seconds: on appgo-dev `app:handling-room-stream-requests` did that
 * 2598 times and filled the disk. The base proves the general check on fixture modules; that the rooms' program names
 * their own registered command is this test, moved from the base.
 */
final class RoomsStreamConsumerIsARegisteredCommandTest extends TestCase
{
    /** @return list<string> the artisan commands the program runs (queue workers are the framework's) */
    private function commands(string $file): array
    {
        $found = [];
        foreach (file($file, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (preg_match('/^\s*command\s*=.*\bartisan\s+([a-z][\w:\-]*)/i', $line, $m) && ! str_starts_with($m[1], 'queue:')) {
                $found[] = $m[1];
            }
        }

        return $found;
    }

    public function test_the_rooms_stream_consumer_runs_a_registered_command(): void
    {
        $file = module_path('VoiceRooms', 'deploy/supervisor/jobs/stream-handling.conf');
        $this->assertFileExists($file);

        $this->assertSame(['app:handling-room-stream-requests'], $this->commands($file));
        $this->assertArrayHasKey('app:handling-room-stream-requests', Artisan::all());
    }

    public function test_every_program_of_the_rooms_runs_a_registered_command(): void
    {
        $known = Artisan::all();
        $programs = glob(module_path('VoiceRooms', 'deploy/supervisor/*/*.conf')) ?: [];
        $this->assertNotEmpty($programs);

        foreach ($programs as $file) {
            foreach ($this->commands($file) as $command) {
                $this->assertArrayHasKey($command, $known, basename($file) . " runs artisan {$command}, which no provider registers");
            }
        }
    }
}
