<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The rooms ship no command that tries them out: one that makes users, or acts as the users of the server, would spend their coins on a
 * server that is in use. A tool like that lives outside the package.
 */
final class NoTryOutCommandShipsTest extends TestCase
{
    private const TRY_OUT = '/(^|[:_-])(sim|simulate|simulation|demo|fake|dummy|bot|bots|stress|load-?test|bench|benchmark|sandbox|test)([:_-]|$)/';

    /** @return list<string> the names of the commands the rooms register */
    private function commands(): array
    {
        $own = array_filter(Artisan::all(), static fn (object $command): bool => str_starts_with($command::class, 'Modules\\VoiceRooms\\'));

        return array_values(array_map(static fn ($command): string => (string) $command->getName(), $own));
    }

    public function test_the_rooms_register_no_command_that_tries_them_out(): void
    {
        $names = $this->commands();

        $this->assertContains('rooms:sync-occupancy', $names, 'the commands of the rooms are read');
        $this->assertSame([], array_values(preg_grep(self::TRY_OUT, $names)));
    }

    public function test_the_rule_knows_a_try_out_command_by_its_name(): void
    {
        $names = ['sim:engine', 'sim:activity', 'rooms:load-test', 'rooms:fake-users', 'rooms:sync-occupancy', 'rooms:probe-seat-mirror', 'update-room-user-now:cron'];

        $this->assertSame(['sim:engine', 'sim:activity', 'rooms:load-test', 'rooms:fake-users'], array_values(preg_grep(self::TRY_OUT, $names)));
    }
}
