<?php

declare(strict_types=1);

namespace Tests\Feature\Notifications;

use App\Models\AppFeature;
use App\Services\Notifications\NotificationTypes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * The types a feature declares are listed only while that feature is installed and switched on: the support type belongs to
 * `customer_service` (a slug that is on disk), so the same registration shows in three different installs.
 */
class NotificationTypesOfAFeatureSlotTest extends TestCase
{
    use DatabaseTransactions;

    private const SLUG = 'customer_service';

    /** @param bool $installed the module is there and enabled @param bool $on the switch of the feature in the panel @return list<string> */
    private function listed(bool $installed, bool $on): array
    {
        AppFeature::updateOrCreate(['slug' => self::SLUG], ['name' => self::SLUG, 'status' => $on ? 1 : 0]);
        Cache::forget('app_feature_status_' . self::SLUG);
        // every other module name too: a template row of another feature registers its group, and its slot asks the same facade (a partial mock has no app: a name it was not told answers with the real call and a null error)
        Module::partialMock()->shouldReceive('has', 'isEnabled')->andReturnUsing(fn (string $m): bool => $m === 'CustomerService' ? $installed : false);
        NotificationTypes::flush();
        NotificationTypes::register('support', 'notification_types.support', self::SLUG, true, true);

        $groups = NotificationTypes::switchableByGroup();

        return array_values(array_map(fn (array $t) => $t['key'], array_merge($groups['base'] ?? [], $groups[self::SLUG] ?? [])));
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_a_base_only_install_lists_the_system_type_alone(): void
    {
        $this->assertSame(['system'], $this->listed(installed: false, on: true));
    }

    public function test_an_installed_and_switched_on_feature_lists_its_type(): void
    {
        $listed = $this->listed(installed: true, on: true);
        $this->assertContains('system', $listed);
        $this->assertContains('support', $listed);
    }

    public function test_an_installed_feature_that_is_switched_off_lists_nothing_of_its_own(): void
    {
        $listed = $this->listed(installed: true, on: false);
        $this->assertContains('system', $listed);
        $this->assertNotContains('support', $listed);
    }
}
