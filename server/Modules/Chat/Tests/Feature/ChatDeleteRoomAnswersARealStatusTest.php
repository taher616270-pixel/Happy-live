<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatRoom;
use Tests\TestCase;

final class ChatDeleteRoomAnswersARealStatusTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->giveTheChatItsPusherKeys();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
    }

    public function test_deleting_a_conversation_that_is_not_there_is_a_404_with_a_translated_sentence(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $stranger = User::factory()->create(['is_logout' => 0]);
        Sanctum::actingAs($me);

        $this->deleteJson('api/Chat-room/' . $stranger->id, [], ['X-localization' => 'ar'])
            ->assertStatus(404)
            ->assertJsonPath('message', 'المحادثة غير موجودة');
    }

    public function test_deleting_a_conversation_that_is_there_is_a_200(): void
    {
        $me = User::factory()->create(['is_logout' => 0]);
        $other = User::factory()->create(['is_logout' => 0]);
        ChatRoom::create(['user_id' => $me->id, 'user_id2' => $other->id, 'type' => 'friends']);
        Sanctum::actingAs($me);

        $this->deleteJson('api/Chat-room/' . $other->id)->assertOk()->assertJsonPath('status', 200);
    }
}
