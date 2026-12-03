<?php

namespace Tests\Feature\Security;

use App\Classes\AppSetting;
use App\Http\Middleware\LogApiRequestResponse;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * The api middleware group logged the whole request and the whole response for
 * any user id listed in settings()->get('debug_ids').
 *
 * The author already knew credentials must not reach the file - line 46 stripped
 * authorization / cookie / x-api-key out of the headers - but the same values
 * arrived through three other doors on the same line:
 *
 *   $request->all()   POST account/reset_password (routes/api.php:400, inside
 *                     the auth:sanctum group that opens at :228) reads
 *                     $request->password in ResetPasswordController:62 and :97,
 *                     so the NEW PASSWORD was written in clear text.
 *   fullUrl()         written twice per line, query string included, and tokens
 *                     do travel in the query (?token= on the webview pages).
 *   response body     AuthController:103 answers with auth_token, and
 *                     the realtime channel auth with a signed key.
 *
 * And custom_log was a `single` channel with no rotation, so anything written
 * stayed on disk forever.
 *
 * The middleware is exercised directly rather than through a route: the leak is
 * in the middleware, and going through the router would drag in the route's own
 * auth, throttling and feature gates without testing anything more.
 */
class ApiLoggerRedactionTest extends TestCase
{
    private const DEBUG_USER_ID = 90901;

    private string $logFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->logFile = storage_path('framework/testing/custom-log-'.uniqid().'.log');

        config([
            'logging.channels.custom_log' => [
                'driver' => 'single',
                'path' => $this->logFile,
                'level' => 'debug',
            ],
        ]);

        Log::forgetChannel('custom_log');
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('custom_log');

        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }

        parent::tearDown();
    }

    public function test_the_new_password_never_reaches_the_log_and_the_key_still_does(): void
    {
        $this->debugIds([self::DEBUG_USER_ID]);
        $this->actAsDebuggedUser();

        $this->dispatch(
            Request::create('/api/account/reset_password', 'POST', [
                'phone' => '201000000000',
                'type' => 1,
                'code' => '483920',
                'password' => 'Sup3rSecret!Pass',
                'password_confirmation' => 'Sup3rSecret!Pass',
            ])
        );

        $written = $this->written();

        $this->assertStringNotContainsString('Sup3rSecret!Pass', $written);
        $this->assertStringNotContainsString('483920', $written);

        $body = $this->loggedPayload()['request_body'];

        $this->assertSame('[redacted]', $body['password']);
        $this->assertSame('[redacted]', $body['password_confirmation']);
        $this->assertSame('[redacted]', $body['code']);
        // The non-secret half of the same request is untouched, which is the
        // only reason to keep the log at all.
        $this->assertSame('201000000000', $body['phone']);
    }

    public function test_a_token_in_the_response_is_not_written(): void
    {
        $this->debugIds([self::DEBUG_USER_ID]);
        $this->actAsDebuggedUser();

        $this->dispatch(
            Request::create('/api/login', 'POST', ['phone' => '201000000000']),
            new JsonResponse([
                'status' => true,
                'message' => 'logged',
                'data' => [
                    'id' => self::DEBUG_USER_ID,
                    'auth_token' => '77|liveBearerTokenValue',
                ],
            ])
        );

        $written = $this->written();

        $this->assertStringNotContainsString('77|liveBearerTokenValue', $written);

        $payload = $this->loggedPayload();

        $this->assertSame('[redacted]', $payload['response_body']['data']['auth_token']);
        $this->assertSame(self::DEBUG_USER_ID, $payload['response_body']['data']['id']);
    }

    private function dispatch(Request $request, ?JsonResponse $response = null): void
    {
        (new LogApiRequestResponse())->handle(
            $request,
            fn () => $response ?? new JsonResponse(['status' => true])
        );
    }

    private function debugIds(array $ids): void
    {
        $settings = new class extends AppSetting
        {
            public array $values = [];

            public function get($key = null)
            {
                return $key ? ($this->values[$key] ?? null) : $this->values;
            }
        };

        $settings->values = ['debug_ids' => $ids, 'header_log' => false];

        $this->app->instance(AppSetting::class, $settings);
    }

    private function actAsDebuggedUser(): void
    {
        $user = new User();
        $user->id = self::DEBUG_USER_ID;

        Auth::setUser($user);
    }

    private function written(): string
    {
        $this->assertFileExists($this->logFile, 'the middleware wrote nothing at all');

        return (string) file_get_contents($this->logFile);
    }

    private function loggedPayload(): array
    {
        $written = $this->written();
        $json = substr($written, (int) strpos($written, '{'));

        $decoded = json_decode(trim($json), true);

        $this->assertIsArray($decoded, 'the log line is not the JSON payload it claims to be');

        return $decoded;
    }
}
