<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The demo's room voice was down for days because the engine answered 401 invalid_credentials and the mint turned that into a bare
 * 500 "Failed to generate token" without a line in the log. The refusal (and the unreachable engine) must now say why, and must never
 * write the credentials.
 */
class StreamTokenFailureLogTest extends TestCase
{
    use DatabaseTransactions;

    private const SECRET = 'qa-secret-zzz-do-not-log';

    private const APP_ID = 'qa-app-id-zzz';

    private const KEY = 'qa-app-key-zzz';

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the MySQL test database');
        }
        Cache::flush();
        Queue::fake();
        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', self::APP_ID);
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', self::SECRET);
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        Sanctum::actingAs(User::factory()->create());
    }

    private function mint()
    {
        return $this->postJson('api/stream/token', ['room_name' => 'qa-room-log', 'service' => 'rooms', 'role' => 'audience']);
    }

    /** @return list<array> the contexts of every "not minted" line written */
    private function lines(): array
    {
        return $this->logged;
    }

    /** @var list<array> */
    private array $logged = [];

    private function collectLog(): void
    {
        $this->logged = [];
        Log::spy();
        Log::shouldReceive('warning')->andReturnUsing(function ($message, $context = []) {
            if ($message === 'UTD-STREAM token not minted') {
                $this->logged[] = $context;
            }
        });
        // every other level is a no-op on the spy
    }

    public function test_a_401_invalid_credentials_is_logged_with_its_code_and_status_and_the_answer_stays_500(): void
    {
        Http::fake(['*/token' => Http::response(['code' => 'invalid_credentials', 'message' => 'Invalid credentials'], 401)]);
        $this->collectLog();

        $response = $this->mint();

        $response->assertStatus(500);
        $this->assertSame('Failed to generate token', $response->json('message'));
        $this->assertCount(1, $this->lines());
        $context = $this->lines()[0];
        $this->assertSame('invalid_credentials', $context['code']);
        $this->assertSame(401, $context['status']);
        $this->assertSame('http_error', $context['reason']);
        $this->assertSame('qa-room-log', $context['room']);
        $this->assertIsInt($context['user_id']);
        $this->assertSame('Invalid credentials', $context['message']);
    }

    public function test_an_unreachable_engine_is_logged_with_the_transport_reason(): void
    {
        Http::fake(['*/token' => fn () => throw new ConnectionException('cURL error 28: timed out')]);
        $this->collectLog();

        $this->mint()->assertStatus(500);

        $this->assertCount(1, $this->lines());
        $this->assertSame('transport', $this->lines()[0]['reason']);
        $this->assertNull($this->lines()[0]['status']);
        $this->assertNull($this->lines()[0]['code']);
    }

    public function test_no_credential_reaches_the_log_context(): void
    {
        Http::fake(['*/token' => Http::response(['code' => 'invalid_credentials', 'message' => 'Invalid credentials'], 401)]);
        $this->collectLog();

        $this->mint();

        $this->assertCount(1, $this->lines());
        $written = json_encode($this->lines()[0]);
        foreach ([self::SECRET, self::APP_ID, self::KEY, 'Authorization', 'Bearer', 'secret'] as $needle) {
            $this->assertStringNotContainsString($needle, $written, "the log line must not carry {$needle}");
        }
        $this->assertSame(['user_id', 'room', 'status', 'reason', 'code', 'message'], array_keys($this->lines()[0]));
    }

    public function test_a_banned_user_is_not_a_failure_line(): void
    {
        Http::fake(['*/token' => Http::response(['code' => 'user_banned', 'message' => 'User is banned'], 403)]);
        $this->collectLog();

        $this->mint()->assertStatus(403);

        $this->assertSame([], $this->lines(), 'a ban is a verdict on the person, not a broken engine');
    }

    public function test_the_engines_message_is_cut_at_200_characters_not_a_letter_more_or_less(): void
    {
        // Arabic letters: 2 bytes each, so a cut by bytes instead of characters would show as a different count
        $long = str_repeat('خطأ', 100);
        Http::fake(['*/token' => Http::response(['code' => 'invalid_credentials', 'message' => $long], 401)]);
        $this->collectLog();

        $this->mint()->assertStatus(500);

        $this->assertCount(1, $this->lines());
        $message = $this->lines()[0]['message'];
        $this->assertSame(200, mb_strlen($message), 'the log keeps 200 characters of a 300-character message');
        $this->assertSame(mb_substr($long, 0, 200), $message);
    }

    public function test_a_message_of_exactly_200_characters_is_kept_whole(): void
    {
        $exact = str_repeat('a', 200);
        Http::fake(['*/token' => Http::response(['code' => 'invalid_credentials', 'message' => $exact], 401)]);
        $this->collectLog();

        $this->mint();

        $this->assertSame($exact, $this->lines()[0]['message']);
    }
}
