<?php

namespace Modules\VoiceRooms\Tests\Feature\Ports;

use App\Domain\Services\BanEnforcer;
use App\Events\UserBanChanged;
use App\Models\Ban;
use App\Models\User;
use App\Services\BanGuard;
use Modules\VoiceRooms\Support\Rooms\NullRoomPresence;
use Modules\VoiceRooms\Support\Rooms\RoomPresence;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\VoiceRooms\Services\EloquentRoomPresence;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * PORT RoomPresence (B3): the ban enforcer and the panel's ban action ask the port where a banned user is and hand it the
 * room-side work, and name no room model. A base without the voice rooms feature is bound to the Null (nobody is anywhere).
 * The consumer tests run the enforcer against a fake port: what it asks and in which order is what the rooms feature has to answer.
 */
#[Group('needs:Chat')]
#[Group('needs:Events')]
class RoomPresencePortTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Chat', 'Events');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        $this->fakeStreamEngine();
        Event::fake([UserBanChanged::class]);
    }

    /** @param  array<string, mixed>  $answers */
    private function fakePort(array $answers = []): object
    {
        $port = new class ($answers) implements RoomPresence {
            /** @var list<string> */
            public array $calls = [];

            public function __construct(public array $answers)
            {
            }

            private function log(string $call): void
            {
                $this->calls[] = $call;
            }

            public function roomIdsOf(int $userId, int $nowRoomUid = 0, bool $everyOwnRoom = false): array
            {
                $this->log("roomIdsOf($userId,$nowRoomUid," . ($everyOwnRoom ? 'all' : 'live') . ')');

                return $this->answers['roomIdsOf'] ?? [];
            }

            public function seatRoomIds(int $userId): array
            {
                $this->log("seatRoomIds($userId)");

                return $this->answers['seatRoomIds'] ?? [];
            }

            public function visitingRoomIds(int $userId, int $extraRoomId = 0): array
            {
                $this->log("visitingRoomIds($userId,$extraRoomId)");

                return $this->answers['visitingRoomIds'] ?? [];
            }

            public function currentRoomId(int $userId, int $nowRoomUid): int
            {
                $this->log("currentRoomId($userId,$nowRoomUid)");

                return $this->answers['currentRoomId'] ?? 0;
            }

            public function enteredRoomIdsSince(int $userId, \DateTimeInterface $since): array
            {
                $this->log("enteredRoomIdsSince($userId)");

                return $this->answers['enteredRoomIdsSince'] ?? [];
            }

            public function userIdsIn(int $roomId): array
            {
                $this->log("userIdsIn($roomId)");

                return $this->answers['userIdsIn'][$roomId] ?? [];
            }

            public function visitorIdsOf(int $roomId, int $exceptUserId = 0): array
            {
                $this->log("visitorIdsOf($roomId,$exceptUserId)");

                return $this->answers['visitorIdsOf'][$roomId] ?? [];
            }

            public function ownerIdOf(int $roomId): ?int
            {
                $this->log("ownerIdOf($roomId)");

                return array_key_exists($roomId, $this->answers['ownerIdOf'] ?? []) ? $this->answers['ownerIdOf'][$roomId] : null;
            }

            public function freeSeat(int $userId, int $roomId): void
            {
                $this->log("freeSeat($userId,$roomId)");
            }

            public function removeVisitor(int $userId, int $roomId): void
            {
                $this->log("removeVisitor($userId,$roomId)");
            }

            public function closeRoom(int $roomId): void
            {
                $this->log("closeRoom($roomId)");
            }
        };

        $this->app->instance(RoomPresence::class, $port);

        return $port;
    }

    /** @return list<string> "METHOD /path" of every call the fake engine got */
    private function engineCalls(): array
    {
        return Http::recorded()->map(fn ($pair) => $pair[0]->method() . ' ' . preg_replace('#^.*/api/v1#', '', parse_url($pair[0]->url(), PHP_URL_PATH)))->values()->all();
    }

    private function resetEngine(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(['*' => Http::response(['ok' => true], 200)]);
    }

    // ---- wiring ----

    public function test_the_voice_rooms_feature_binds_the_real_presence(): void
    {
        $this->assertInstanceOf(EloquentRoomPresence::class, app(RoomPresence::class));
    }

    public function test_a_base_without_the_feature_is_bound_to_the_null(): void
    {
        $this->app->bind(RoomPresence::class, NullRoomPresence::class);
        $port = app(RoomPresence::class);

        $this->assertSame([], $port->roomIdsOf(1, 5, true));
        $this->assertSame([], $port->seatRoomIds(1));
        $this->assertSame([], $port->visitingRoomIds(1, 9));
        $this->assertSame(0, $port->currentRoomId(1, 5));
        $this->assertSame([], $port->enteredRoomIdsSince(1, now()));
        $this->assertSame([], $port->userIdsIn(1));
        $this->assertSame([], $port->visitorIdsOf(1));
        $this->assertNull($port->ownerIdOf(1));
        $port->freeSeat(1, 1);
        $port->removeVisitor(1, 1);
        $port->closeRoom(1);
    }

    public function test_the_enforcer_still_bans_on_the_engine_when_there_are_no_rooms_at_all(): void
    {
        $this->app->bind(RoomPresence::class, NullRoomPresence::class);
        $user = $this->appUser(['now_room_uid' => 12]);
        Ban::create(['uid' => $user->original_uid, 'user_id' => $user->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($user->original_uid);

        $failed = app(BanEnforcer::class)->sweep($user->fresh(), ['normal'], []);

        $this->assertSame(0, $failed);
        $this->assertContains('POST /rooms/ban', $this->engineCalls(), 'the account-level engine ban does not need a room');
        $this->assertSame([], array_filter($this->engineCalls(), fn ($c) => str_contains($c, '/participants/')), 'no room, no kick');
    }

    // ---- the enforcer asks the port (fake port) ----

    public function test_a_full_ban_takes_him_out_of_every_room_and_closes_his_own_one(): void
    {
        $user = $this->appUser(['now_room_uid' => 31]);
        $port = $this->fakePort([
            'roomIdsOf' => [31, 32],
            'ownerIdOf' => [31 => $user->id, 32 => 999],
            'visitorIdsOf' => [31 => [501, 502]],
        ]);

        app(BanEnforcer::class)->fullBan($user, ['normal']);

        $this->assertSame([
            "roomIdsOf({$user->id},31,all)",
            // room 31: his own: seat freed, the others listed before the room is closed, then he is removed
            "freeSeat({$user->id},31)",
            "ownerIdOf(31)",
            "visitorIdsOf(31,{$user->id})",
            'closeRoom(31)',
            "removeVisitor({$user->id},31)",
            // room 32: somebody else's: his seat and visitor row only
            "freeSeat({$user->id},32)",
            'ownerIdOf(32)',
            "removeVisitor({$user->id},32)",
        ], $port->calls);
        $engine = $this->engineCalls();
        foreach ([501, 502, $user->id] as $identity) {
            $this->assertContains("DELETE /rooms/31/participants/{$identity}", $engine);
        }
        $this->assertContains("DELETE /rooms/32/participants/{$user->id}", $engine);
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('now_room_uid'));
    }

    public function test_a_failing_room_step_counts_as_a_failure_and_the_next_steps_still_run(): void
    {
        $user = $this->appUser();
        $port = new class implements RoomPresence {
            public array $calls = [];

            public function roomIdsOf(int $userId, int $nowRoomUid = 0, bool $everyOwnRoom = false): array
            {
                return [41];
            }

            public function seatRoomIds(int $userId): array
            {
                return [];
            }

            public function visitingRoomIds(int $userId, int $extraRoomId = 0): array
            {
                return [];
            }

            public function currentRoomId(int $userId, int $nowRoomUid): int
            {
                return 0;
            }

            public function enteredRoomIdsSince(int $userId, \DateTimeInterface $since): array
            {
                return [];
            }

            public function userIdsIn(int $roomId): array
            {
                return [];
            }

            public function visitorIdsOf(int $roomId, int $exceptUserId = 0): array
            {
                return [];
            }

            public function ownerIdOf(int $roomId): ?int
            {
                return 7;
            }

            public function freeSeat(int $userId, int $roomId): void
            {
                throw new \RuntimeException('seat table locked');
            }

            public function removeVisitor(int $userId, int $roomId): void
            {
                $this->calls[] = 'removeVisitor';
            }

            public function closeRoom(int $roomId): void
            {
            }
        };
        $this->app->instance(RoomPresence::class, $port);
        Ban::create(['uid' => $user->original_uid, 'user_id' => $user->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($user->original_uid);
        $this->resetEngine();

        $failed = app(BanEnforcer::class)->sweep($user->fresh(), ['normal'], []);

        $this->assertSame(1, $failed, 'the sweep job retries while a step failed');
        $this->assertSame(['removeVisitor'], $port->calls, 'a failed seat step does not skip the visitor row');
        $this->assertContains("DELETE /rooms/41/participants/{$user->id}", $this->engineCalls(), 'nor the engine kick');
    }

    public function test_no_mic_restriction_forbids_the_stream_then_frees_the_seat_in_each_seat_room(): void
    {
        $user = $this->appUser();
        $port = $this->fakePort(['seatRoomIds' => [51, 52]]);

        app(BanEnforcer::class)->restriction($user, 'mic');

        $this->assertSame(["seatRoomIds({$user->id})", "freeSeat({$user->id},51)", "freeSeat({$user->id},52)"], $port->calls);
        $engine = $this->engineCalls();
        foreach ([51, 52] as $room) {
            $this->assertContains("PUT /rooms/{$room}/participants/{$user->id}/forbid-stream", $engine, 'the audio is stopped before the seat is freed');
        }
    }

    public function test_the_room_entry_restriction_bars_him_from_each_room_but_never_from_his_own(): void
    {
        $user = $this->appUser();
        $port = $this->fakePort([
            'roomIdsOf' => [61, 62],
            'ownerIdOf' => [61 => 999, 62 => $user->id],
        ]);

        app(BanEnforcer::class)->restriction($user, 'enter_rooms');

        $bans = array_values(array_filter(Http::recorded()->map(fn ($p) => $p[0])->all(), fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban')));
        $this->assertSame(['61'], array_map(fn ($r) => (string) $r['room_name'], $bans), 'his own room is never barred');
        $this->assertContains("removeVisitor({$user->id},61)", $port->calls);
        $this->assertNotContains("removeVisitor({$user->id},62)", $port->calls, 'a room-entry ban leaves his own running room alone');
        $this->assertSame([61 => true], (array) Cache::get('ban_room_scoped_' . $user->id), 'the room ban is remembered so an account unban can put it back');
    }

    public function test_lifting_an_account_ban_puts_back_the_room_bans_of_rooms_that_still_exist(): void
    {
        $user = $this->appUser();
        Ban::create(['uid' => $user->original_uid, 'user_id' => $user->id, 'type' => 'restriction', 'restriction' => 'enter_rooms', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($user->original_uid);
        Cache::put('ban_room_scoped_' . $user->id, [71 => true, 72 => true], now()->addDay());
        $port = $this->fakePort(['enteredRoomIdsSince' => [73], 'ownerIdOf' => [71 => 999, 73 => 999]]);
        $this->resetEngine();

        app(BanEnforcer::class)->lifted($user, 'account');

        $this->assertContains("enteredRoomIdsSince({$user->id})", $port->calls);
        $barred = array_values(array_filter(Http::recorded()->map(fn ($p) => $p[0])->all(), fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban')));
        $rooms = array_map(fn ($r) => (string) $r['room_name'], $barred);
        sort($rooms);
        $this->assertSame(['71', '73'], $rooms, 'room 72 no longer exists (the port has no owner for it): nothing is sent for it');
    }

    public function test_the_chat_ban_list_is_built_from_the_ids_the_port_names(): void
    {
        $writer = $this->appUser();
        $other = $this->appUser();
        Ban::create(['uid' => $writer->uid, 'user_id' => $writer->id, 'type' => 'restriction', 'restriction' => 'write', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($writer->original_uid);
        $this->fakePort(['userIdsIn' => [81 => [$writer->id, $other->id]]]);

        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->syncChatBans(81);

        Http::assertSent(fn ($r) => $r->method() === 'PUT' && str_ends_with($r->url(), '/rooms/81/chat-bans')
            && array_map('strval', array_keys((array) $r['banned'])) === [(string) $writer->id]);
    }

    public function test_a_banned_account_joining_is_removed_through_the_port_unless_the_room_is_his(): void
    {
        $user = $this->appUser();
        Ban::create(['uid' => $user->original_uid, 'user_id' => $user->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($user->original_uid);

        $port = $this->fakePort(['ownerIdOf' => [91 => 999, 92 => $user->id]]);
        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->onJoined(91, $user);
        $this->assertContains("removeVisitor({$user->id},91)", $port->calls);
        $this->assertContains("DELETE /rooms/91/participants/{$user->id}", $this->engineCalls());

        $port = $this->fakePort(['ownerIdOf' => [92 => $user->id]]);
        $this->resetEngine();
        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->onJoined(92, $user);
        $this->assertNotContains("removeVisitor({$user->id},92)", $port->calls, 'his own room is not emptied of him');
    }

    // ---- the real answer (the voice rooms feature) ----

    public function test_the_real_presence_finds_a_user_by_visitor_seat_own_live_room_and_the_current_room_marker(): void
    {
        $owner = $this->appUser();
        $user = $this->appUser();
        $mk = fn (array $a = []) => $this->roomOwnedBy($owner, array_merge(['is_live' => 0], $a));
        $visited = $mk();
        $seated = $mk();
        $ownLive = $mk(['uid' => $user->id, 'is_live' => 1]);
        $ownIdle = $mk(['uid' => $user->id, 'is_live' => 0]);
        DB::table('room_visitors')->insert(['room_id' => $visited, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('room_microphones')->insert(['room_id' => $seated, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        $port = new EloquentRoomPresence();

        $this->assertEqualsCanonicalizing([$visited, $seated, $ownLive], $port->roomIdsOf($user->id));
        $this->assertEqualsCanonicalizing([$visited, $seated, $ownLive, $ownIdle], $port->roomIdsOf($user->id, 0, true));
        $this->assertSame([$seated], $port->seatRoomIds($user->id));
        $this->assertSame([$visited], $port->visitingRoomIds($user->id));
        $this->assertSame([$visited, $seated], $port->visitingRoomIds($user->id, $seated));
        $this->assertSame([$visited], $port->visitingRoomIds($user->id, 987654321), 'a room that does not exist is dropped');
        $this->assertEqualsCanonicalizing([$user->id], $port->userIdsIn($visited));
        $this->assertSame([], $port->visitorIdsOf($visited, $user->id));
        $this->assertSame((int) $owner->id, $port->ownerIdOf($visited));
        $this->assertNull($port->ownerIdOf(987654321));
    }

    public function test_the_real_presence_removes_the_visitor_row_and_closes_a_room_for_everybody(): void
    {
        $owner = $this->appUser();
        $guest = $this->appUser(['now_room_uid' => 0]);
        $roomId = $this->roomOwnedBy($owner);
        foreach ([$owner, $guest] as $u) {
            DB::table('room_visitors')->insert(['room_id' => $roomId, 'user_id' => $u->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $port = new EloquentRoomPresence();

        $port->removeVisitor($guest->id, $roomId);
        $this->assertSame([(int) $owner->id], $port->visitorIdsOf($roomId));

        $port->closeRoom($roomId);
        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $roomId)->count());
    }

    public function test_the_chat_ban_list_covers_a_seat_holder_who_has_no_visitor_row(): void
    {
        $owner = $this->appUser();
        $seatOnly = $this->appUser();
        $visitor = $this->appUser();
        $roomId = $this->roomOwnedBy($owner);
        DB::table('room_microphones')->insert(['room_id' => $roomId, 'user_id' => $seatOnly->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('room_visitors')->insert(['room_id' => $roomId, 'user_id' => $visitor->id, 'created_at' => now(), 'updated_at' => now()]);

        $ids = (new EloquentRoomPresence())->userIdsIn($roomId);

        $this->assertEqualsCanonicalizing([(int) $seatOnly->id, (int) $visitor->id], $ids, 'a mic seat holder is in the room even without a visitor row');
    }

    public function test_the_real_presence_remembers_rooms_entered_within_the_hour_only(): void
    {
        $owner = $this->appUser();
        $user = $this->appUser();
        $recent = $this->roomOwnedBy($owner);
        $stale = $this->roomOwnedBy($owner);
        foreach ([[$recent, 59], [$stale, 61]] as [$rid, $minutes]) {
            DB::table('entered_rooms')->insert(['uid' => $user->id, 'rid' => $rid, 'ruid' => $owner->id, 'entered_at' => now()->subMinutes($minutes), 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->assertSame([$recent], (new EloquentRoomPresence())->enteredRoomIdsSince((int) $user->id, now()->subHour()));
    }

    public function test_lifting_an_account_ban_reapplies_the_room_ban_only_for_rooms_entered_in_the_last_hour(): void
    {
        $owner = $this->appUser();
        $user = $this->appUser();
        $recent = $this->roomOwnedBy($owner);
        $stale = $this->roomOwnedBy($owner);
        foreach ([[$recent, 59], [$stale, 61]] as [$rid, $minutes]) {
            DB::table('entered_rooms')->insert(['uid' => $user->id, 'rid' => $rid, 'ruid' => $owner->id, 'entered_at' => now()->subMinutes($minutes), 'created_at' => now(), 'updated_at' => now()]);
        }
        Ban::create(['uid' => $user->original_uid, 'user_id' => $user->id, 'type' => 'restriction', 'restriction' => 'enter_rooms', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($user->original_uid);
        $this->resetEngine();

        app(BanEnforcer::class)->lifted($user, 'account');

        $barred = array_map(fn ($r) => (string) $r['room_name'], array_values(array_filter(
            Http::recorded()->map(fn ($p) => $p[0])->all(),
            fn ($r) => $r->method() === 'POST' && str_ends_with($r->url(), '/rooms/ban')
        )));
        $this->assertSame([(string) $recent], $barred, 'the 59-minute room is barred again, the 61-minute one is not');
    }

    public function test_the_panel_ban_takes_the_visitor_row_of_a_room_he_does_not_own(): void
    {
        $owner = $this->appUser();
        $user = $this->appUser();
        $theirs = $this->roomOwnedBy($owner);
        $mine = $this->roomOwnedBy($user);
        foreach ([$theirs, $mine] as $rid) {
            DB::table('room_visitors')->insert(['room_id' => $rid, 'user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);

        $this->assertSame(0, DB::table('room_visitors')->where('room_id', $theirs)->where('user_id', $user->id)->count(), 'out of the other room');
        $this->assertSame(1, DB::table('room_visitors')->where('room_id', $mine)->where('user_id', $user->id)->count(), 'his own room is left alone');
    }

    public function test_the_panel_action_itself_takes_the_visitor_row_in_the_request_before_the_sweep(): void
    {
        $owner = $this->appUser();
        $user = $this->appUser();
        $port = $this->fakePort([
            'visitingRoomIds' => [95],
            'roomIdsOf' => [95],
            'ownerIdOf' => [95 => $owner->id],
        ]);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);

        $removals = array_count_values($port->calls)["removeVisitor({$user->id},95)"] ?? 0;
        $this->assertSame(2, $removals, 'one from the panel action (immediately) and one from the enforcer sweep');
    }

    public function test_the_owner_of_a_room_given_as_a_model_is_never_banned_from_it_even_when_the_base_has_no_rooms_feature(): void
    {
        $owner = $this->appUser();
        $room = \Modules\VoiceRooms\Entities\Room::query()->findOrFail($this->roomOwnedBy($owner));
        $this->app->instance(RoomPresence::class, new NullRoomPresence());
        Ban::create(['uid' => $owner->original_uid, 'user_id' => $owner->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($owner->original_uid);
        $this->resetEngine();

        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->onJoined($room, $owner);

        $this->assertSame([], $this->engineCalls(), 'no ban and no kick on his own room');
    }

    public function test_banning_someone_from_a_room_never_bans_its_owner_from_it_whatever_the_caller_hands_over(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner);
        $room = \Modules\VoiceRooms\Entities\Room::query()->findOrFail($roomId);

        $this->app->instance(RoomPresence::class, new NullRoomPresence());
        $this->resetEngine();
        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->banFromRoom($owner, $room, null);
        $this->assertSame([], $this->engineCalls(), 'a room model carries its owner, even with no rooms feature');

        $this->app->instance(RoomPresence::class, new EloquentRoomPresence());
        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->banFromRoom($owner, $roomId, null);
        $this->assertSame([], $this->engineCalls(), 'a bare id is answered by the rooms feature');
    }

    public function test_a_stranger_given_the_same_model_is_still_thrown_out(): void
    {
        $owner = $this->appUser();
        $stranger = $this->appUser();
        $room = \Modules\VoiceRooms\Entities\Room::query()->findOrFail($this->roomOwnedBy($owner));
        $this->app->instance(RoomPresence::class, new NullRoomPresence());
        Ban::create(['uid' => $stranger->original_uid, 'user_id' => $stranger->id, 'type' => 'normal', 'user_type' => 0, 'duration' => 24, 'description_en' => 'x', 'description_ar' => 'x']);
        BanGuard::invalidate($stranger->original_uid);
        $this->resetEngine();

        (new \Modules\VoiceRooms\Services\RoomBanEnforcement(app(BanEnforcer::class)))->onJoined($room, $stranger);

        $this->assertContains("DELETE /rooms/{$room->id}/participants/{$stranger->id}", $this->engineCalls());
    }

    public function test_the_hour_window_includes_a_visit_at_exactly_its_start_and_excludes_a_second_before(): void
    {
        $owner = $this->appUser();
        $user = $this->appUser();
        $since = now()->subHour()->startOfSecond();
        $atEdge = $this->roomOwnedBy($owner);
        $before = $this->roomOwnedBy($owner);
        DB::table('entered_rooms')->insert(['uid' => $user->id, 'rid' => $atEdge, 'ruid' => $owner->id, 'entered_at' => $since, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('entered_rooms')->insert(['uid' => $user->id, 'rid' => $before, 'ruid' => $owner->id, 'entered_at' => $since->copy()->subSecond(), 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame([$atEdge], (new EloquentRoomPresence())->enteredRoomIdsSince((int) $user->id, $since));
    }

    // ---- the base names no room ----

    public function test_the_ban_enforcer_and_the_ban_action_name_no_room_class(): void
    {
        foreach (['app/Domain/Services/BanEnforcer.php', 'app/Admin/Actions/BanUser.php'] as $file) {
            $source = file_get_contents(base_path($file));
            foreach (['Models\\Room;', 'Models\\RoomVisitor', 'Models\\RoomMicrophone', 'Models\\EnteredRoom', 'RoomVisitorRepository', 'RoomLifecycleService', 'MicService'] as $needle) {
                $this->assertStringNotContainsString($needle, $source, "$file still reaches into the rooms: $needle");
            }
        }
    }
}
