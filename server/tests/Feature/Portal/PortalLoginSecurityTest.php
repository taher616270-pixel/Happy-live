<?php

namespace Tests\Feature\Portal;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * What every login door of
 * the five panels owes whoever signs in - a session id nobody could have planted before
 * the login (session fixation), and a limit on how fast one account's password can be
 * guessed.
 */
class PortalLoginSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private const PASSWORD = 'Secret#12345';

    /** portal => [login path, admin_users.type] */
    private const PORTALS = [
        'admin' => ['admin/login', 'employee'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    private function account(string $type, string $label): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => "qa-sec-{$label}-" . substr(md5($type . $label), 0, 8), 'email' => "qa-sec-{$label}-" . substr(md5($type . $label), 0, 8), 'password' => Hash::make(self::PASSWORD),
            'name' => "QA sec {$label}", 'type' => $type, 
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Admin::findOrFail($id);
    }

    public static function portals(): array
    {
        return array_combine(array_keys(self::PORTALS), array_map(fn ($p) => [$p], array_keys(self::PORTALS)));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_successful_login_gives_the_browser_a_new_session_id(string $portal): void
    {
        [$path, $type] = self::PORTALS[$portal];
        $account = $this->account($type, $portal);

        // The id an attacker would have planted in the browser before the login: sent as the
        // session cookie, so the request really starts on it.
        $planted = str_repeat('a', 40);
        $cookie = config('session.cookie');

        $this->withCookie($cookie, $planted)->post('/' . $path, ['email' => $account->email, 'email' => $account->email, 'password' => 'not-the-password']);
        $this->assertSame($planted, session()->getId(), "{$portal}: control - a failed login leaves the planted id as it is, so this test can see a kept id");

        $this->app['auth']->forgetGuards();
        $this->withCookie($cookie, $planted)->post('/' . $path, ['email' => $account->email, 'email' => $account->email, 'password' => self::PASSWORD]);

        $this->assertSame((int) $account->id, (int) $this->app['auth']->guard('admin')->id(), "{$portal}: the login worked");
        $this->assertNotSame($planted, session()->getId(), "{$portal}: the session id survived the login (session fixation)");
    }

    /** /admin keeps its own named limiter (admin-login: five a minute per address). */
    public function test_guessing_the_admin_password_is_stopped_after_five_tries_a_minute(): void
    {
        [$path, $type] = self::PORTALS['admin'];
        $account = $this->account($type, 'admin');

        $statuses = [];
        for ($i = 1; $i <= 7; $i++) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $statuses[] = $this->post('/' . $path, ['email' => $account->email, 'email' => $account->email, 'password' => "guess-{$i}"])->getStatusCode();
        }

        $this->assertNotContains(429, array_slice($statuses, 0, 5), 'the first five tries are answered normally');
        $this->assertSame([429, 429], array_slice($statuses, 5), 'the sixth and seventh are refused');

        $this->flushSession();
        $this->app['auth']->forgetGuards();
        $this->post('/' . $path, ['email' => $account->email, 'email' => $account->email, 'password' => self::PASSWORD])->assertStatus(429);
        $this->assertFalse($this->app['auth']->guard('admin')->check(), 'a blocked login signs nobody in');
    }

    public function test_the_attempt_is_counted_before_the_password_is_looked_at(): void
    {
        $middleware = new \App\Http\Middleware\ThrottleFailedPortalLogins();
        $request = \Illuminate\Http\Request::create('/staff/login', 'POST', ['email' => 'Parallel', 'password' => 'x'], [], [], ['REMOTE_ADDR' => '203.0.113.77']);
        $request->setLaravelSession($this->app['session.store']);

        $seen = [];
        $middleware->handle($request, function () use (&$seen) {
            // the moment the controller would check the password: the attempt must already be on the books
            $seen = [
                'account+address' => \Illuminate\Support\Facades\RateLimiter::attempts('portal-login|203.0.113.77|staff/login|parallel'),
                'account' => \Illuminate\Support\Facades\RateLimiter::attempts('portal-login-user|parallel'),
                'address' => \Illuminate\Support\Facades\RateLimiter::attempts('portal-login-ip|203.0.113.77'),
            ];

            return response('');
        });

        $this->assertSame(['account+address' => 1, 'account' => 1, 'address' => 1], $seen);
    }

}
