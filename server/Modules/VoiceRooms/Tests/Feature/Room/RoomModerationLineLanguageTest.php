<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Jobs\PushStreamDataJob;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#121.
 *
 * The room line announcing a kick or a ban was built with
 * __('voicerooms::api.blockRoom' | 'api.permanentBanRoom', ..., 'ar'): Arabic on every
 * client, whatever language the room speaks. It now follows the language of
 * the request that performed the action (X-localization), like every other
 * API text.
 */
class RoomModerationLineLanguageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_kick_is_announced_in_the_moderators_language(): void
    {
        $line = $this->moderate('kick', 'en');

        $this->assertStringContainsString('expelled', $line);
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $line, 'the kick line is still Arabic');
    }

    public function test_a_ban_is_announced_in_the_moderators_language(): void
    {
        $line = $this->moderate('ban', 'en');

        $this->assertStringContainsString('permanently banned', $line);
        $this->assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $line, 'the ban line is still Arabic');
    }

    public function test_an_arabic_moderator_still_gets_arabic(): void
    {
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $this->moderate('kick', 'ar'));
    }

    private function moderate(string $type, string $language): string
    {
        Bus::fake([PushStreamDataJob::class]);

        $owner = $this->user('karim-owner');
        $target = $this->user('karim-target');
        $roomId = (int) DB::table('rooms')->insertGetId([
            'numid' => random_int(100000, 999999), 'uid' => $owner->id, 'room_name' => 'karim-room-' . uniqid(),
            'type' => 'audio', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $token = $owner->createToken('karim')->plainTextToken;
        Cache::forget('latest_token_id_' . $owner->id);

        $this->withHeaders(['Authorization' => 'Bearer ' . $token, 'X-localization' => $language])
            ->postJson('/api/rooms/kick_out_of_room', [
                'room_id' => $roomId, 'user_id' => $target->id, 'type' => $type, 'minutes' => 5,
            ])
            ->assertOk();

        $lines = [];
        Bus::assertDispatched(PushStreamDataJob::class, function (PushStreamDataJob $job) use (&$lines) {
            $payload = json_decode((new \ReflectionProperty($job, 'payload'))->getValue($job), true);
            if (($payload['Action'] ?? null) === 'SendBroadcastMessage') {
                $lines[] = (string) $payload['MessageContent'];
            }

            return true;
        });

        $this->assertCount(1, $lines, 'no room line was broadcast');

        return $lines[0];
    }

    private function user(string $name): User
    {
        return User::factory()->create([
            'name' => $name . '-' . uniqid(),
            'uid' => (string) random_int(10000000, 99999999),
        ]);
    }
}
