<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\NotificationTemplate;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * An admin event (a new ticket for the staff) carries a type_key like a user event does, but the user's notification settings
 * screen must list only what a user receives.
 */
class NotificationTypesSkipAdminEventsTest extends TestCase
{
    use DatabaseTransactions;

    private function plant(string $key, string $audience, string $type): void
    {
        NotificationTemplate::query()->create([
            'key' => $key, 'audience' => $audience, 'feature_slug' => 'audtest', 'type_key' => $type,
            'channels' => 'in_app', 'title' => 't', 'body' => 'b', 'enabled' => true, 'mandatory' => false, 'editable' => true,
        ]);
    }

    public function test_only_the_types_of_user_events_are_registered_from_template_rows(): void
    {
        $this->plant('audtest.user_event', NotificationTemplate::AUDIENCE_USER, 'audtest_user');
        $this->plant('audtest.admin_event', NotificationTemplate::AUDIENCE_ADMIN, 'audtest_admin');
        NotificationTypes::flush();

        $this->assertTrue(NotificationTypes::has('audtest_user'));
        $this->assertFalse(NotificationTypes::has('audtest_admin'));
        NotificationTypes::flush();
    }

    public function test_a_type_shared_by_a_user_and_an_admin_event_stays_listed(): void
    {
        $this->plant('audtest.a', NotificationTemplate::AUDIENCE_ADMIN, 'audtest_shared');
        $this->plant('audtest.b', NotificationTemplate::AUDIENCE_USER, 'audtest_shared');
        NotificationTypes::flush();

        $this->assertTrue(NotificationTypes::has('audtest_shared'));
        NotificationTypes::flush();
    }
}
