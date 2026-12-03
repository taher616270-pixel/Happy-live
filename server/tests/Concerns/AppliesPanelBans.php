<?php

namespace Tests\Concerns;

use App\Admin\Actions\BanUser;
use App\Models\Admin;
use App\Models\User;
use Encore\Admin\Facades\Admin as AdminFacade;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Applies and lifts bans through the real panel actions, signed in as a
 * platform administrator, so a test measures what the panel writes rather than
 * a row it inserted by hand.
 */
trait AppliesPanelBans
{
    use ProvisionsAdminRbac;

    private ?Admin $banOperator = null;

    protected function banOperator(): Admin
    {
        if ($this->banOperator) {
            return $this->banOperator;
        }

        $id = DB::table('admin_users')->insertGetId([
            'email' => 'i123_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'ban operator',
            'type' => 'employee', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_users')->insert([
            'role_id' => $this->adminRoleId('administrator', ['name' => 'Administrator']),
            'user_id' => $id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->banOperator = Admin::findOrFail($id);
    }

    /** @param array<string, mixed> $input */
    protected function applyPanelBan(User $user, array $input)
    {
        return $this->runAsOperator(BanUser::class, array_merge([
            'uid' => $user->id,
            'description' => 'reason',
        ], $input));
    }

    protected function liftPanelBans(User $user)
    {
        $lifted = \App\Domain\Services\BanLifter::lift(\App\Models\Ban::query()->where(fn ($q) => $q->where('user_id', $user->id)->when($user->uid, fn ($w) => $w->orWhere('uid', $user->uid))), $this->banOperator()->id);
        \App\Services\BanGuard::invalidate($user);

        return $lifted;
    }

    private function runAsOperator(string $action, array $input)
    {
        $previousGuard = Auth::getDefaultDriver();
        Auth::shouldUse('admin');
        AdminFacade::guard()->login($this->banOperator());

        $request = Request::create('/admin/_handle_action_', 'POST', $input);
        $this->app->instance('request', $request);

        try {
            return app($action)->handle($request);
        } finally {
            AdminFacade::guard()->logout();
            Auth::shouldUse($previousGuard);
        }
    }

    /** The route answering $method $uri runs banned:<restriction>. */
    protected function assertRouteCarriesRestriction(string $method, string $uri, string $restriction): void
    {
        $route = app('router')->getRoutes()->match(Request::create($uri, $method));
        $middleware = array_diff($route->gatherMiddleware(), $route->excludedMiddleware());

        $this->assertContains('banned:' . $restriction, $middleware, "{$method} {$uri} is not guarded by {$restriction}");
    }

    /** A request from a user under a restriction is refused with 377 and the translated message. */
    protected function assertRefusedByRestriction(User $user, string $method, string $uri, array $data = [])
    {
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        \Laravel\Sanctum\Sanctum::actingAs($user);

        $response = $this->json($method, $uri, $data);

        $this->assertSame(377, $response->getStatusCode(), "{$method} {$uri} answered " . $response->getStatusCode() . ': ' . substr((string) $response->getContent(), 0, 200));

        $restriction = (string) DB::table('bans')->where('user_id', $user->id)->whereNull('lifted_at')->whereNotNull('restriction')->value('restriction');
        $this->assertStringContainsString(\App\Support\BanRestrictions::label($restriction), (string) $response->json('message'));

        return $response;
    }

    /** a restriction of the test's own: the base registers none (every restriction is a feature's) */
    protected function testRestriction(): string
    {
        \App\Support\BanRestrictions::register('base-test', 'qa_restriction');

        return 'qa_restriction';
    }

    protected function appUser(array $attributes = []): User
    {
        return User::factory()->create(array_merge(\App\Support\Identity\UserNumber::hasUid() ? ['uid' => (string) random_int(10000000, 99999999)] : [], $attributes));
    }
}
