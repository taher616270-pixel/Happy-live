<?php

namespace Modules\Music\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The two routes of a person's own tracks: GET api/music/user lists his tracks only, DELETE api/music/{id}/user removes one of his own
 * and never another person's. Both need a login.
 */
class MusicUserRoutesTest extends TestCase
{
    use DatabaseTransactions;

    private function appAuthHeaders(User $user): array
    {
        return ['Authorization' => 'Bearer ' . $user->createToken('qa-music')->plainTextToken];
    }

    private function track(User $owner, string $url): int
    {
        return (int) DB::table('music')->insertGetId(['user_id' => $owner->id, 'url' => $url, 'name' => $url, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_the_list_is_the_callers_tracks_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->track($me, 'pre-sign/' . uniqid() . '_mine.mp3');
        $theirs = $this->track($other, 'pre-sign/' . uniqid() . '_theirs.mp3');

        $ids = collect($this->getJson('api/music/user', $this->appAuthHeaders($me))->assertOk()->json('data'))->pluck('id')->all();

        $this->assertSame([$mine], $ids);
        $this->assertNotContains($theirs, $ids);
    }

    public function test_a_person_deletes_his_own_track_and_never_another_persons(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $mine = $this->track($me, 'pre-sign/' . uniqid() . '_mine.mp3');
        $theirs = $this->track($other, 'pre-sign/' . uniqid() . '_theirs.mp3');
        // one token per person: a newer token signs the older one out (CheckLatestToken)
        $headers = $this->appAuthHeaders($me);

        $this->deleteJson("api/music/{$theirs}/user", [], $headers)->assertStatus(422);
        $this->assertSame(1, DB::table('music')->where('id', $theirs)->count(), "another person's track is not removed");

        $this->deleteJson("api/music/{$mine}/user", [], $headers)->assertOk();
        $this->assertSame(0, DB::table('music')->where('id', $mine)->count());
    }

    public function test_both_routes_need_a_login(): void
    {
        $this->getJson('api/music/user')->assertUnauthorized();
        $this->deleteJson('api/music/1/user')->assertUnauthorized();
    }
}
