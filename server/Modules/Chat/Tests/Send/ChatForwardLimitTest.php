<?php

namespace Modules\Chat\Tests\Send;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Support\ForwardLimit;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

/** A forward copies the stored files, so one person may forward only so many messages a minute (the admin's number, 30 by default). */
final class ChatForwardLimitTest extends TestCase
{
    use DatabaseTransactions;
    use OpensChatSwitches;

    private User $sender;

    private User $peer;

    private User $third;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
        DB::table('settings')->where('key', ForwardLimit::KEY)->delete();
        $this->sender = User::factory()->create();
        $this->peer = User::factory()->create();
        $this->third = User::factory()->create();
        Sanctum::actingAs($this->sender);
    }

    private function send(User $to, array $body, string $key)
    {
        return $this->withHeader('Idempotency-Key', $key)->postJson('/api/Chat-Message', ['user_id' => $to->id] + $body);
    }

    private function source(string $key): int
    {
        $this->send($this->peer, ['message' => 'meet at nine'], $key)->assertSuccessful();

        return (int) DB::table('chat_messages')->where('client_key', $key)->value('id');
    }

    public function test_the_default_is_thirty_a_minute_and_the_admin_number_replaces_it(): void
    {
        $this->assertSame(30, ForwardLimit::perMinute());

        (new SettingsService())->set(ForwardLimit::KEY, '7');
        $this->assertSame(7, ForwardLimit::perMinute());

        (new SettingsService())->set(ForwardLimit::KEY, 'lots');
        $this->assertSame(30, ForwardLimit::perMinute(), 'a value that is not a number falls back to the default');
    }

    public function test_the_forward_after_the_limit_is_refused_with_a_429_in_the_users_language(): void
    {
        \App\Models\Language::updateOrCreate(['code' => 'ar'], ['name' => 'Arabic', 'native_name' => 'العربية', 'direction' => 'rtl', 'is_enabled' => true]);
        \App\Models\Language::flushRegistry();
        (new SettingsService())->set(ForwardLimit::KEY, '2');
        $source = $this->source('fl-src-1');

        $this->send($this->third, ['forward_of' => $source], 'fl-copy-1')->assertSuccessful();
        $this->send($this->third, ['forward_of' => $source], 'fl-copy-2')->assertSuccessful();
        $third = $this->withHeader('X-localization', 'ar')->send($this->third, ['forward_of' => $source], 'fl-copy-3');

        $third->assertStatus(429)->assertJsonPath('code', 'forward_limit');
        $this->assertSame('أنت تحوّل الرسائل بسرعة كبيرة، حاول مرة أخرى بعد دقيقة', $third->json('message'));
        $this->assertSame(0, DB::table('chat_messages')->where('client_key', 'fl-copy-3')->count(), 'the refused forward wrote nothing');
    }

    public function test_only_a_forward_is_counted_and_each_person_has_their_own_count(): void
    {
        (new SettingsService())->set(ForwardLimit::KEY, '1');
        $source = $this->source('fl-src-2');
        $this->send($this->third, ['forward_of' => $source], 'fl-copy-4')->assertSuccessful();
        $this->send($this->third, ['forward_of' => $source], 'fl-copy-5')->assertStatus(429);

        $this->send($this->peer, ['message' => 'plain words'], 'fl-plain')->assertSuccessful();

        Sanctum::actingAs($this->peer);
        $this->send($this->third, ['forward_of' => $source], 'fl-other-person')->assertSuccessful();
    }

    public function test_the_group_and_channel_send_routes_carry_the_same_limiter(): void
    {
        foreach (['api/Chat-Message', 'api/groups/{group}/messages', 'api/channels/{channel}/messages'] as $uri) {
            $route = collect(Route::getRoutes()->getRoutes())->first(fn ($r) => $r->uri() === $uri && in_array('POST', $r->methods(), true));
            $this->assertNotNull($route, $uri);
            $this->assertContains('throttle:chat-forward', $route->gatherMiddleware(), $uri . ' is limited as a forward');
        }
    }
}
