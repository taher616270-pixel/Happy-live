<?php

namespace Modules\Chat\Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/** A visited page of a user carries no conversation fields (nothing in the app reads them) and does not go to the chat tables to count them. */
final class UserShowAsksNothingOfTheChatTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    public function test_a_visited_user_has_no_unread_count_and_the_chat_rooms_are_not_queried(): void
    {
        [$me, $other] = [$this->appUser(), $this->appUser()];
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs($me);

        DB::enableQueryLog();
        $response = $this->getJson('api/users/' . $other->id);
        $sql = array_column(DB::getQueryLog(), 'query');

        $response->assertOk();
        $this->assertArrayNotHasKey('unread_messages_count', (array) $response->json('data'));
        $this->assertSame([], array_values(array_filter($sql, fn (string $q) => str_contains($q, 'chat_rooms'))));
    }
}
