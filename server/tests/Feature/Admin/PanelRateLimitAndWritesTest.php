<?php

namespace Tests\Feature\Admin;

use App\Http\Middleware\AdminAccessControl;
use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The panel's request limit and the two database writes on every panel request.
 *
 * The limit was 30 a minute per IP and its 429 was thrown inside a catch for \Throwable, so it never answered
 *       anything but 200. It is now 600 a minute per signed-in admin (per IP only before sign-in), and it answers 429.
 * Every request INSERTed an operation-log row and SELECTed `ips`. A request that only reads writes nothing now,
 *       and `ips` is looked at once per (account, ip) per five minutes. Writes keep being logged.
 */
class PanelRateLimitAndWritesTest extends TestCase
{
    use ProvisionsAdminRbac, DatabaseTransactions;

    private Admin $a;

    private Admin $b;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin screens need the MySQL schema.');
        }

        Cache::flush();

        DB::table('admin_users')->where('id', 1)->delete();
        foreach (['a', 'b'] as $who) {
            $id = (int) DB::table('admin_users')->insertGetId([
                'email' => "qa-439-{$who}-" . uniqid(), 'password' => bcrypt('x'), 'name' => "QA 439 {$who}",
                'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('admin_role_users')->insertOrIgnore([
                'role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->{$who} = Admin::find($id);
        }
    }

    private function as(Admin $admin): self
    {
        $this->defaultHeaders = [];   // withHeaders() sticks to the test: each request starts with the headers it names
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin');
    }

    private function writes(array $sql): array
    {
        return array_values(array_filter($sql, fn ($s) => (bool) preg_match('/^\s*(insert|update|delete|replace)\b/i', $s)));
    }

    public function test_the_default_limit_is_six_hundred_a_minute(): void
    {
        $default = (new \ReflectionMethod(AdminAccessControl::class, 'handle'))->getParameters()[2]->getDefaultValue();

        $this->assertSame('600', $default);
    }

}
