<?php

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class ChatUsersByMessagesTest extends TestCase
{
    use DatabaseTransactions;

    private function message(int $userId, int $roomId, string $status, $at): void
    {
        DB::table('chat_messages')->insert([
            'chat_room_id' => $roomId, 'user_id' => $userId, 'message' => 'x', 'status' => $status, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    public function test_the_chat_fills_the_place(): void
    {
        $entry = \App\Admin\Support\PanelSlots::get('users.scope', 'chat_messages');

        $this->assertNotNull($entry);
        $this->assertSame(['users', 'portal-users'], $entry['screens']);
    }

    private function narrowedIds(array $query, string $screen, array $ids): array
    {
        $q = User::query()->whereIn('id', $ids);
        app(\App\Admin\Support\UserGridScopes::class)->apply($q, \Illuminate\Http\Request::create('/', 'GET', $query), $screen);

        return $q->pluck('id')->all();
    }

    public function test_each_screen_keeps_its_own_meaning(): void
    {
        $sender = User::factory()->create();
        $silent = User::factory()->create();
        $room = (int) DB::table('chat_rooms')->insertGetId(['user_id' => $sender->id, 'user_id2' => $silent->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->message($sender->id, $room, 'seen', now());
        $both = [$sender->id, $silent->id];

        $this->assertSame([$sender->id], $this->narrowedIds(['messages' => 'today'], 'portal-users', $both), 'the position portals count every status');
        $this->assertSame([], $this->narrowedIds(['messages' => 'today'], 'users', $both), 'the users grid counts only status `sent`');
        $this->assertSame([$sender->id], $this->narrowedIds(['messages' => 'month'], 'portal-users', $both));
        $this->assertSame([$sender->id], $this->narrowedIds(['sent_messages' => 1], 'users', $both));
        $this->assertSame([$silent->id], $this->narrowedIds(['never_send' => 1], 'users', $both));
        $this->assertEqualsCanonicalizing($both, $this->narrowedIds(['messages' => 'anything else'], 'users', $both), 'an unknown kind leaves the query whole');
        $this->assertEqualsCanonicalizing($both, $this->narrowedIds(['never_send' => 1], 'a-list-the-chat-does-not-take', $both));
    }

    public function test_without_the_chat_the_list_is_left_whole(): void
    {
        \App\Admin\Support\PanelSlots::flush();
        $q = User::query();
        $before = $q->toSql();

        app(\App\Admin\Support\UserGridScopes::class)->apply($q, \Illuminate\Http\Request::create('/', 'GET', ['never_send' => 1]), 'users');

        $this->assertSame($before, $q->toSql());
    }
}
