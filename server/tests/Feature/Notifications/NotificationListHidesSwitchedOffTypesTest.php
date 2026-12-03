<?php

namespace Tests\Feature\Notifications;

use App\Helpers\Common;
use App\Models\OfficialMessage;
use App\Models\User;
use App\Models\UserNotificationPref;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * NT-1: the in-app list (GET community/notifications) hides a row whose type the user switched off - it is not deleted, it
 * shows again when he switches the type back on - while a row with no type always shows (no type is hidden from the settings, system included).
 */
class NotificationListHidesSwitchedOffTypesTest extends TestCase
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
        Cache::flush();
        NotificationTypes::flush();
        NotificationTypes::register('nt1_list.toggle', 'notification_types.nt1_list', 'nt1_list');
    }

    protected function tearDown(): void
    {
        NotificationTypes::flush();
        parent::tearDown();
    }

    private function row(int $userId, string $title, ?string $type): void
    {
        Common::sendOfficialMessage($userId, 'body', $title, 1, null, null, null, null, $type);
    }

    private function titles(User $u): array
    {
        Sanctum::actingAs($u);

        $json = $this->getJson('/api/community/notifications?type=1')->assertOk()->json('data');

        return collect($json['data'] ?? $json)->pluck('title')->all();
    }

    public function test_a_switched_off_type_is_hidden_the_mandatory_system_type_and_untyped_rows_stay(): void
    {
        $u = User::factory()->create();
        $this->row($u->id, 'NT1-LOCKED', 'nt1_list.toggle');
        $this->row($u->id, 'NT1-UNTYPED', null);
        $this->row($u->id, 'NT1-SYSTEM', 'system');
        UserNotificationPref::query()->create(['user_id' => $u->id, 'type_key' => 'nt1_list.toggle', 'enabled' => false]);
        UserNotificationPref::query()->create(['user_id' => $u->id, 'type_key' => 'system', 'enabled' => false]);

        $titles = $this->titles($u);

        $this->assertNotContains('NT1-LOCKED', $titles);
        $this->assertContains('NT1-UNTYPED', $titles);
        $this->assertContains('NT1-SYSTEM', $titles, 'the system type is mandatory: its in_app cannot be switched off, so a stored lock never hides it');
    }

}
