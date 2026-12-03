<?php

namespace Tests\Feature\Notifications;

use App\Helpers\Common;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Services\UserCounterServices;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The unread badge (system_message) is the number of rows the list (GET community/notifications?type=1) shows unread, and POST read_all
 * brings it to zero. Reading the list moves nothing. A row with no title (it was written with a text that filled to nothing) is listed
 * with its body as the title, so it is a row the user sees, not one that only the badge counts.
 */
class InboxBadgeIsTheListUnreadTest extends TestCase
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

    private function row(User $u, string $title, string $body = 'body'): int
    {
        return (int) OfficialMessage::query()->create(['user_id' => $u->id, 'type' => 1, 'title' => $title, 'title_ar' => $title, 'content' => $body])->id;
    }

    private function badge(User $u): int
    {
        return (new UserCounterServices)->getUserCountsV2($u, ['system_message'])['system_message'];
    }

    /** @return list<array<string,mixed>> */
    private function list(User $u): array
    {
        Sanctum::actingAs($u);
        $json = $this->getJson('/api/community/notifications?type=1')->assertOk()->json('data');

        return $json['data'] ?? $json;
    }

    public function test_the_badge_equals_the_unread_rows_of_the_list_even_the_untitled_ones(): void
    {
        $u = User::factory()->create();
        $this->row($u, 'one');
        $this->row($u, '', 'Sam sent you a friend request');
        $this->row($u, '', 'Sam accepted your friend request');

        $rows = $this->list($u);
        $unread = count(array_filter($rows, fn ($r) => ! $r['is_read']));

        $this->assertSame(3, $unread);
        $this->assertSame($unread, $this->badge($u), 'the badge is the list count');
        $titles = array_column($rows, 'title');
        $this->assertContains('Sam sent you a friend request', $titles, 'an untitled row is listed with its body as the title');
        $this->assertContains('Sam accepted your friend request', $titles);
        foreach ($titles as $t) {
            $this->assertNotSame('', trim((string) $t));
        }
    }

    public function test_opening_the_list_moves_nothing_and_read_all_zeroes_the_badge(): void
    {
        $u = User::factory()->create();
        $this->row($u, 'a');
        $this->row($u, 'b');

        $this->list($u);
        $this->list($u);
        $this->assertSame(2, $this->badge($u), 'a GET marks nothing');

        $this->postJson('/api/community/notifications/read_all')->assertOk();

        $this->assertSame(0, $this->badge($u));
        $this->assertSame(0, count(array_filter($this->list($u), fn ($r) => ! $r['is_read'])));
    }

    public function test_one_read_row_drops_the_badge_by_one(): void
    {
        $u = User::factory()->create();
        $id = $this->row($u, 'a');
        $this->row($u, 'b');
        Sanctum::actingAs($u);

        $this->postJson("/api/community/notifications/{$id}/read")->assertOk();

        $this->assertSame(1, $this->badge($u));
    }

    public function test_rows_before_the_old_seen_until_moment_are_read_in_the_list_and_the_badge(): void
    {
        $u = User::factory()->create();
        $old = $this->row($u, 'old');
        DB::table('official_messages')->where('id', $old)->update(['created_at' => now()->subDays(3)]);
        DB::table('user_counters')->insert(['user_id' => $u->id, 'type' => 'system_message', 'date' => now()->subDay(), 'created_at' => now(), 'updated_at' => now()]);
        $this->row($u, 'new');

        $rows = collect($this->list($u))->keyBy('title');

        $this->assertTrue((bool) $rows['old']['is_read']);
        $this->assertFalse((bool) $rows['new']['is_read']);
        $this->assertSame(1, $this->badge($u));
    }

    public function test_another_users_rows_and_a_broadcast_row_are_counted_as_the_list_shows_them(): void
    {
        $u = User::factory()->create();
        $other = User::factory()->create();
        $this->row($other, 'not mine');
        Common::sendOfficialMessage(0, 'for everybody', 'all', 1);

        $this->assertSame(
            count(array_filter($this->list($u), fn ($r) => ! $r['is_read'])),
            $this->badge($u)
        );
    }
}
