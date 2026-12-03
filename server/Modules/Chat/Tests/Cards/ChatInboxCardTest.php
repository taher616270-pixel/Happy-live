<?php

namespace Modules\Chat\Tests\Cards;

use Modules\Chat\Tests\Send\SendPathIntegrationTestCase;
use Modules\Chat\Contracts\ChatInbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

class ChatInboxCardTest extends SendPathIntegrationTestCase
{
    use \Modules\Chat\Tests\Support\RecordsPusherBatches;

    private function inbox(): ChatInbox
    {
        return $this->app->make(ChatInbox::class);
    }

    private function cardRow(int $id): ?object
    {
        return DB::table('chat_messages')->where('id', $id)->first();
    }

    private function plainMessage(string $type, string $body): int
    {
        return DB::table('chat_messages')->insertGetId(['chat_room_id' => 1, 'user_id' => 1, 'message' => $body, 'type' => $type, 'status' => 'sent', 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_send_card_creates_the_room_and_writes_the_card_like_cp_did(): void
    {
        Event::fake();
        $this->seedUser(1);
        $this->seedUser(2);
        $payload = ['id' => 55, 'title' => 'Couple', 'price' => 10, 'image' => 'a.png', 'status' => 0];

        $id = $this->inbox()->sendCard(1, 2, 'CP', $payload);

        $this->assertGreaterThan(0, $id);
        $room = DB::table('chat_rooms')->first();
        $this->assertSame(1, DB::table('chat_rooms')->count());
        $this->assertEqualsCanonicalizing([1, 2], [(int) $room->user_id, (int) $room->user_id2]);
        $row = $this->cardRow($id);
        $this->assertSame('CP', $row->type);
        $this->assertSame('sent', $row->status);
        $this->assertSame(json_encode($payload), $row->message);
        $this->assertSame(1, (int) $row->server_seq, 'servable by the sync fetch');
        $this->assertSame($id, (int) $room->last_message_id);
        $this->assertNotNull($room->last_message_at);
        $this->assertSame((string) $room->id, (string) DB::table('users')->where('id', 1)->value('current_room_chat'));
    }

    public function test_send_card_reuses_the_room_whichever_side_opened_it_and_advances_the_seq(): void
    {
        Event::fake();
        $this->seedUser(1);
        $this->seedUser(2);
        $room = $this->makeRoom(2, 1);

        $a = $this->inbox()->sendCard(1, 2, 'CP', ['id' => 1]);
        $b = $this->inbox()->sendCard(1, 2, 'CP', ['id' => 2]);

        $this->assertSame(1, DB::table('chat_rooms')->count());
        $this->assertSame($room, (int) $this->cardRow($a)->chat_room_id);
        $this->assertSame([1, 2], [(int) $this->cardRow($a)->server_seq, (int) $this->cardRow($b)->server_seq]);
        $this->assertSame($b, (int) DB::table('chat_rooms')->where('id', $room)->value('last_message_id'));
    }

    public function test_the_status_follows_where_the_receiver_is(): void
    {
        Event::fake();
        $this->seedUser(1);
        $this->seedUser(2);
        $this->seedUser(3);
        $this->seedUser(4);
        $room = $this->makeRoom(1, 2);
        DB::table('users')->where('id', 2)->update(['online' => 1, 'current_room_chat' => (string) $room]);
        DB::table('users')->where('id', 3)->update(['online' => 1, 'current_room_chat' => '999999']);

        $seen = $this->inbox()->sendCard(1, 2, 'CP', ['id' => 1]);
        $received = $this->inbox()->sendCard(1, 3, 'CP', ['id' => 1]);
        $sent = $this->inbox()->sendCard(1, 4, 'CP', ['id' => 1]);

        $this->assertSame('seen', $this->cardRow($seen)->status);
        $this->assertSame('received', $this->cardRow($received)->status);
        $this->assertSame('sent', $this->cardRow($sent)->status);
    }

    public function test_it_publishes_one_batch_of_two_events_to_the_receiver_after_the_commit_only(): void
    {
        $spy = $this->recordPusher();
        $this->actingAs($this->seedUser(1));
        $this->seedUser(2);

        DB::transaction(function () use ($spy) {
            $this->inbox()->sendCard(1, 2, 'CP', ['id' => 7]);
            $this->assertSame([], $spy->published(), 'nothing leaves before the commit');
        });

        $this->assertCount(1, $spy->batches);
        [$content, $signal] = $spy->batches[0];
        $this->assertSame('private-encrypted-chat.dm.1_2', $content['channel']);
        $this->assertSame('message', $content['name']);
        $this->assertSame('private-user.2', $signal['channel']);
        $this->assertSame('chat-updated', $signal['name']);
    }

    public function test_a_rollback_of_the_caller_leaves_no_card_no_room_and_no_broadcast(): void
    {
        $spy = $this->recordPusher();
        $this->seedUser(1);
        $this->seedUser(2);

        try {
            DB::transaction(function () {
                $this->inbox()->sendCard(1, 2, 'CP', ['id' => 7]);
                throw new \RuntimeException('caller failed');
            });
        } catch (\RuntimeException) {
        }

        $this->assertSame(0, DB::table('chat_messages')->count());
        $this->assertSame(0, DB::table('chat_rooms')->count());
        $this->assertSame([], $spy->published());
    }

    public function test_a_failing_broadcast_does_not_undo_or_fail_the_stored_card(): void
    {
        $spy = $this->recordPusher();
        $this->actingAs($this->seedUser(1));
        $this->seedUser(2);
        $failing = new class('key', 'secret', '1', ['cluster' => 'eu']) extends \Pusher\Pusher {
            public function triggerBatch(array $batch = [], bool $already_encoded = false): object
            {
                throw new \RuntimeException('broker down');
            }
        };
        app(\Illuminate\Broadcasting\BroadcastManager::class)->extend('recorded', fn () => new \Illuminate\Broadcasting\Broadcasters\PusherBroadcaster($failing));
        app(\Illuminate\Broadcasting\BroadcastManager::class)->purge('recorded');

        $reported = [];
        $handler = \Mockery::mock(\Illuminate\Contracts\Debug\ExceptionHandler::class);
        $handler->shouldReceive('report')->andReturnUsing(function ($e) use (&$reported) {
            $reported[] = $e->getMessage();
        });
        $this->app->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, $handler);

        $id = DB::transaction(fn () => $this->inbox()->sendCard(1, 2, 'CP', ['id' => 7]));

        $this->assertNotNull($this->cardRow($id));
        $this->assertSame(['broker down'], $reported, 'the failure is reported, not swallowed');
    }

    public function test_the_broadcast_is_rendered_with_the_senders_own_request_tz_and_carries_no_local_id(): void
    {
        \Carbon\Carbon::setTestNow('2026-06-15 12:00:00');
        $spy = $this->recordPusher();
        $this->actingAs($this->seedUser(1));
        $this->seedUser(2);
        request()->setUserResolver(fn () => \Illuminate\Support\Facades\Auth::user());
        request()->headers->set('tz', 'Asia/Tokyo');
        request()->merge(['local_id' => 'abc-1']);

        DB::transaction(fn () => $this->inbox()->sendCard(1, 2, 'CP', ['id' => 7]));

        $this->assertCount(1, $spy->batches);
        $sent = (object) $spy->batches[0][0]['data'];
        $this->assertFalse(property_exists($sent, 'local_id'), 'the app sends client_key, so the message does not answer a local_id back');
        $created = DB::table('chat_messages')->value('created_at');
        $this->assertSame(
            \Carbon\Carbon::parse($created, config('app.timezone'))->setTimezone('Asia/Tokyo')->format('H:i'),
            \Carbon\Carbon::parse($sent->created_at)->format('H:i'),
            'the time is in the sender tz'
        );
        \Carbon\Carbon::setTestNow();
    }

    public function test_an_unknown_receiver_or_sender_answers_null_and_leaves_nothing(): void
    {
        $this->seedUser(1);

        $this->assertNull(DB::transaction(fn () => $this->inbox()->sendCard(1, 404, 'CP', ['id' => 1])));
        $this->assertNull($this->inbox()->sendCard(404, 1, 'CP', ['id' => 1]), 'an unknown sender writes nothing either');

        $this->assertSame(0, DB::table('chat_rooms')->count());
    }

    public function test_update_card_touches_only_its_own_row_when_two_cards_share_a_room(): void
    {
        Event::fake();
        $this->seedUser(1);
        $this->seedUser(2);
        $first = $this->inbox()->sendCard(1, 2, 'CP', ['id' => 9, 'status' => 0]);
        $second = $this->inbox()->sendCard(1, 2, 'CP', ['id' => 10, 'status' => 0]);
        $secondBefore = $this->cardRow($second);

        $this->inbox()->updateCard($first, ['id' => 9, 'status' => 2]);

        $this->assertSame('{"id":9,"status":2}', $this->cardRow($first)->message);
        $this->assertEquals($secondBefore, $this->cardRow($second), 'the sibling card is untouched');
    }

    public function test_update_card_broadcasts_the_message_event_with_the_new_payload_to_the_room_channel(): void
    {
        $spy = $this->recordPusher();
        $this->actingAs($this->seedUser(2));
        $this->seedUser(1);
        $id = $this->inbox()->sendCard(1, 2, 'CP', ['id' => 9, 'status' => 0]);
        $spy->batches = [];

        DB::transaction(function () use ($id, $spy) {
            $this->inbox()->updateCard($id, ['id' => 9, 'status' => 1]);
            $this->assertCount(0, $spy->batches, 'nothing is published before the commit');
        });

        $this->assertCount(1, $spy->batches, 'the update is pushed live, after commit');
        $events = $spy->published();
        $this->assertCount(1, $events);
        $this->assertSame('message', $events[0]['name']);
        $this->assertSame('private-encrypted-chat.dm.1_2', $events[0]['channel']);
        $this->assertSame($id, $events[0]['data']['id']);
        $this->assertSame(['id' => 9, 'status' => 1], json_decode($events[0]['data']['message'], true));
    }

    public function test_a_card_of_any_type_gets_its_seq_and_pointers_and_broadcasts_after_commit(): void
    {
        $spy = $this->recordPusher();
        $this->actingAs($this->seedUser(1));
        $this->seedUser(2);

        $id = DB::transaction(fn () => $this->inbox()->sendCard(1, 2, 'invitation', ['target' => 55]));

        $row = $this->cardRow($id);
        $this->assertSame('invitation', $row->type);
        $this->assertSame('{"target":55}', $row->message);
        $this->assertSame(1, (int) $row->server_seq, 'the offline sync only returns rows with a server_seq');
        $this->assertSame($id, (int) DB::table('chat_rooms')->value('last_message_id'));
        $this->assertSame((int) DB::table('chat_rooms')->value('id'), (int) DB::table('users')->where('id', 1)->value('current_room_chat'), 'the sender is left standing in the new conversation');
        $this->assertCount(1, $spy->batches);
        $this->assertCount(2, $spy->published());
    }

    public function test_other_features_reach_the_cards_through_the_three_feature_calls(): void
    {
        Event::fake();
        $this->seedUser(1);
        $this->seedUser(2);
        $payload = ['id' => 7, 'status' => 0];

        $id = \App\Support\FeatureCalls::call('chat.send_card', 0, 1, 2, 'CP', $payload);

        $this->assertGreaterThan(0, $id);
        $this->assertSame($payload, \App\Support\FeatureCalls::call('chat.card', null, $id, 'CP'));
        $this->assertNull(\App\Support\FeatureCalls::call('chat.card', null, $id, 'other'));

        \App\Support\FeatureCalls::call('chat.update_card', null, $id, ['id' => 7, 'status' => 1]);

        $this->assertSame(json_encode(['id' => 7, 'status' => 1]), $this->cardRow($id)->message);
    }
}
