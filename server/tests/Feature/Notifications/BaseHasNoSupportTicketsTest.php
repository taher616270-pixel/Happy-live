<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Services\Notifications\NotificationCatalog;
use App\Services\Notifications\NotificationTypes;
use Tests\TestCase;

/**
 * The support tickets are the customer-service add-on's (a feature of the chat): the base has no ticket event, no `support` or
 * `announcement` notification type, no ticket route and no ticket class. The base's own group in the notifications settings is
 * what the base itself sends: `system` (a server shows the types of its installed features next to it).
 */
class BaseHasNoSupportTicketsTest extends TestCase
{
    public function test_the_base_catalogue_and_types_know_no_ticket_support_or_announcement(): void
    {
        NotificationTypes::flush();

        $this->assertSame([], array_values(array_filter(array_keys(NotificationCatalog::all()), fn ($k) => str_contains($k, 'ticket'))));
        // the settings screen also lists the types of the features installed on the server (the chat adds `chat.message`, customer service `support`):
        // those are theirs. The base's own group lists `system` and nothing else.
        $this->assertSame(['system'], collect(NotificationTypes::switchableByGroup()[NotificationTypes::BASE_GROUP] ?? [])->pluck('key')->all(), 'what the base itself lists');
    }

    public function test_no_base_file_carries_the_ticket_code(): void
    {
        foreach (['app/Models/Ticket.php', 'app/Admin/Controllers/TicketController.php', 'app/Domain/Repositories/TicketRepository.php', 'app/Http/Controllers/Api/GuestTicketController.php', 'resources/views/admin/tickets'] as $path) {
            $this->assertFileDoesNotExist(base_path($path));
        }
        foreach (['routes/api.php', 'config/portal_screens.php', 'config/filesystems.php', 'app/Providers/RouteServiceProvider.php', 'app/Admin/Support/DashboardSections.php'] as $file) {
            $this->assertDoesNotMatchRegularExpression('/ticket|complaint/i', (string) file_get_contents(base_path($file)), $file);
        }
    }

    public function test_the_seeders_the_menu_the_manifests_and_the_type_constants_know_no_ticket_or_complaint(): void
    {
        $files = array_merge(
            glob(base_path('database/seeders/*.php')) ?: [],
            [base_path('resources/admin/menu-order.manifest'), base_path('deploy/admin-menu.manifest'), base_path('app/Services/Notifications/NotificationTypes.php')],
        );
        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression('/ticket|complaint/i', (string) file_get_contents($file), basename($file));
        }
        $this->assertStringNotContainsString('Support', (string) file_get_contents(base_path('deploy/admin-menu.manifest')), 'the Support section of the menu');
        $this->assertStringNotContainsString('Support', (string) file_get_contents(base_path('resources/admin/menu-order.manifest')), 'the Support section of the menu');
        $this->assertDoesNotMatchRegularExpression('/const\s+(SUPPORT|ANNOUNCEMENT)\b|[\'"](support|announcement)[\'"]/', (string) file_get_contents(base_path('app/Services/Notifications/NotificationTypes.php')));
    }
}
