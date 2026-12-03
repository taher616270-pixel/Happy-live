<?php

namespace Tests\Feature\Notifications;

use App\Models\AppFeature;
use App\Models\User;
use App\Models\UserNotificationPref;
use App\Services\Notifications\NotificationTypes;
use App\Services\Notifications\Notify;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * NT-1: a user switches a type of push off. The sender takes those users out BEFORE any token is read (one query per chunk
 * of recipients), no type is hidden (system included), a feature that is off hides its types from the screen, and
 * an unknown type never makes the screen answer 500.
 */
class NotificationPrefsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        config(['app.projectName' => 'qa-nt1']);
        Cache::flush();
        Cache::put('firebase_google_access_token', 'test-access-token', 3500);
        User::query()->update(['notification_id' => null]);
        Http::fake(['fcm.googleapis.com/*' => Http::response(['name' => 'x'], 200)]);

        NotificationTypes::flush();
        NotificationTypes::register('nt1_qa.toggle', 'notification_types.nt1_qa_toggle', 'nt1_qa');
        NotificationTypes::register('nt1_qa.other', 'notification_types.nt1_qa_other', 'nt1_qa');
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function user(string $token): User
    {
        return User::factory()->create(['is_logout' => 0, 'notification_id' => $token]);
    }

    private function lock(User $u, string $type): void
    {
        UserNotificationPref::query()->create(['user_id' => $u->id, 'type_key' => $type, 'enabled' => false]);
    }

    private function sentTo(string $token): bool
    {
        return Http::recorded(fn ($req) => str_contains(json_encode($req->data()), $token))->isNotEmpty();
    }

    // ---- the sender ------------------------------------------------------------------------------------------

    public function test_a_user_who_switched_the_type_off_gets_no_push_and_the_others_do(): void
    {
        $off = $this->user('TOKEN-OFF-NT1');
        $on = $this->user('TOKEN-ON-NT1');
        $this->lock($off, 'nt1_qa.toggle');

        $result = Notify::feature('nt1_qa', 'nt1_qa.toggle')->to([$off->id, $on->id])
            ->send(['title' => 't', 'body' => 'b']);

        $this->assertSame(['sent' => 1, 'filtered' => 1], $result);
        $this->assertTrue($this->sentTo('TOKEN-ON-NT1'));
        $this->assertFalse($this->sentTo('TOKEN-OFF-NT1'));
    }

}
