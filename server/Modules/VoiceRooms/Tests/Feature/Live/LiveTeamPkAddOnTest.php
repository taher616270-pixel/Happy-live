<?php

namespace Modules\VoiceRooms\Tests\Feature\Live;

use App\Models\AppFeature;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\KnownRelations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/**
 * The live team PK add-on (Modules/TaskStream): the room's team-PK relations and the leave-the-room step come from its provider
 * (the base names neither), and its routes sit behind its own switch.
 */
class LiveTeamPkAddOnTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }
    }

    private function switch(string $slug, bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => $slug], ['status' => $open ? 1 : 0, 'name' => $slug]);
        Cache::forget("app_feature_status_{$slug}");
    }

    public function test_the_room_relations_are_registered_by_the_add_on_and_not_declared_on_the_model(): void
    {
        $room = new Room();

        foreach (['taskStream', 'taskStreamRoom', 'lastPkSession'] as $relation) {
            $this->assertTrue($room->isRelation($relation), "{$relation} comes from the add-on's provider");
            $this->assertFalse(method_exists(Room::class, $relation), "{$relation} is not a method of the base model any more");
        }
        $this->assertSame(['taskStream', 'lastPkSession'], KnownRelations::of(Room::class, ['taskStream', 'lastPkSession']));
        $this->assertSame(['lastPk'], KnownRelations::of(Room::class, ['lastPk', 'notARelation']), 'a relation the model does not know is left out');
    }

    #[Group('needs:TaskStream')]
    public function test_a_room_with_no_team_pk_reads_null_and_leaving_it_is_a_no_op(): void
    {
        $this->requireFeatures('TaskStream');
        $owner = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        $id = (int) DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'numid' => random_int(1000000, 9000000), 'room_name' => 'qa-' . uniqid(),
            'room_status' => 1, 'room_class' => 1, 'room_type' => 1, 'room_cover' => 'room/qa.png',
            'room_description' => 'QA', 'room_welcome' => 'QA', 'muted_users' => '[]', 'type' => 'live',
            'is_live' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $room = Room::query()->with(KnownRelations::of(Room::class, ['lastPkSession', 'taskStreamRoom']))->findOrFail($id);

        $this->assertNull($room->lastPkSession);
        $this->assertNull($room->taskStreamRoom);
        $this->assertTrue(FeatureCalls::has('live_team_pk.leave_room'));
        $this->assertNull(FeatureCalls::call('live_team_pk.leave_room', 'default', $room), 'no team PK to leave: nothing happens');
    }

    #[Group('needs:TaskStream')]
    public function test_the_team_pk_routes_are_the_add_on_s_and_a_closed_switch_closes_them(): void
    {
        $this->requireFeatures('TaskStream');
        $uris = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with((string) $route->getActionName(), 'Modules\\TaskStream\\Http\\Controllers')) {
                $uris[] = ltrim($route->uri(), '/');
            }
        }
        $this->assertCount(9, $uris, 'six task-stream routes, the friends route and the two pk routes');

        $this->switch('live_team_pk', false);
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        // a closed feature's routes are a URL nobody serves (FeatureSwitchServiceProvider, RouteMatched gate): 404, before any middleware
        $this->getJson('/api/v1/task-stream')->assertStatus(404);
        $this->getJson('/api/v1/friends/online')->assertStatus(404);
        $this->postJson('/api/v1/pk/start', [])->assertStatus(404);
    }

    #[Group('needs:TaskStream')]
    public function test_pk_start_is_also_behind_the_pk_live_switch(): void
    {
        $this->requireFeatures('TaskStream');
        $this->switch('live_team_pk', true);
        $this->switch('pk_live', false);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/pk/start', [])->assertStatus(403);
        $this->postJson('/api/v1/pk/close', [])->assertStatus(403);
    }
}
