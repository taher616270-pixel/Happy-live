<?php

declare(strict_types=1);

namespace Tests\Feature\Config;

use App\Models\Setting;
use Database\Seeders\BrandIdentityDefaultsSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The base is neutral: the seeded app title is the install's APP_NAME, never the name of one product (the base-only install
 * install showed another product's name in the panel title). An owner's own value is never overwritten (firstOrCreate).
 */
final class BrandNameComesFromTheInstallTest extends TestCase
{
    use DatabaseTransactions;

    private function seedWith(?string $appName): array
    {
        // config('app.name') is what the boot made of a stale cache: the seeder must not trust it
        config(['app.name' => 'Default', 'app.name_from_env' => $appName, 'app.name_en_from_env' => null]);
        Setting::whereIn('key', ['app_title_en', 'app_title_ar'])->delete();

        (new BrandIdentityDefaultsSeeder())->run();

        return [
            Setting::where('key', 'app_title_en')->value('value'),
            Setting::where('key', 'app_title_ar')->value('value'),
        ];
    }

    public function test_the_title_is_the_installs_app_name(): void
    {
        $this->assertSame(['Acme Voice', 'Acme Voice'], $this->seedWith('Acme Voice'));
    }

    public function test_a_stored_default_placeholder_is_replaced_but_an_owners_name_is_kept(): void
    {
        config(['app.name_from_env' => 'Acme Voice', 'app.name_en_from_env' => null]);
        Setting::updateOrCreate(['key' => 'app_title_en'], ['value' => 'Default']);
        Setting::updateOrCreate(['key' => 'app_title_ar'], ['value' => 'My Own']);

        (new BrandIdentityDefaultsSeeder())->run();

        $this->assertSame('Acme Voice', Setting::where('key', 'app_title_en')->value('value'));
        $this->assertSame('My Own', Setting::where('key', 'app_title_ar')->value('value'));
    }

    public function test_no_env_name_gives_app_go(): void
    {
        $this->assertSame(['App Go', 'App Go'], $this->seedWith(null));
    }
}
