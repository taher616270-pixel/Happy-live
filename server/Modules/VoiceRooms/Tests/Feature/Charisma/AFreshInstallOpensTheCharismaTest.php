<?php

namespace Modules\VoiceRooms\Tests\Feature\Charisma;

use App\Features\FeatureInstaller;
use App\Models\Setting;
use App\Models\User;
use App\Services\SettingsService;
use App\Support\FeatureRegistrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Laravel\Sanctum\Sanctum;
use Modules\VoiceRooms\Charisma\CharismaRegistrar;
use Modules\VoiceRooms\Charisma\Http\CharismaBadgeMiddleware;
use Modules\VoiceRooms\Providers\VoiceRoomsServiceProvider;
use Tests\TestCase;

/**
 * feature:install plants the default settings of a feature before the feature is switched on: its provider has not booted, and all the installer asks is
 * VoiceRoomsServiceProvider::registerFeatureRegistrations(). A default declared anywhere else is not planted, and the levels page and endpoint stay closed on a new server.
 */
class AFreshInstallOpensTheCharismaTest extends TestCase
{
    use DatabaseTransactions;

    protected function tearDown(): void
    {
        CharismaRegistrar::$oldModuleProbe = null;
        parent::tearDown();
    }

    /** the step of feature:install that plants the settings, run as in a process where the rooms have not booted */
    private function install(): void
    {
        FeatureRegistrations::flush();
        $installer = new FeatureInstaller(base_path('Modules'), (string) config('modules.activators.file.statuses-file'));
        (new \ReflectionMethod($installer, 'plantSettingDefaults'))->invoke($installer, 'VoiceRooms');
    }

    public function test_the_first_install_opens_the_levels_in_the_app_and_in_the_panel(): void
    {
        Setting::query()->where('key', 'charisma_badge')->delete();
        SettingsService::forgetSettingCaches('charisma_badge');

        $this->install();

        $this->assertSame('1', (string) Setting::query()->where('key', 'charisma_badge')->value('value'), 'the install plants the setting');
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/' . trim('api/' . trim((string) config('app.api_prefix'), '/'), '/') . '/charisma-levels')->assertOk();
        $panel = (new CharismaBadgeMiddleware())->handle(Request::create('/' . config('admin.route.prefix') . '/charisma-levels'), fn () => response('the page'));
        $this->assertSame(200, $panel->getStatusCode());
    }

    public function test_a_server_that_switched_the_charisma_off_stays_off(): void
    {
        Setting::updateOrCreate(['key' => 'charisma_badge'], ['value' => '0']);

        $this->install();

        $this->assertSame(['0'], Setting::query()->where('key', 'charisma_badge')->pluck('value')->map(fn ($v) => (string) $v)->all());
    }

    public function test_the_rooms_leave_the_default_to_the_old_add_on_while_it_is_on(): void
    {
        CharismaRegistrar::$oldModuleProbe = fn (): bool => true;
        FeatureRegistrations::flush();

        VoiceRoomsServiceProvider::registerFeatureRegistrations();

        $this->assertArrayNotHasKey('charisma_badge', FeatureRegistrations::settingDefaults(), 'two owners of one default throw');
    }
}
