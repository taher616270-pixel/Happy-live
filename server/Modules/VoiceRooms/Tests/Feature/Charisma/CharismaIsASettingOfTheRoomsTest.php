<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use App\Models\User;
use App\Support\FeatureSwitchModules;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Charisma\CharismaLevel;
use Modules\VoiceRooms\Charisma\CharismaRegistrar;
use Modules\VoiceRooms\Charisma\CreditRoomCharisma;
use Modules\VoiceRooms\Gifts\Events\RoomCharismaCredited;
use Modules\VoiceRooms\Jobs\PushStreamDataJob;
use Tests\TestCase;

/**
 * The charisma is a setting of the rooms, not an add-on. Its switch row `charizma` is a legacy switch of the rooms, its table is the rooms',
 * its routes and its listener are registered by the rooms, and while the old add-on module is still on a server the rooms register none of it (a gift
 * would be credited twice, a route declared twice).
 */
class CharismaIsASettingOfTheRoomsTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        CharismaRegistrar::$oldModuleProbe = null;
        parent::tearDown();
    }

    private function manifest(): array
    {
        return json_decode((string) file_get_contents(module_path('VoiceRooms', 'feature.json')), true);
    }

    public function test_the_switch_row_and_the_table_are_the_rooms_own(): void
    {
        $m = $this->manifest();

        $this->assertContains('charizma', $m['legacy_switches']);
        $this->assertSame('VoiceRooms', FeatureSwitchModules::moduleOf()['charizma'] ?? null);
        $this->assertContains('charisma_levels', $m['slots']['data']['tables']);
        $this->assertContains('charisma_levels', $m['slots']['data']['grandfathered']);
        $screens = array_column($m['slots']['panel_screens'], 'controller', 'path');
        $this->assertSame(\Modules\VoiceRooms\Charisma\Admin\CharismaLevelController::class, $screens['charisma-levels'] ?? null);
    }

    public function test_the_routes_the_apps_call_are_answered_by_the_rooms(): void
    {
        $actions = [];
        foreach (Route::getRoutes() as $route) {
            $actions[implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri()] = $route->getActionName();
        }
        $prefix = trim('api/' . trim((string) config('app.api_prefix'), '/'), '/');

        $this->assertSame(\Modules\VoiceRooms\Charisma\Http\CharismaStatusController::class . '@changeStatus', $actions['POST api/charisma/change-status'] ?? null);
        $this->assertSame(\Modules\VoiceRooms\Charisma\Http\CharismaLevelsController::class . '@index', $actions['GET ' . $prefix . '/charisma-levels'] ?? null);
        $this->assertSame(\Modules\VoiceRooms\Charisma\Http\CharismaResetController::class . '@reset', $actions['POST ' . $prefix . '/charisma/reset'] ?? null);
    }

    public function test_a_gift_credit_reaches_the_rooms_listener_once(): void
    {
        $listeners = array_filter(Event::getRawListeners()[RoomCharismaCredited::class] ?? [], fn ($l) => $l === CreditRoomCharisma::class);

        $this->assertCount(1, $listeners);
    }

    public function test_the_level_rows_already_on_a_server_are_read_by_the_rooms_model(): void
    {
        DB::table('charisma_levels')->insert(['name' => 'TST-CH-KEEP', 'level' => 987101, 'points' => 987101001, 'image' => 'files/keep.png', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame('files/keep.png', CharismaLevel::query()->where('level', 987101)->value('image'));
    }

    public function test_while_the_old_add_on_is_on_the_rooms_register_none_of_it(): void
    {
        CharismaRegistrar::$oldModuleProbe = fn (): bool => true;
        $listenersBefore = count(Event::getRawListeners()[RoomCharismaCredited::class] ?? []);
        $routesBefore = count(Route::getRoutes()->getRoutes());

        CharismaRegistrar::boot($this->app);
        CharismaRegistrar::register($this->app);

        $this->assertSame($listenersBefore, count(Event::getRawListeners()[RoomCharismaCredited::class] ?? []));
        $this->assertSame($routesBefore, count(Route::getRoutes()->getRoutes()));
        $this->assertSame([], CharismaRegistrar::deletePermissions());
    }

    public function test_without_the_old_add_on_the_levels_screen_has_its_delete_permission(): void
    {
        CharismaRegistrar::$oldModuleProbe = fn (): bool => false;

        $this->assertSame([CharismaLevel::class => 'charisma-levels'], CharismaRegistrar::deletePermissions());
    }

    private function roomOf(User $owner, string $admins = ''): int
    {
        return DB::table('rooms')->insertGetId([
            'uid' => $owner->id, 'mode' => 1, 'type' => 'audio', 'room_status' => 1, 'room_admin' => $admins,
            'numid' => random_int(1000000, 9000000), 'room_name' => 'QA Room', 'muted_users' => '',
            'charizma_status' => 1, 'charizma_timestamp' => now()->timestamp,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function resetAs(User $user, int $ownerId)
    {
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\GeneralBanMiddleware::class, \App\Http\Middleware\UpdateLastSeen::class]);
        Sanctum::actingAs($user);
        $prefix = trim('api/' . trim((string) config('app.api_prefix'), '/'), '/');

        return $this->postJson('/' . $prefix . '/charisma/reset', ['owner_id' => $ownerId]);
    }

    public function test_a_stranger_cannot_reset_a_rooms_charisma(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $roomId = $this->roomOf($owner);
        $deleted = &$this->fakeStoreRef([7]);

        $this->resetAs(User::factory()->create(), $owner->id)->assertStatus(403);

        $this->assertSame([], $deleted);
        Queue::assertNotPushed(PushStreamDataJob::class);
        $this->assertSame(1, (int) DB::table('rooms')->where('id', $roomId)->value('charizma_status'));
    }

    public function test_the_owner_resets_the_totals_and_the_seats_are_zeroed(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $roomId = $this->roomOf($owner);
        $deleted = &$this->fakeStoreRef([7, 9]);

        $this->resetAs($owner, $owner->id)->assertOk();

        $this->assertSame(["room:{$roomId}:charisma"], $deleted);
        Queue::assertPushed(PushStreamDataJob::class);
    }

    /** @var list<string> */
    private array $deletedKeys = [];

    /** @return list<string> a reference to what the reset deleted */
    private function &fakeStoreRef(array $holders): array
    {
        $this->deletedKeys = [];
        $store = \Mockery::mock();
        $store->shouldReceive('hkeys')->andReturn(array_map('strval', $holders));
        $store->shouldReceive('del')->andReturnUsing(function ($key) {
            $this->deletedKeys[] = $key;

            return 1;
        });
        Redis::shouldReceive('connection')->with('fairluck')->andReturn($store);

        return $this->deletedKeys;
    }
}
