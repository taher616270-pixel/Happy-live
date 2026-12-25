<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use App\Support\EffectSwitches;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * The guard of an old defect, kept where the answer is built (the room effects: `change_room_effect` and POST change-room-effect). The
 * entrance switch's column was dropped and its key left the answer; the app reads a missing key as OFF, so the entrance effect closed for
 * everybody. Whoever owns the switch, the answer of the rooms must carry `show_entrance`, ON for a user who changed nothing, and the route
 * must flip it.
 */
#[Group('needs:Gifts')]
final class RoomEffectEntranceSwitchTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(EffectSwitches::has('show_entrance'), 'the gifts add-on is installed (needs:Gifts) and registers the entrance switch: the answer of the rooms must carry it');
    }

    private function answer(User $user): array
    {
        return UserPayload::extras($user, 'my_data', $user)['change_room_effect']->resolve();
    }

    public function test_a_new_user_answers_the_entrance_switch_on(): void
    {
        $answer = $this->answer(User::factory()->create());

        $this->assertArrayHasKey('show_entrance', $answer, 'the key left the answer and the app reads a missing key as OFF');
        $this->assertTrue($answer['show_entrance']);
    }

    public function test_change_room_effect_flips_the_entrance_switch_off_and_on(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/change-room-effect', ['key' => 'show_entrance'])->assertOk();
        $this->assertFalse($this->answer($user->fresh())['show_entrance']);
        $this->assertSame(0, (int) DB::table('user_settings')->where('user_id', $user->id)->value('show_entrance'));

        $this->postJson('/api/change-room-effect', ['key' => 'show_entrance'])->assertOk();
        $this->assertTrue($this->answer($user->fresh())['show_entrance']);
    }
}
