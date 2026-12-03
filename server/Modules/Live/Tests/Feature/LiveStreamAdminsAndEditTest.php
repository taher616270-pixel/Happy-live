<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Modules\Live\Models\LiveStreamAdmin;
use Tests\TestCase;

/**
 * PATCH live/streams/{stream_id} (the owner edits title, intro, cover) and live/streams/{stream_id}/admins (GET, POST, PATCH, DELETE) on the
 * feature's own tables: owner only, capped, no rooms table touched, copied with live:copy-streams.
 */
final class LiveStreamAdminsAndEditTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(Schema::hasTable('f_live__stream_admins'), 'migrate the test database: f_live__stream_admins is missing');
        Cache::flush();
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => 1, 'name' => 'live']);
        Cache::forget('app_feature_status_live');
    }

    private function stream(User $owner): LiveStream
    {
        return LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'before', 'intro' => 'old intro', 'status' => 1, 'is_live' => true]);
    }

    public function test_the_owner_edits_only_what_he_sends_and_a_stranger_cannot(): void
    {
        $owner = User::factory()->create();
        $stream = $this->stream($owner);

        Sanctum::actingAs(User::factory()->create());
        $this->patchJson("/api/live/streams/{$stream->id}", ['title' => 'hijacked'])->assertStatus(403);
        $this->assertSame('before', $stream->refresh()->title);

        Sanctum::actingAs($owner);
        $this->patchJson("/api/live/streams/{$stream->id}", ['title' => 'after'])
            ->assertOk()->assertJsonPath('data.stream_id', $stream->id)->assertJsonPath('data.title', 'after')->assertJsonPath('data.intro', 'old intro');
        $this->patchJson("/api/live/streams/{$stream->id}", ['intro' => ''])->assertOk();
        $this->assertSame('after', $stream->refresh()->title);
        $this->assertSame('', (string) $stream->intro);
        $this->patchJson("/api/live/streams/{$stream->id}", ['title' => ''])->assertStatus(422);
        $this->patchJson('/api/live/streams/987654321', ['title' => 'x'])->assertStatus(404);
    }

    public function test_only_the_owner_manages_admins_and_the_list_is_open_to_a_signed_in_user(): void
    {
        $owner = User::factory()->create();
        $helper = User::factory()->create();
        $stranger = User::factory()->create();
        $stream = $this->stream($owner);

        Sanctum::actingAs($stranger);
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => $helper->id])->assertStatus(403);
        $this->assertSame(0, LiveStreamAdmin::query()->count());

        Sanctum::actingAs($owner);
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => $helper->id, 'permissions' => ['kick']])
            ->assertOk()->assertJsonPath('data.0.id', $helper->id)->assertJsonPath('data.0.permissions', ['kick']);
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => $helper->id])->assertStatus(409);
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => $owner->id])->assertStatus(422);
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => 987654321])->assertStatus(422);

        Sanctum::actingAs($stranger);
        $this->getJson("/api/live/streams/{$stream->id}/admins")->assertOk()->assertJsonCount(1, 'data');
        $this->patchJson("/api/live/streams/{$stream->id}/admins/{$helper->id}", ['permissions' => null])->assertStatus(403);
        $this->deleteJson("/api/live/streams/{$stream->id}/admins/{$helper->id}")->assertStatus(403);
        $this->assertSame(1, LiveStreamAdmin::query()->count(), 'a stranger changed nothing');

        Sanctum::actingAs($owner);
        $this->patchJson("/api/live/streams/{$stream->id}/admins/{$helper->id}", ['permissions' => null])->assertOk();
        $this->assertNull(LiveStreamAdmin::query()->where('user_id', $helper->id)->first()->permissions, 'null = every power');
        $this->deleteJson("/api/live/streams/{$stream->id}/admins/{$helper->id}")->assertOk()->assertJsonCount(0, 'data');
        $this->deleteJson("/api/live/streams/{$stream->id}/admins/{$helper->id}")->assertStatus(404);
    }

    public function test_the_list_is_capped_by_the_admins_setting(): void
    {
        $owner = User::factory()->create();
        $stream = $this->stream($owner);
        Sanctum::actingAs($owner);

        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => User::factory()->create()->id, 'permissions' => array_fill(0, 21, 'kick')])->assertStatus(422);
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => User::factory()->create()->id, 'permissions' => ['<script>']])->assertStatus(422);
        $this->assertSame(0, LiveStreamAdmin::query()->where('stream_id', $stream->id)->count());

        for ($i = 0; $i < 4; $i++) {
            $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => User::factory()->create()->id])->assertOk();
        }
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => User::factory()->create()->id])->assertStatus(422);
        $this->assertSame(4, LiveStreamAdmin::query()->where('stream_id', $stream->id)->count());
    }

    protected function tearDown(): void
    {
        \App\Support\UserPayload::extend('live.stream.extras', 'qa-extras', fn () => []);
        parent::tearDown();
    }

    public function test_enter_answers_with_the_streams_own_admins_chat_tabs_diamonds_owner_and_what_a_feature_adds(): void
    {
        $owner = User::factory()->create();
        $helper = User::factory()->create();
        $viewer = User::factory()->create();
        $stream = $this->stream($owner);
        $stream->forceFill(['chat_tabs_enabled' => false])->save();
        \Modules\Live\Models\LiveStreamSeat::query()->insert([['stream_id' => $stream->id, 'position' => 1, 'user_id' => null, 'status' => '0'], ['stream_id' => $stream->id, 'position' => 0, 'user_id' => $helper->id, 'status' => '1']]);

        Sanctum::actingAs($owner);
        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => $helper->id, 'permissions' => ['kick']])->assertOk();
        $this->patchJson("/api/live/streams/{$stream->id}", ['chat_tabs_enabled' => true])->assertOk();
        $this->assertTrue($stream->refresh()->chat_tabs_enabled);

        \App\Support\UserPayload::extend('live.stream.extras', 'qa-extras', fn (LiveStream $s, ?object $r, array $ctx) => ['qa_flag' => $s->id . ':' . $ctx['viewer']->id]);

        Sanctum::actingAs($viewer);
        $res = $this->postJson("/api/live/streams/{$stream->id}/enter")->assertOk();
        $res->assertJsonPath('data.admins', [$helper->id])
            ->assertJsonPath('data.admin_permissions.' . $helper->id, ['kick'])
            ->assertJsonPath('data.chat_tabs_enabled', true)
            ->assertJsonPath('data.session_diamonds', 0)
            ->assertJsonPath('data.owner.id', $owner->id)
            ->assertJsonPath('data.qa_flag', $stream->id . ':' . $viewer->id);
        $this->assertArrayHasKey('uid', $res->json('data.owner'));
        $this->assertArrayHasKey('vip', $res->json('data.owner'));
        $this->assertSame([['position' => 0, 'user_id' => $helper->id, 'status' => '1'], ['position' => 1, 'user_id' => 0, 'status' => '0']], $res->json('data.microphones'));
    }

    public function test_a_room_with_the_same_id_is_never_read_or_written(): void
    {
        $owner = User::factory()->create();
        $stream = $this->stream($owner);
        $before = DB::table('rooms')->count();
        $adminsBefore = DB::table('room_administrators')->count();
        Sanctum::actingAs($owner);

        $this->postJson("/api/live/streams/{$stream->id}/admins", ['user_id' => User::factory()->create()->id])->assertOk();
        $this->patchJson("/api/live/streams/{$stream->id}", ['title' => 'x'])->assertOk();

        $this->assertSame($before, DB::table('rooms')->count());
        $this->assertSame($adminsBefore, DB::table('room_administrators')->count());
    }

    public function test_the_copy_brings_the_old_admins_with_their_powers(): void
    {
        File::deleteDirectory(storage_path('app/live-copy'));
        $owner = User::factory()->create();
        $helper = User::factory()->create();
        $roomId = (int) DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-' . uniqid(), 'room_status' => 1, 'room_class' => 1,
            'room_type' => 1, 'room_cover' => 'room/qa.png', 'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'type' => 'live',
            'is_live' => 1, 'is_broadcasting' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('room_administrators')->insert(['room_id' => $roomId, 'user_id' => $helper->id, 'permissions' => json_encode(['kick']), 'assigned_by' => $owner->id, 'assigned_at' => now(), 'created_at' => now(), 'updated_at' => now()]);

        DB::table('room_microphones')->insert([['room_id' => $roomId, 'position' => 0, 'user_id' => $helper->id, 'status' => '2'], ['room_id' => $roomId, 'position' => 0, 'user_id' => $owner->id, 'status' => '1'], ['room_id' => $roomId, 'position' => 3, 'user_id' => 0, 'status' => '0']]);

        $this->artisan('live:copy-streams', ['--apply' => true])->assertExitCode(0);
        $this->artisan('live:copy-streams', ['--apply' => true])->assertExitCode(0);

        $copied = LiveStreamAdmin::query()->where('stream_id', $roomId)->get();
        $this->assertCount(1, $copied, 'a second apply does not copy it twice');
        $this->assertSame($helper->id, (int) $copied[0]->user_id);
        $this->assertSame(['kick'], $copied[0]->permissions);
        $seats = \Modules\Live\Models\LiveStreamSeat::query()->where('stream_id', $roomId)->orderBy('position')->get();
        $this->assertSame([[0, $helper->id, '2'], [3, null, '0']], $seats->map(fn ($x) => [$x->position, $x->user_id, $x->status])->all(), 'the seats come over once, an empty one without a user, a repeated position keeps the first');
        $this->assertSame(3, DB::table('room_microphones')->where('room_id', $roomId)->count(), 'the old seats stay');
        File::deleteDirectory(storage_path('app/live-copy'));
    }
}
