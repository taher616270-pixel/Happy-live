<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * POST /api/change-room-effect flips ONE column of the caller's user_settings row, named by `key`. The key used to be taken as it came:
 * `user_id`, `id`, `hide_chat` or `show_invite_code` (the panel's switches) flipped too, and an unknown name was a 500. Only the three
 * room-effect switches may be flipped by the person.
 */
final class RoomEffectSwitchTakesOnlyItsOwnKeysTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        // the switches belong to the gifts, the store's entrance and the banners; the route is this feature's, so the test names the one it flips
        \App\Support\EffectSwitches::register('show_git', 'gifts');
    }

    private function row(User $user): array
    {
        return (array) DB::table('user_settings')->where('user_id', $user->id)->first();
    }

    private function flip(User $user, mixed $key)
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($user);

        return $this->postJson('/api/change-room-effect', ['key' => $key]);
    }

    public function test_a_key_that_is_not_a_room_effect_switch_is_refused_and_changes_nothing(): void
    {
        $user = User::factory()->create();
        $before = $this->row($user);
        $this->assertNotSame([], $before, 'the signup writes the settings row');

        foreach (['user_id', 'id', 'hide_chat', 'show_invite_code', 'no_such_column', ''] as $key) {
            $this->flip($user, $key)->assertStatus(422);
            $this->assertSame($before, $this->row($user), "key '{$key}' changed the row");
        }
    }

    public function test_a_room_effect_switch_still_flips(): void
    {
        $user = User::factory()->create();
        $before = (int) $this->row($user)['show_git'];

        $this->flip($user, 'show_git')->assertOk();

        $this->assertSame($before === 1 ? 0 : 1, (int) $this->row($user)['show_git']);
    }
}
