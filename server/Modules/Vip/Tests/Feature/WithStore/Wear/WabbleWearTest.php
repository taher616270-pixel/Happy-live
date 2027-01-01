<?php

namespace Modules\Vip\Tests\Feature\WithStore\Wear;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Services\Packs\ActivePrivilegeReader;
use Modules\Mall\Services\Wear\WearService;
use Modules\Mall\Services\Wear\WearSource;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * #632 (owner 10-06: "many wabbles in the store"): the wabble (type 12) is wearable through WearService.
 *
 * Decision: its OWN slot, not the entrance's. The entry effect is the intro (type 6, users.dress_3); the wabble is a
 * profile effect my-data reads (getWare(12)), so the two can be on together, and a wabble has no users.dress_N column
 * (NO_DRESS_COLUMN, like the profile frame 28). #696: it is worn for a duration, not spent (Mall FirstWearStartsTheClockTest).
 */
class WabbleWearTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();
        Http::fake();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'WABQA', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function pack(User $user, int $type, array $extra = []): Pack
    {
        $ware = DB::table('wares')->insertGetId(['name' => 'WABQA-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $id = DB::table('packs')->insertGetId($extra + [
            'user_id' => $user->id, 'type' => $type, 'target_id' => $ware, 'is_used' => 0, 'using' => 1, 'get_type' => 4, 'num' => 1, 'use_num' => 5,
            'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Pack::findOrFail($id);
    }

    private function used(int $userId, int $type): array
    {
        return Pack::query()->where('user_id', $userId)->where('type', $type)->where('is_used', 1)->orderBy('id')->pluck('id')->all();
    }

    private function as(User $user, string $uri, array $body)
    {
        Sanctum::actingAs($user);

        return $this->postJson($uri, $body);
    }

    // ───────────── the writer ─────────────

    public function test_the_last_one_worn_wins_between_a_vip_wabble_and_a_bag_wabble(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $vip = (int) DB::table('users_vips')->insertGetId(['user_id' => $user->id, 'vip_id' => 1, 'expire' => time() + 864000, 'dash_user_id' => 0, 'is_used' => 1, 'num_used' => 1, 'using' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $vipWabble = $this->pack($user, 12, ['get_type' => 1, 'vip_user_id' => $vip, 'is_used' => 1, 'worn_at' => now()->subMinutes(5)]);
        $bag = $this->pack($user, 12);
        $svc = app(WearService::class);

        $svc->wear($user, $bag, WearSource::Bag);
        $this->assertSame([$bag->id], $this->used($user->id, 12), 'the bag wabble put on later wins');
        $this->assertSame($bag->id, $svc->worn($user, 12)?->id);

        $svc->wear($user, $vipWabble->refresh(), WearSource::Vip);
        $this->assertSame([$vipWabble->id], $this->used($user->id, 12), 'and the VIP one put on after that wins back');
        $this->assertSame($vipWabble->id, $svc->worn($user, 12)?->id);
    }

    public function test_a_wabble_whose_vip_ended_is_not_the_one_worn(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $vip = (int) DB::table('users_vips')->insertGetId(['user_id' => $user->id, 'vip_id' => 1, 'expire' => time() + 864000, 'dash_user_id' => 0, 'is_used' => 1, 'num_used' => 1, 'using' => 1, 'deleted_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->pack($user, 12, ['get_type' => 1, 'vip_user_id' => $vip, 'is_used' => 1]);

        $this->assertNull(app(WearService::class)->worn($user, 12));
    }

    // ───────────── the reader ─────────────

    public function test_the_sweep_fixes_two_worn_wabbles_and_leaves_an_unopened_one_alone(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $a = $this->pack($user, 12, ['is_used' => 1, 'worn_at' => now()->subHour()]);
        $b = $this->pack($user, 12, ['is_used' => 1, 'worn_at' => now()->subMinute()]);
        $other = $this->user();
        $unopened = $this->pack($other, 12, ['is_used' => 1, 'using' => 0, 'expire' => null, 'days' => 5]);

        $this->artisan('wear:reconcile', ['--apply' => true, '--type' => [12]])->assertExitCode(0);

        $this->assertSame([$b->id], $this->used($user->id, 12));
        $this->assertSame(1, (int) DB::table('packs')->where('id', $unopened->id)->value('is_used'));
        $this->assertNull(DB::table('packs')->where('id', $unopened->id)->value('expire'));
    }

    public function test_the_sweep_by_default_checks_the_wabble_too(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $a = $this->pack($user, 12, ['is_used' => 1, 'worn_at' => now()->subHour()]);
        $b = $this->pack($user, 12, ['is_used' => 1, 'worn_at' => now()->subMinute()]);

        $this->artisan('wear:reconcile', ['--apply' => true])->assertExitCode(0);

        $this->assertSame([$b->id], $this->used($user->id, 12));
    }
}
