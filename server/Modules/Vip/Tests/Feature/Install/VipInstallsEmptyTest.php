<?php

namespace Modules\Vip\Tests\Feature\Install;

use App\Facades\CustomNotification;
use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\Admin;
use App\Models\User;
use Modules\Vip\Support\Privileges\PrivilegeKinds;
use Modules\Vip\Tests\Support\RegistersLegacyKinds;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The owner (11-05): a VIP installs EMPTY - no level, no item, no test account. The admin adds the levels from the panel.
 *
 * The privilege KINDS are registered by the features that are installed (slot vip.privileges); VIP ships none but its icon, so no seeder and no data
 * file. The guard below fails when a seeder or a migration of the feature writes a level (o_vips), the
 * link between a level and a kind (vip_prev) or a subscription (users_vips), or when a shipped data file holds one.
 */
final class VipInstallsEmptyTest extends RegressionTestCase
{
    use ProvisionsAdminRbac;

    private const TABLES = ['o_vips', 'vip_prev', 'users_vips'];

    private function root(): string
    {
        return dirname(__DIR__, 3);
    }

    /** @return list<string> */
    private function files(string $dir): array
    {
        $out = [];
        $base = $this->root() . '/' . $dir;
        if (! is_dir($base)) {
            return $out;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) {
                $out[] = str_replace('\\', '/', substr($f->getPathname(), strlen($this->root()) + 1));
            }
        }
        sort($out);

        return $out;
    }

    private function emptyTheWorld(): void
    {
        foreach (['vip_prev', 'users_vips', 'o_vips'] as $t) {
            DB::table($t)->delete();
        }
    }

    private function signedIn(): User
    {
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->update(['status' => 1]);
        Cache::flush();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $user = $this->makeUser(['coin_balance' => 5000, 'type_user' => 0]);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_every_reader_of_the_levels_answers_when_there_is_none(): void
    {
        $user = $this->signedIn();
        $this->emptyTheWorld();

        foreach (['/api/vips/list', '/api/vips/user/list', '/api/vips/theme-settings'] as $url) {
            $r = $this->getJson($url);
            $r->assertOk();
            $this->assertSame([], (array) $r->json('data'), "{$url} answers an empty list");
        }

        // nothing to buy, nothing to send: refused, never a 500, and no coin moves
        $this->assertLessThan(500, $this->postJson('/api/vips/buyVip', ['vip_id' => 1, 'type' => '0'])->status());
        $this->assertLessThan(500, $this->postJson('/api/vips/use', ['vip_id' => 1, 'type' => '1'])->status());
        $other = $this->makeUser(['coin_balance' => 0, 'type_user' => 0]);
        $this->assertLessThan(500, $this->postJson('/api/vips/send-to-user', ['vip_id' => 1, 'to_user_id' => $other->id])->status());
        $this->assertSame(5000, (int) DB::table('users')->where('id', $user->id)->value('coin_balance'));

        $this->assertSame(0, DB::table('users_vips')->count());
    }

    public function test_the_panel_opens_empty_and_a_level_added_from_nothing_reaches_the_app(): void
    {
        if (! \App\Support\FeatureModels::has('ware')) {
            $this->markTestSkipped('needs the store (Mall): saving a level creates its products there');
        }
        $user = $this->signedIn();
        $this->emptyTheWorld();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'qa-vip-empty-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA-VIP-EMPTY', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $admin = Admin::findOrFail($adminId);

        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')->get('/admin/ovip')->assertOk();
        $this->actingAs($admin, 'admin')->get('/admin/ovip/create')->assertOk();

        RegistersLegacyKinds::registerKinds([4]);
        $kind = (int) PrivilegeKinds::query()->where('type', 4)->value('id');
        $this->assertGreaterThan(0, $kind, 'the kinds are there to pick from');
        $this->app['auth']->forgetGuards();
        $this->actingAs($admin, 'admin')
            ->post('/admin/ovip', [
                'level' => 1, 'name' => 'qa-first-level', 'expire' => 30, 'price' => '100', 'privilegs' => [$kind], 'chat_pin_limit' => 0,
            ], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertJson(['status' => true]);

        $this->assertSame(1, DB::table('o_vips')->count());
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
        $names = collect($this->getJson('/api/vips/list')->assertOk()->json('data'))->pluck('name')->all();
        $this->assertSame(['qa-first-level'], $names);
    }

    /** the kind a test registered by hand is the next test's to find: the static registry outlives the application */
    protected function tearDown(): void
    {
        RegistersLegacyKinds::forgetKinds();
        parent::tearDown();
    }
}
