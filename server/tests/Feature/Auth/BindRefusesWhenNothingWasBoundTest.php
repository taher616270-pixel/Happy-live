<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Contracts\Auth\BindsIdentity;
use App\Contracts\Auth\LoginMethod;
use App\Errors\AppError;
use App\Models\User;
use App\Services\UserService;
use App\Support\Auth\AuthMethodRegistry;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * POST account/bind answered "bind successful" for a request that bound nothing. Two cases are now a refusal (422, a translated message) with
 * nothing written:
 *  - the account already held an identity of the kind the request carried (UserService::bind left that kind out of what it wanted, and returned
 *    true without looking at whether any method had bound);
 *  - the request names a way of signing in that no open method serves. The base cannot see that (it knows no platform and no field of a bind),
 *    so it ASKS, last and only when nothing bound: `login.bind_asks_missing_method` (argument: the Request; answer: bool, true = refuse). The
 *    feature that knows the platforms answers; nobody answering is no refusal. Here a stand-in answers (`answerer()`), and the tests that do not
 *    register one are the base alone.
 * The base installs no method that binds, so these tests register two of their own on the base's own columns (email, firebase_uid).
 */
final class BindRefusesWhenNothingWasBoundTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // nothing answers the question before a test registers its own (an installed sign-in feature registers its answer at boot)
        FeatureCalls::flush();
    }

    protected function tearDown(): void
    {
        FeatureCalls::flush();
        parent::tearDown();
    }

    /** @var array<int, string> only the newest token of a user works, so one token per user */
    private array $tokens = [];

    /** @var list<array<int, mixed>> the arguments of every time the base put the question to the stand-in */
    private array $asked = [];

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer ' . ($this->tokens[$user->id] ??= $user->createToken('api_token')->plainTextToken)];
    }

    /**
     * a sign-in method that binds `$column` of the user from the request field `$field`, as the installed ones do (nothing when the user holds one);
     * with `$platform` it is a method of one platform: it claims the request when `qa_via` is exactly that and binds from `qa_token`. The platform
     * and the fields are made up, so the test means the same when add-ons are installed (an Apple or a Google method would claim `apple` or `id_token` too).
     */
    private function method(string $type, string $field, string $column, ?string $feature = null, ?string $platform = null): LoginMethod
    {
        $method = new class($type, $field, $column, $feature, $platform) implements LoginMethod, BindsIdentity {
            public function __construct(private string $type, private string $field, private string $column, private ?string $feature, private ?string $platform)
            {
            }

            public function type(): string
            {
                return $this->type;
            }

            public function feature(): ?string
            {
                return $this->feature;
            }

            public function loginRules(Request $request): array
            {
                return [];
            }

            public function registerRules(Request $request): array
            {
                return [];
            }

            public function authenticate(array $fields): User|JsonResponse
            {
                return response()->json([], 422);
            }

            public function register(Request $request): User|JsonResponse
            {
                return response()->json([], 422);
            }

            public function recallIdentity(Request $request): array
            {
                return [];
            }

            public function clientConfig(): array
            {
                return [];
            }

            public function carriesIdentity(Request $request): bool
            {
                return $this->platform === null ? $request->filled($this->field) : (string) $request->input('qa_via') === $this->platform;
            }

            public function holdsIdentity(User $user): bool
            {
                return (bool) $user->{$this->column};
            }

            public function bindIdentity(User $user, Request $request): bool
            {
                if (! $this->carriesIdentity($request) || $this->holdsIdentity($user)) {
                    return false;
                }
                $user->{$this->column} = (string) $request->input($this->platform === null ? $this->field : 'qa_token');

                return true;
            }
        };
        $this->app->make(AuthMethodRegistry::class)->register($method);

        return $method;
    }

    /** the feature that knows the platforms, as a stand-in: it answers `$answer` whatever the request says, and keeps every argument it was asked with */
    private function answerer(bool $answer, string $owner = 'qa_bind_asker'): void
    {
        FeatureCalls::register('login.bind_asks_missing_method', $owner, function (mixed ...$args) use ($answer): bool {
            $this->asked[] = $args;

            return $answer;
        });
    }

    private function mail(): string
    {
        return 'bind-' . bin2hex(random_bytes(4)) . '@example.test';
    }

    private function bind(User $user, array $body, array $headers = []): \Illuminate\Testing\TestResponse
    {
        return $this->withHeaders($this->bearer($user) + $headers)->postJson('/api/account/bind', $body);
    }

    /** @return array<string, mixed> the identity columns of the user row as the database holds them */
    private function row(User $user): array
    {
        return (array) DB::table('users')->where('id', $user->id)->first(['email', 'firebase_uid']);
    }

    public function test_an_identity_of_a_kind_the_account_holds_is_refused_with_a_422_and_nothing_is_written(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $held = $this->mail();
        $user = User::factory()->create(['email' => $held, 'firebase_uid' => null]);
        $before = $this->row($user);

        $res = $this->bind($user, ['mail_identity' => $this->mail()]);

        $res->assertStatus(422);
        $this->assertFalse((bool) $res->json('success'), 'the answer says it failed');
        $this->assertSame('auth.login_method_already_linked', $res->json('code'));
        $this->assertNotSame('bind successful', $res->json('message'));
        $this->assertSame($before, $this->row($user), 'the row is exactly as it was');
        $this->assertSame($held, $this->row($user)['email']);
    }

    public function test_the_refusal_is_worded_in_the_language_of_the_request_not_as_a_key(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $user = User::factory()->create(['email' => $this->mail(), 'firebase_uid' => null]);

        $en = $this->bind($user, ['mail_identity' => $this->mail()], ['X-localization' => 'en'])->assertStatus(422);
        $ar = $this->bind($user, ['mail_identity' => $this->mail()], ['X-localization' => 'ar'])->assertStatus(422);

        $this->assertSame(__('errors.auth.login_method_already_linked', [], 'en'), $en->json('message'));
        $this->assertSame(__('errors.auth.login_method_already_linked', [], 'ar'), $ar->json('message'));
        $this->assertNotSame($en->json('message'), $ar->json('message'));
        foreach ([$en->json('message'), $ar->json('message')] as $text) {
            $this->assertStringNotContainsString('login_method_already_linked', $text, 'a translated sentence, not the key');
            $this->assertNotSame('', trim($text));
        }
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $ar->json('message'));
    }

    public function test_the_service_throws_the_app_error_and_leaves_the_user_row_as_it_was(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $held = $this->mail();
        $user = User::factory()->create(['email' => $held, 'firebase_uid' => null]);
        $before = $this->row($user);
        $savedAt = DB::table('users')->where('id', $user->id)->value('updated_at');
        $this->travel(5)->minutes();

        try {
            app(UserService::class)->bind($user, Request::create('/api/account/bind', 'POST', ['mail_identity' => $this->mail()]));
            $this->fail('a bind that bound nothing returned');
        } catch (AppError $e) {
            $this->assertSame('auth.login_method_already_linked', $e->errorCode);
            $this->assertSame(422, $e->status());
        }
        $this->assertSame($before, $this->row($user));
        $this->assertSame($savedAt, DB::table('users')->where('id', $user->id)->value('updated_at'), 'the user was not saved');
    }

    public function test_an_identity_the_account_lacks_still_binds_and_answers_success(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);
        $new = $this->mail();

        $res = $this->bind($user, ['mail_identity' => $new]);

        $res->assertOk();
        $this->assertSame($new, $this->row($user)['email']);
    }

    public function test_a_held_identity_riding_along_with_a_new_one_binds_the_new_one(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $this->method('uid_bind', 'uid_identity', 'firebase_uid');
        $held = $this->mail();
        $user = User::factory()->create(['email' => $held, 'firebase_uid' => null]);

        $res = $this->bind($user, ['mail_identity' => $this->mail(), 'uid_identity' => 'uid-' . bin2hex(random_bytes(4))]);

        $res->assertOk();
        $row = $this->row($user);
        $this->assertStringStartsWith('uid-', (string) $row['firebase_uid'], 'the identity the account lacked was bound');
        $this->assertSame($held, $row['email'], 'the held one is left as it is');
    }

    public function test_a_request_whose_every_identity_is_already_held_is_refused(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $this->method('uid_bind', 'uid_identity', 'firebase_uid');
        $user = User::factory()->create(['email' => $this->mail(), 'firebase_uid' => 'held-' . bin2hex(random_bytes(4))]);
        $before = $this->row($user);

        $res = $this->bind($user, ['mail_identity' => $this->mail(), 'uid_identity' => 'another-' . bin2hex(random_bytes(4))]);

        $res->assertStatus(422);
        $this->assertSame('auth.login_method_already_linked', $res->json('code'));
        $this->assertSame($before, $this->row($user));
    }

    public function test_a_request_that_carries_no_identity_is_still_a_success(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $user = User::factory()->create(['email' => $this->mail(), 'firebase_uid' => null]);

        $this->bind($user, [])->assertOk();
        $this->bind($user, ['something_else' => 'x'])->assertOk();
    }

    public function test_the_other_refusals_keep_their_own_answer(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $this->method('uid_bind', 'uid_identity', 'firebase_uid');
        // switched off in the panel: the method stays installed (registered) but is not available
        \App\Models\AppFeature::create(['slug' => 'qa_bind_off', 'name' => 'QA bind off', 'status' => 0]);
        $this->method('off_bind', 'off_identity', 'email', 'qa_bind_off');
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);

        $two = $this->bind($user, ['mail_identity' => $this->mail(), 'uid_identity' => 'uid-' . bin2hex(random_bytes(4))], ['X-localization' => 'en']);
        $this->assertSame(407, $two->getStatusCode(), 'two new identities: refused as a whole, as before');
        $this->assertSame(trans('Bind one sign-in identity at a time.', [], 'en'), $two->json('message'));
        $this->assertNull($this->row($user)['email']);
        $this->assertNull($this->row($user)['firebase_uid']);

        $switchedOff = $this->bind($user, ['off_identity' => $this->mail()], ['X-localization' => 'en']);
        $this->assertSame(407, $switchedOff->getStatusCode(), 'a method that is switched off: refused, as before');
        $this->assertSame(trans('This sign-in method is not available.', [], 'en'), $switchedOff->json('message'));
    }

    public function test_nobody_answering_the_question_is_no_refusal_the_base_alone_names_no_platform(): void
    {
        $this->method('uid_platform', 'unused', 'firebase_uid', null, 'qa_platform');
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);
        $this->assertFalse(FeatureCalls::has('login.bind_asks_missing_method'), 'no feature answers the question here');

        // a name nobody serves, the wrong case of one that is served, an empty one, and no field at all: the base cannot judge any of them
        foreach ([['qa_via' => 'myspace', 'qa_token' => 'tok'], ['qa_via' => 'QA_Platform', 'qa_token' => 'tok'], ['qa_via' => ''], [], ['qa_via' => null]] as $body) {
            $res = $this->bind($user, $body);

            $res->assertOk();
            $this->assertSame('bind successful', $res->json('message'));
        }
        $this->assertSame(['email' => null, 'firebase_uid' => null], $this->row($user), 'and nothing was bound');
    }

    public function test_a_true_answer_refuses_a_bind_that_bound_nothing_with_the_login_routes_own_error_and_nothing_is_written(): void
    {
        $this->method('uid_platform', 'unused', 'firebase_uid', null, 'qa_platform');
        $this->answerer(true);
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);

        $en = $this->bind($user, ['qa_via' => 'myspace', 'qa_token' => 'tok-' . bin2hex(random_bytes(4))], ['X-localization' => 'en']);
        $ar = $this->bind($user, ['qa_via' => 'myspace', 'qa_token' => 'tok-' . bin2hex(random_bytes(4))], ['X-localization' => 'ar']);

        foreach ([$en, $ar] as $res) {
            $res->assertStatus(422);
            $this->assertFalse((bool) $res->json('success'));
            $this->assertSame('auth.invalid_login_method', $res->json('code'));
            $this->assertNotSame('bind successful', $res->json('message'));
        }
        $this->assertSame(__('errors.auth.invalid_login_method', [], 'en'), $en->json('message'));
        $this->assertSame(__('errors.auth.invalid_login_method', [], 'ar'), $ar->json('message'));
        $this->assertNotSame($en->json('message'), $ar->json('message'));
        $this->assertCount(2, $this->asked, 'one question per bind');
        $this->assertSame(['email' => null, 'firebase_uid' => null], $this->row($user));
    }

    public function test_the_service_does_not_save_the_user_when_the_answer_is_true(): void
    {
        $this->method('uid_platform', 'unused', 'firebase_uid', null, 'qa_platform');
        $this->answerer(true);
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);
        $savedAt = DB::table('users')->where('id', $user->id)->value('updated_at');
        $this->travel(5)->minutes();

        try {
            app(UserService::class)->bind($user, Request::create('/api/account/bind', 'POST', ['qa_via' => 'myspace', 'qa_token' => 'tok']));
            $this->fail('a bind the feature said names a method nobody serves returned');
        } catch (AppError $e) {
            $this->assertSame('auth.invalid_login_method', $e->errorCode);
            $this->assertSame(422, $e->status());
        }
        $this->assertSame($savedAt, DB::table('users')->where('id', $user->id)->value('updated_at'), 'the user was not saved');
    }

    public function test_a_false_answer_is_no_refusal_and_the_question_carries_the_request_alone(): void
    {
        $this->method('uid_platform', 'unused', 'firebase_uid', null, 'qa_platform');
        $this->answerer(false);
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);

        $this->bind($user, ['qa_via' => 'myspace', 'qa_token' => 'tok'])->assertOk();

        $this->assertCount(1, $this->asked, 'asked once');
        $this->assertCount(1, $this->asked[0], 'the Request is the only argument');
        $this->assertInstanceOf(Request::class, $this->asked[0][0]);
        $this->assertSame('myspace', $this->asked[0][0]->input('qa_via'), 'it is the request being bound');
        $this->assertSame('tok', $this->asked[0][0]->input('qa_token'));
        $this->assertSame(['email' => null, 'firebase_uid' => null], $this->row($user));
    }

    public function test_the_question_is_not_asked_when_a_method_bound_whatever_the_answer_would_be(): void
    {
        $this->method('uid_platform', 'unused', 'firebase_uid', null, 'qa_platform');
        $this->answerer(true);
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);
        $token = 'sub-' . bin2hex(random_bytes(4));

        $this->bind($user, ['qa_via' => 'qa_platform', 'qa_token' => $token])->assertOk();

        $this->assertSame($token, $this->row($user)['firebase_uid']);
        $this->assertSame([], $this->asked, 'a bind that bound is no question');
    }

    public function test_a_held_identity_is_refused_with_its_own_answer_and_nobody_is_asked(): void
    {
        $this->method('uid_platform', 'unused', 'firebase_uid', null, 'qa_platform');
        $this->answerer(true);
        $user = User::factory()->create(['email' => null, 'firebase_uid' => 'held-' . bin2hex(random_bytes(4))]);
        $before = $this->row($user);

        $res = $this->bind($user, ['qa_via' => 'qa_platform', 'qa_token' => 'other-' . bin2hex(random_bytes(4))]);

        $res->assertStatus(422);
        $this->assertSame('auth.login_method_already_linked', $res->json('code'));
        $this->assertSame($before, $this->row($user));
        $this->assertSame([], $this->asked, 'the held identity answers first');
    }

    public function test_a_name_riding_along_with_a_new_identity_does_not_stop_it_and_is_not_asked_about(): void
    {
        $this->method('mail_bind', 'mail_identity', 'email');
        $this->answerer(true);
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);
        $new = $this->mail();

        $this->bind($user, ['qa_via' => 'myspace', 'mail_identity' => $new])->assertOk();

        $this->assertSame($new, $this->row($user)['email'], 'only a bind that bound nothing is refused: the identity the account lacked still binds');
        $this->assertSame([], $this->asked);
    }

    public function test_a_feature_that_is_switched_off_answers_nothing_so_the_base_does_not_refuse(): void
    {
        \App\Models\AppFeature::create(['slug' => 'qa_bind_asker_off', 'name' => 'QA bind asker off', 'status' => 0]);
        $this->answerer(true, 'qa_bind_asker_off');
        $user = User::factory()->create(['email' => null, 'firebase_uid' => null]);

        $this->bind($user, ['qa_via' => 'myspace', 'qa_token' => 'tok'])->assertOk();

        $this->assertSame([], $this->asked, 'a switched-off feature is not asked');
    }
}
