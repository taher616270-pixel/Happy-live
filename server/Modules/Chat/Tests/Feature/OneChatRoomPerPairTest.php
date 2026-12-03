<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Entities\ChatRoom;
use Tests\TestCase;

final class OneChatRoomPerPairTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Chat\Tests\Support\OpensChatSwitches;

    private function migration(): object
    {
        return require base_path('Modules/Chat/Database/Migrations/2026_11_10_000400_make_one_chat_room_per_pair.php');
    }

    public function test_the_database_refuses_a_second_room_for_the_same_two_people_whichever_is_first(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends']);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);
        ChatRoom::create(['user_id' => $b->id, 'user_id2' => $a->id, 'type' => 'friends']);
    }

    public function test_asking_for_the_room_of_a_pair_twice_gives_the_same_room_from_either_side(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();

        $first = ChatRoom::betweenOrCreate((int) $a->id, (int) $b->id);
        $second = ChatRoom::betweenOrCreate((int) $b->id, (int) $a->id);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, ChatRoom::where('pair_key', ChatRoom::pairKey((int) $a->id, (int) $b->id))->count());
    }

    public function test_the_loser_of_a_race_gets_the_room_the_winner_made_instead_of_an_error(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $winner = null;
        ChatRoom::creating(function (ChatRoom $room) use (&$winner, $a, $b) {
            if ($winner === null) {
                $winner = DB::table('chat_rooms')->insertGetId([
                    'user_id' => $b->id, 'user_id2' => $a->id, 'pair_key' => ChatRoom::pairKey((int) $a->id, (int) $b->id),
                    'type' => 'friends', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });

        $got = ChatRoom::betweenOrCreate((int) $a->id, (int) $b->id);

        $this->assertNotNull($winner, 'precondition: the other side created its room between our look and our insert');
        $this->assertSame((int) $winner, (int) $got->id);
        $this->assertSame(1, ChatRoom::where('pair_key', ChatRoom::pairKey((int) $a->id, (int) $b->id))->count());
    }

    public function test_the_ensure_endpoint_gives_one_room_when_asked_from_both_sides(): void
    {
        $this->giveTheChatItsPusherKeys();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        $a = User::factory()->create(['is_logout' => 0]);
        $b = User::factory()->create(['is_logout' => 0]);

        Sanctum::actingAs($a);
        $one = $this->postJson('api/Chat-room/ensure', ['user_id' => $b->id])->json('data.chat_room_id');
        Sanctum::actingAs($b);
        $two = $this->postJson('api/Chat-room/ensure', ['user_id' => $a->id])->json('data.chat_room_id');

        $this->assertNotEmpty($one);
        $this->assertSame($one, $two);
    }

    public function test_rooms_that_already_doubled_are_merged_into_the_oldest_with_their_messages_after_its_own(): void
    {
        Schema::table('chat_rooms', fn (Blueprint $t) => $t->dropUnique('uq_chat_rooms_pair'));
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $a = User::factory()->create();
        $b = User::factory()->create();
        try {
            $old = ChatRoom::create(['user_id' => $a->id, 'user_id2' => $b->id, 'type' => 'friends', 'last_seq' => 2]);
            $twin = ChatRoom::create(['user_id' => $b->id, 'user_id2' => $a->id, 'type' => 'friends', 'last_seq' => 2, 'pair_key' => null]);
            DB::table('chat_rooms')->whereIn('id', [$old->id, $twin->id])->update(['pair_key' => null]);

            $now = now();
            $ids = [];
            foreach ([[$old->id, 1, 'old-1'], [$old->id, 2, 'old-2'], [$twin->id, 1, 'twin-1'], [$twin->id, 2, 'twin-2']] as [$room, $seq, $key]) {
                $ids[$key] = DB::table('chat_messages')->insertGetId([
                    'chat_room_id' => $room, 'user_id' => $a->id, 'message' => $key, 'type' => 'message',
                    'status' => 'sent', 'server_seq' => $seq, 'client_key' => $key, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            $this->migration()->up();

            $this->assertSame(1, DB::table('chat_rooms')->whereIn('id', [$old->id, $twin->id])->count());
            $this->assertNotNull(DB::table('chat_rooms')->where('id', $old->id)->first());
            $seqs = DB::table('chat_messages')->where('chat_room_id', $old->id)->orderBy('server_seq')->pluck('message', 'server_seq')->all();
            $this->assertSame([1 => 'old-1', 2 => 'old-2', 3 => 'twin-1', 4 => 'twin-2'], $seqs);
            $this->assertSame(4, (int) DB::table('chat_rooms')->where('id', $old->id)->value('last_seq'));
            $this->assertSame(1, DB::table('chat_rooms_pair_merge_backup')->where('id', $twin->id)->count());
            $this->assertSame(2, DB::table('chat_messages_pair_merge_backup')->where('old_room_id', $twin->id)->count());
        } finally {
            DB::table('chat_messages')->whereIn('chat_room_id', [$old->id ?? 0, $twin->id ?? 0])->delete();
            DB::table('chat_rooms')->whereIn('id', [$old->id ?? 0, $twin->id ?? 0])->delete();
            DB::table('chat_rooms_pair_merge_backup')->whereIn('id', [$twin->id ?? 0])->delete();
            User::whereIn('id', [$a->id, $b->id])->delete();
            DB::table('chat_messages_pair_merge_backup')->whereIn('old_room_id', [$twin->id ?? 0])->delete();
            if (! collect(Schema::getIndexes('chat_rooms'))->contains(fn ($i) => $i['name'] === 'uq_chat_rooms_pair')) {
                Schema::table('chat_rooms', fn (Blueprint $t) => $t->unique('pair_key', 'uq_chat_rooms_pair'));
            }
        }
    }
}
