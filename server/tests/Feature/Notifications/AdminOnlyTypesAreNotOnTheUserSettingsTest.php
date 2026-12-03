<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\AppFeature;
use App\Models\User;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * GET /api/notifications/settings lists what a USER can switch. A template row of a feature addressed to the admins (audience admin) is not
 * the user's: its type_key must not become a switch on the user's screen, for any feature. A type that also has a user row stays.
 */
class AdminOnlyTypesAreNotOnTheUserSettingsTest extends TestCase
{
    use DatabaseTransactions;

    private const SLUG = 'customer_service';

    private function row(string $key, string $type, string $audience): void
    {
        DB::table('notification_templates')->insert(['key' => $key, 'title' => 't', 'body' => 'b', 'feature_slug' => self::SLUG, 'type_key' => $type,
            'audience' => $audience, 'channels' => json_encode(['in_app']), 'variables' => json_encode([]), 'enabled' => 1, 'mandatory' => 0, 'editable' => 1,
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_an_admin_audience_type_is_not_listed_and_a_shared_one_is(): void
    {
        AppFeature::updateOrCreate(['slug' => self::SLUG], ['name' => self::SLUG, 'status' => 1]);
        Cache::forget('app_feature_status_' . self::SLUG);
        Module::partialMock()->shouldReceive('has')->andReturn(true);
        Module::partialMock()->shouldReceive('isEnabled')->andReturn(true);
        $this->row('qa.admin_only', 'qa_admin_only', 'admin');
        $this->row('qa.user_only', 'qa_user_only', 'user');
        $this->row('qa.shared_admin', 'qa_shared', 'admin');
        $this->row('qa.shared_user', 'qa_shared', 'user');
        NotificationTypes::flush();

        Sanctum::actingAs(User::factory()->create());
        $keys = collect($this->getJson('/api/notifications/settings')->assertOk()->json('data.groups'))->pluck('types')->flatten(1)->pluck('key')->all();

        $this->assertNotContains('qa_admin_only', $keys);
        $this->assertContains('qa_user_only', $keys);
        $this->assertContains('qa_shared', $keys);
        $this->assertFalse(NotificationTypes::has('qa_admin_only'), 'a switch for an admin-only type cannot be written either');
    }
}
