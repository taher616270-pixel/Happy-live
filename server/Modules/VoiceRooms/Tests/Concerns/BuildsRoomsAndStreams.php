<?php

namespace Modules\VoiceRooms\Tests\Concerns;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Room fixtures for a test: a room row, the stream engine's fake, a stream token and entering a room.
 */
trait BuildsRoomsAndStreams
{
    protected function roomOwnedBy(User $owner, array $attributes = []): int
    {
        return (int) DB::table('rooms')->insertGetId(array_merge([
            'uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-123-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'sort_num' => 0,
            'total_game_coins' => 0, 'is_show_pk' => 0, 'writing_disabled' => 0,
            'is_pk_custom' => 0, 'is_live' => 1, 'is_comment_closed' => 0,
            'type' => 'audio', 'created_at' => now(), 'updated_at' => now(),
        ], $attributes));
    }

    protected function fakeStreamEngine(): void
    {
        // the rooms keep their engine credentials in their own settings (voice_rooms.utd_stream.*)
        (new \App\Services\SettingsService())->set('voice_rooms.utd_stream.app_id', 'qa-app');
        (new \App\Services\SettingsService())->set('voice_rooms.utd_stream.server_secret', 'qa-secret');
        (new \App\Services\SettingsService())->set('voice_rooms.utd_stream.base_url', 'https://engine.qa.invalid/api/v1');
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Http::fake(['*' => \Illuminate\Support\Facades\Http::response(['token' => 'qa-token', 'ok' => true], 200)]);
    }

    protected function mintStreamToken(User $user, int $roomId)
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        return $this->postJson('/api/stream/token', ['room_name' => (string) $roomId, 'service' => 'rooms']);
    }

    protected function enterRoom(User $user, int $roomId)
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        return $this->postJson('/api/rooms/enter_room', ['room_id' => $roomId]);
    }
}
