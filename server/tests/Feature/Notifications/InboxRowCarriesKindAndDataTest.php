<?php

namespace Tests\Feature\Notifications;

use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notifier;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The app routes a row of the bell by what it is about (a friend request shows Accept / Decline): GET community/notifications gives every row
 * `kind` (the event key Notifier::send was called with) and `data` (a map of what the push carried). A row written before them: null kind, empty map.
 */
class InboxRowCarriesKindAndDataTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Cache::flush();
        NotificationTypes::flush();
        NotificationTemplates::plantBase();
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    /** @return array<int, array<string, mixed>> */
    private function rows(User $u): array
    {
        Sanctum::actingAs($u);
        $json = $this->getJson('/api/community/notifications?type=1')->assertOk()->json('data');

        return $json['data'] ?? $json;
    }

    public function test_a_row_sent_by_the_notifier_gives_back_its_event_key_and_its_data_map(): void
    {
        $u = User::factory()->create(['lan' => 'en', 'name' => 'Sama']);

        Notifier::send('account_banned', $u, ['hours' => 5], ['data' => ['request_id' => '77', 'from_user_id' => '9']]);

        $row = $this->rows($u)[0];
        $this->assertSame('account_banned', $row['kind']);
        $this->assertSame(['request_id' => '77', 'from_user_id' => '9'], $row['data']);
        foreach (['id', 'title', 'content', 'type', 'is_read', 'notification_type'] as $existing) {
            $this->assertArrayHasKey($existing, $row, "the key $existing keeps its name");
        }
    }

    public function test_a_row_without_data_gives_an_empty_map_not_a_list_and_an_old_row_has_a_null_kind(): void
    {
        $u = User::factory()->create(['lan' => 'en']);
        Notifier::send('account_banned', $u, ['hours' => 5]);
        OfficialMessage::query()->create(['user_id' => $u->id, 'title' => 'old', 'content' => 'old row', 'type' => 1]);

        Sanctum::actingAs($u);
        $raw = $this->getJson('/api/community/notifications?type=1')->assertOk()->getContent();
        $rows = collect($this->rows($u))->keyBy('title');

        $this->assertNull($rows['old']['kind']);
        $this->assertSame([], $rows['old']['data']);
        $this->assertStringContainsString('"data":{}', $raw, 'an empty data is a JSON object (a Map in the app), never []');
        $this->assertStringNotContainsString('"data":[]', $raw);
    }
}
