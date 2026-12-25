<?php

namespace Modules\VoiceRooms\Tests\Feature\Bans;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * "no entering rooms". The kit joins with the token we mint, so the token
 * is the gate that holds; enter_room refuses too. A user already in a room when
 * the ban is applied is removed at once. The user's own room is
 * governed by "no opening a room", not by this.
 */
class EnterRoomsRestrictionTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use AppliesPanelBans;
    use \Modules\VoiceRooms\Tests\Concerns\BuildsRoomsAndStreams;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
        $this->fakeStreamEngine();
    }

    public function test_no_token_is_minted_for_someone_elses_room(): void
    {
        $user = $this->appUser();
        $roomId = $this->roomOwnedBy($this->appUser());
        $this->applyPanelBan($user, ['duration' => '1w', 'restrictions' => ['enter_rooms']]);
        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        app()->setLocale('en');
        $response = $this->mintStreamToken($user, $roomId);

        $this->assertSame(377, $response->getStatusCode());
        $this->assertStringContainsString(\App\Support\BanRestrictions::label('enter_rooms'), (string) $response->json('message'));
        Http::assertNothingSent();
    }

    public function test_enter_room_is_refused(): void
    {
        $user = $this->appUser();
        $roomId = $this->roomOwnedBy($this->appUser());
        $this->applyPanelBan($user, ['duration' => '1w', 'restrictions' => ['enter_rooms']]);

        $this->assertRefusedByRestriction($user, 'POST', '/api/rooms/enter_room', ['room_id' => $roomId]);
    }

    public function test_the_users_own_room_is_not_covered_by_this_restriction(): void
    {
        $user = $this->appUser();
        $ownRoom = $this->roomOwnedBy($user);
        $this->applyPanelBan($user, ['duration' => '1w', 'restrictions' => ['enter_rooms']]);

        $this->mintStreamToken($user, $ownRoom)->assertOk();
    }

    /**
     * Enters through the real endpoint, then drops the room_visitors row: in
     * production that row is written by the engine webhook, not by entering,
     * so the ban cannot rely on it being there yet.
     */
    private function enterAndForgetVisitorRow($user, int $roomId): void
    {
        $this->enterRoom($user, $roomId)->assertOk();
        $this->assertNotSame(0, (int) DB::table('users')->where('id', $user->id)->value('now_room_uid'));
        DB::table('room_visitors')->where('user_id', $user->id)->delete();
    }

    private function assertKickedFrom(int $roomId, $user): void
    {
        Http::assertSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/rooms/' . $roomId . '/participants/' . $user->id));
    }

    private function assertNotKickedFrom(int $roomId, $user): void
    {
        Http::assertNotSent(fn ($request) => $request->method() === 'DELETE'
            && str_ends_with($request->url(), '/rooms/' . $roomId . '/participants/' . $user->id));
    }

    public function test_a_user_inside_a_voice_room_is_removed_from_it_when_the_ban_is_applied(): void
    {
        $owner = $this->appUser();
        $roomId = $this->roomOwnedBy($owner, ['type' => 'audio']);
        $user = $this->appUser();
        $this->enterAndForgetVisitorRow($user, $roomId);
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);

        $this->assertKickedFrom($roomId, $user);
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('now_room_uid'));
    }

    /**
     * enter_room takes audio rooms only: a live broadcast is the live feature's, which takes a banned viewer out of it on its own tables and engine
     * keys (feature-live LiveBanKicksFromTheEngineTest). The rooms' part: the room marker names the one room he is in, so he is removed from it
     * and from no other room.
     */
    public function test_a_visitor_known_by_the_room_marker_is_removed_from_that_room_and_from_no_other(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $otherRoom = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->enterAndForgetVisitorRow($user, $roomId);
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);

        $this->assertKickedFrom($roomId, $user);
        $this->assertNotKickedFrom($otherRoom, $user);
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('now_room_uid'));
    }

    public function test_a_participant_the_engine_reported_is_removed_even_without_a_room_marker(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $reconciler = app(\Modules\VoiceRooms\Domain\Services\RoomOccupancyReconciler::class);
        $reconciler->addParticipant($reconciler->resolveRoom((string) $roomId), $user->id);
        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']]);

        $this->assertKickedFrom($roomId, $user);
        $this->assertSame(0, DB::table('room_visitors')->where('user_id', $user->id)->count());
    }

    public function test_a_kick_the_engine_refuses_keeps_the_ban_and_warns_the_operator(): void
    {
        $roomId = $this->roomOwnedBy($this->appUser(), ['type' => 'audio']);
        $user = $this->appUser();
        $this->enterAndForgetVisitorRow($user, $roomId);
        // A fresh client: the stub setUp registered would answer first.
        Http::swap(new \Illuminate\Http\Client\Factory(app('events')));
        Http::fake(fn ($request) => $request->method() === 'DELETE' && str_contains($request->url(), '/participants/')
            ? Http::response(['error' => 'engine down'], 500)
            : Http::response(['ok' => true], 200));

        app()->setLocale('en');
        $toastr = $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => ['enter_rooms']])->send()->getData(true)['toastr'] ?? [];

        $this->assertKickedFrom($roomId, $user);
        $this->assertSame(1, DB::table('bans')->where('user_id', $user->id)->where('restriction', 'enter_rooms')->whereNull('lifted_at')->count());
        $this->assertSame('warning', $toastr['type'] ?? null, 'a failed live kick was reported as success');
        $this->assertStringContainsString('Could not remove the user from room ' . $roomId, $toastr['content'] ?? '');
    }
}
