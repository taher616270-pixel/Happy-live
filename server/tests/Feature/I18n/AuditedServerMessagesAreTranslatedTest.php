<?php

declare(strict_types=1);

namespace Tests\Feature\I18n;

use App\Contracts\Auth\BindsIdentity;
use App\Contracts\Auth\LoginMethod;
use App\Contracts\Auth\RecallsByColumn;
use App\Domain\Services\AuthService;
use App\Models\User;
use App\Services\UserService;
use App\Support\Auth\AuthMethodRegistry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

/**
 * The owner-bar audit of 2026-11-04 threw out six server findings with one reason, "the owner will not see it" (the app never makes the call, or only
 * a forged request reaches it). The base is sold to developers who build their own app on these endpoints, and the message of a refusal is the one thing
 * they show to their users: each sentence below is read in Arabic from the code path that says it.
 */
class AuditedServerMessagesAreTranslatedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        app()->setLocale('ar');
    }

    private function assertArabic(string $message, string $where): void
    {
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $message, "{$where}: said in English: [{$message}]");
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{4,}/', $message, "{$where}: English left in [{$message}]");
    }

    /** a sign-in method the test controls: any of the contracts a case needs */
    private function method(string $type, string ...$contracts): LoginMethod
    {
        $method = Mockery::mock(implode(', ', [LoginMethod::class, ...$contracts]));
        $method->shouldReceive('type')->andReturn($type);
        $method->shouldReceive('feature')->andReturn(null);

        return $method;
    }

    private function registry(LoginMethod ...$methods): void
    {
        $registry = new AuthMethodRegistry();
        foreach ($methods as $method) {
            $registry->register($method);
        }
        $this->app->instance(AuthMethodRegistry::class, $registry);
    }

    public function test_recall_account_with_nothing_to_recall_by_says_so_in_arabic(): void
    {
        $this->registry();

        try {
            app(AuthService::class)->recallAccount([]);
            $this->fail('a recall with no verified identity must be refused');
        } catch (\Exception $e) {
            $this->assertArabic($e->getMessage(), 'recallAccount, no identity');
        }
    }

    public function test_recall_account_for_an_account_that_is_not_there_says_so_in_arabic(): void
    {
        $method = $this->method('qa_recall', RecallsByColumn::class);
        $method->shouldReceive('recallColumns')->andReturn(['email']);
        $this->registry($method);

        try {
            app(AuthService::class)->recallAccount(['email' => 'nobody-' . uniqid() . '@example.test']);
            $this->fail('a recall of an account that was never deleted must be refused');
        } catch (\Exception $e) {
            $this->assertArabic($e->getMessage(), 'recallAccount, no such account');
        }
    }

    public function test_binding_two_new_identities_in_one_request_is_refused_in_arabic(): void
    {
        $methods = [];
        foreach (['qa_a', 'qa_b'] as $type) {
            $m = $this->method($type, BindsIdentity::class);
            $m->shouldReceive('carriesIdentity')->andReturn(true);
            $m->shouldReceive('holdsIdentity')->andReturn(false);
            $methods[] = $m;
        }
        $this->registry(...$methods);

        try {
            app(UserService::class)->bind(new User(), Request::create('/bind', 'POST'));
            $this->fail('two new identities in one request must be refused');
        } catch (\Exception $e) {
            $this->assertArabic($e->getMessage(), 'bind, two identities');
        }
    }

    public function test_binding_that_no_method_takes_is_refused_in_arabic(): void
    {
        $m = $this->method('qa_refuses', BindsIdentity::class);
        $m->shouldReceive('carriesIdentity')->andReturn(true);
        $m->shouldReceive('holdsIdentity')->andReturn(false);
        $m->shouldReceive('bindIdentity')->andReturn(false);
        $this->registry($m);

        try {
            app(UserService::class)->bind(new User(), Request::create('/bind', 'POST'));
            $this->fail('an identity no method takes must be refused');
        } catch (\Exception $e) {
            $this->assertArabic($e->getMessage(), 'bind, nobody takes it');
        }
    }

    public function test_the_tail_the_framework_glues_to_a_validation_message_is_arabic(): void
    {
        $two = ValidationException::withMessages(['a' => ['الأول'], 'b' => ['الثاني']])->getMessage();
        $three = ValidationException::withMessages(['a' => ['الأول'], 'b' => ['الثاني'], 'c' => ['الثالث']])->getMessage();

        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{3,}/', $two, 'one more error');
        $this->assertDoesNotMatchRegularExpression('/[A-Za-z]{3,}/', $three, 'two more errors');
        $this->assertStringContainsString('1', $two);
        $this->assertStringContainsString('2', $three);
    }

    public function test_the_realtime_sign_in_limit_answers_in_the_language_the_request_asked_for(): void
    {
        app()->setLocale('en');
        $request = Request::create('/api/broadcasting/auth', 'POST', [], [], [], ['HTTP_ACCEPT_LANGUAGE' => 'ar']);
        $limit = app(\Illuminate\Cache\RateLimiter::class)->limiter('realtime-auth')($request);

        $body = ($limit->responseCallback)($request, ['Retry-After' => 7])->getData(true);

        $this->assertArabic($body['message'], 'realtime-auth 429');
        $this->assertSame(7, $body['retry_after']);
    }

    public function test_the_panel_login_limit_page_prints_its_own_title_not_the_text_of_the_exception(): void
    {
        $email = 'qa-limit-' . uniqid();
        DB::table('admin_users')->insert(['email' => $email, 'password' => bcrypt('Secret#12345'), 'name' => 'qa limit', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);

        $last = null;
        for ($i = 1; $i <= 7; $i++) {
            $this->flushSession();
            $this->app['auth']->forgetGuards();
            $last = $this->post('/admin/login', ['email' => $email, 'password' => "guess-{$i}"]);
        }

        // ThrottleFailedPortalLogins and ThrottlePortalRecovery throw 'Too Many Attempts.': the page never prints it (it prints the framework's fixed
        // title), which is why those two sentences are left as they are
        $last->assertStatus(429);
        $this->assertStringNotContainsString('Too Many Attempts', (string) $last->getContent());
    }
}
