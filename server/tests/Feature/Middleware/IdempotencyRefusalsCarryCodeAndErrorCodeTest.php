<?php

declare(strict_types=1);

namespace Tests\Feature\Middleware;

use App\Http\Middleware\EnsureIdempotentRequest;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The 409 "duplicate request already in progress" (and every other body this middleware builds itself) said its code under `errorCode` only.
 * Every body now also carries `code`, with the same numeric value as `errorCode` (the int 0). This is a compatibility step, not a fix of the gift app:
 * the client learns "still running, retry" from a 409 that has NO textual `code` (the app's error layer keeps `code` only when it is a string), so
 * `code` must stay a number. Turning it into a string without coordinating with the gift app would turn the retry into a final failure and bring
 * back the double charge.
 */
final class IdempotencyRefusalsCarryCodeAndErrorCodeTest extends TestCase
{
    use DatabaseTransactions;

    private const USER_ID = 987654321;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function request(?string $key, array $input = ['gift' => 1]): Request
    {
        $request = Request::create('/api/test-pay', 'POST', $input);
        if ($key !== null) {
            $request->headers->set('Idempotency-Key', $key);
        }
        $user = new User();
        $user->id = self::USER_ID;
        $request->setUserResolver(fn () => $user);

        return $request;
    }

    private function runThrough(Request $request, ?string $mode, ?\Closure $next = null)
    {
        $next ??= fn () => new JsonResponse(['success' => true], 200);

        return app(EnsureIdempotentRequest::class)->handle($request, $next, 'test-pay', $mode);
    }

    /** @return array<string, mixed> */
    private function bodyOf(JsonResponse $response): array
    {
        return json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
    }

    private function assertBothKeys(array $body, string $message): void
    {
        $this->assertArrayHasKey('code', $body);
        $this->assertArrayHasKey('errorCode', $body);
        $this->assertSame(0, $body['code']);
        $this->assertSame(0, $body['errorCode']);
        $this->assertFalse($body['success']);
        $this->assertSame($message, $body['message']);
        $this->assertNull($body['data']);
    }

    public function test_a_duplicate_while_the_first_runs_in_inline_mode_carries_code_and_errorCode(): void
    {
        $key = 'k-inline-1';
        Cache::add('idem_inline:' . self::USER_ID . ':test-pay:' . sha1($key), 1, 60);

        $response = $this->runThrough($this->request($key), 'inline');

        $this->assertSame(409, $response->getStatusCode());
        $this->assertBothKeys($this->bodyOf($response), 'duplicate request already in progress, retry shortly');
    }

    public function test_a_duplicate_while_the_first_runs_in_default_mode_carries_code_and_errorCode(): void
    {
        $first = $this->request('k-default-1');
        IdempotencyKey::create([
            'user_id' => self::USER_ID,
            'endpoint' => 'test-pay',
            'idempotency_key' => 'k-default-1',
            'request_fingerprint' => $this->fingerprintOf($first),
            'status' => 'processing',
        ]);

        $response = $this->runThrough($this->request('k-default-1'), null);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertBothKeys($this->bodyOf($response), 'duplicate request already in progress, retry shortly');
    }

    public function test_the_same_key_for_a_different_request_carries_code_and_errorCode(): void
    {
        IdempotencyKey::create([
            'user_id' => self::USER_ID,
            'endpoint' => 'test-pay',
            'idempotency_key' => 'k-other-1',
            'request_fingerprint' => $this->fingerprintOf($this->request('k-other-1', ['gift' => 2])),
            'status' => 'completed',
            'response_status' => 200,
            'response_body' => '{"success":true}',
        ]);

        $response = $this->runThrough($this->request('k-other-1', ['gift' => 1]), null);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertBothKeys($this->bodyOf($response), 'idempotency key already used for a different request');
    }

    public function test_a_missing_required_key_and_a_bad_key_carry_code_and_errorCode(): void
    {
        $missing = $this->runThrough($this->request(null), 'required');
        $this->assertSame(422, $missing->getStatusCode());
        $this->assertBothKeys($this->bodyOf($missing), 'Idempotency-Key header is required');

        $bad = $this->runThrough($this->request(str_repeat('x', 121)), null);
        $this->assertSame(400, $bad->getStatusCode());
        $this->assertBothKeys($this->bodyOf($bad), 'invalid Idempotency-Key');
    }

    public function test_the_unknown_outcome_answer_recorded_after_a_throw_carries_code_and_errorCode(): void
    {
        try {
            $this->runThrough($this->request('k-throw-1'), null, function () {
                throw new \RuntimeException('boom');
            });
            $this->fail('the throw must reach the caller');
        } catch (\RuntimeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }

        $row = IdempotencyKey::where('user_id', self::USER_ID)->where('idempotency_key', 'k-throw-1')->firstOrFail();
        $this->assertSame(500, (int) $row->response_status);
        $this->assertBothKeys(
            json_decode($row->response_body, true, 512, JSON_THROW_ON_ERROR),
            'the original request failed with an unknown outcome; check the result before sending it again'
        );
    }

    public function test_the_unknown_outcome_answer_after_a_throw_past_the_commit_in_inline_mode_carries_code_and_errorCode(): void
    {
        $response = $this->runThrough($this->request('k-after-commit-1'), 'inline', function () {
            DB::afterCommit(function () {
                throw new \RuntimeException('after-commit boom');
            });

            return new JsonResponse(['success' => true], 200);
        });

        $message = 'the original request failed with an unknown outcome; check the result before sending it again';
        $this->assertSame(500, $response->getStatusCode());
        $this->assertBothKeys($this->bodyOf($response), $message);

        $row = IdempotencyKey::where('user_id', self::USER_ID)->where('idempotency_key', 'k-after-commit-1')->firstOrFail();
        $this->assertSame('completed', $row->status);
        $this->assertSame(500, (int) $row->response_status);
        $this->assertBothKeys(json_decode($row->response_body, true, 512, JSON_THROW_ON_ERROR), $message);
    }

    public function test_an_old_stored_answer_without_code_is_replayed_raw_in_both_modes(): void
    {
        $old = '{"success":false,"errorCode":0,"message":"old answer","data":null}';
        IdempotencyKey::create([
            'user_id' => self::USER_ID,
            'endpoint' => 'test-pay',
            'idempotency_key' => 'k-old-1',
            'request_fingerprint' => $this->fingerprintOf($this->request('k-old-1')),
            'status' => 'completed',
            'response_status' => 500,
            'response_body' => $old,
        ]);

        $default = $this->runThrough($this->request('k-old-1'), null, fn () => $this->fail('a replay must not run the work'));
        $this->assertSame(500, $default->getStatusCode());
        $this->assertSame($old, $default->getContent());
        $this->assertSame('true', $default->headers->get('Idempotent-Replayed'));

        Cache::add('idem_inline:' . self::USER_ID . ':test-pay:' . sha1('k-old-1'), 1, 60);
        $inline = $this->runThrough($this->request('k-old-1'), 'inline', fn () => $this->fail('a replay must not run the work'));
        $this->assertSame(500, $inline->getStatusCode());
        $this->assertSame($old, $inline->getContent());
        $this->assertSame('true', $inline->headers->get('Idempotent-Replayed'));
    }

    private function fingerprintOf(Request $request): string
    {
        $m = new \ReflectionMethod(EnsureIdempotentRequest::class, 'fingerprint');
        $m->setAccessible(true);

        return $m->invoke(app(EnsureIdempotentRequest::class), $request);
    }
}
