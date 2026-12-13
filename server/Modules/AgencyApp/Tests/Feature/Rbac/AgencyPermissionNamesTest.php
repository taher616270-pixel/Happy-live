<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Rbac;

use App\Providers\I18nServiceProvider;
use App\Support\I18n\OneTranslatedName;
use App\Support\PanelLabel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Database\UpgradeTasks\NameTheAgencyPermissions;
use Tests\TestCase;

/**
 * Owner 11-15: a feature's permissions are on the permissions page by name, in every language. The agencies declared four with no name
 * (the installer wrote "Agencies suspend agency" and no Arabic), and the two gates of this card are new.
 */
final class AgencyPermissionNamesTest extends TestCase
{
    use DatabaseTransactions;

    // agencies.browse-target-settings is the Targets feature's since the agencies split, card 5 (the same name, declared legacy there)
    private const OWN = [
        'agencies.edit-target-settings',
        'agencies.suspend-agency',
        'agencies.delete-agency',
        'agencies.browse-statistics',
        'agencies.browse-recommendation-agencies',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // what the installer does before it reads a key (PanelSlotsApplier::registerLangNamespace): the feature's lang folder under its slug
        I18nServiceProvider::registerSlugNamespaces(app('translator')->getLoader(), ['agencies' => 'AgencyApp']);
    }

    /** @return array<string,array<string,mixed>> key => declaration, the feature's own (not legacy) permissions */
    private function own(): array
    {
        $out = [];
        foreach (json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true)['slots']['panel_permissions'] as $p) {
            if (empty($p['legacy'])) {
                $out[$p['key']] = $p;
            }
        }

        return $out;
    }

    public function test_every_own_permission_is_named_by_one_key_that_reads_in_both_languages(): void
    {
        $own = $this->own();
        $this->assertEqualsCanonicalizing(self::OWN, array_keys($own));

        foreach ($own as $key => $p) {
            $this->assertArrayHasKey('name', $p, $key);
            $this->assertArrayNotHasKey('name_ar', $p, "{$key}: one name, the Arabic comes from the key");
            $this->assertTrue(OneTranslatedName::isKey($p['name']), "{$key}: the name is a translation key");
            [$en, $ar] = OneTranslatedName::pair($p['name']);
            $this->assertNotSame($p['name'], $en, "{$key}: the key has an English text");
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $ar, "{$key}: the key has an Arabic text");
        }
    }

    /** the agencies split, card 5: the target page's permission moved to Targets with its name (its words are the Targets' since 11-18) */
    public function test_the_target_page_permission_is_declared_by_targets_with_the_same_name(): void
    {
        $declared = array_column(json_decode((string) file_get_contents(base_path('Modules/Targets/feature.json')), true)['slots']['panel_permissions'], null, 'key');
        $this->assertArrayHasKey('agencies.browse-target-settings', $declared);
        $p = $declared['agencies.browse-target-settings'];
        $this->assertTrue($p['legacy'], 'its name is not targets.-prefixed: the roles\' grants name it');
        $this->assertSame('targets::feature.permissions.browse_target_settings', $p['name']);
        [$en, $ar] = OneTranslatedName::pair($p['name']);
        $this->assertNotSame($p['name'], $en);
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', (string) $ar);
    }

    /** the role screen draws PanelLabel::text($permission->name): the English name the installer stores must read in Arabic there */
    public function test_the_role_screen_shows_each_name_in_arabic(): void
    {
        foreach ($this->own() as $key => $p) {
            [$en, $ar] = OneTranslatedName::pair($p['name']);
            App::setLocale('ar');
            $this->assertSame($ar, PanelLabel::text($en), $key);
            App::setLocale('en');
            $this->assertSame($en, PanelLabel::text($en), $key);
        }
    }

    public function test_the_upgrade_names_a_row_the_installer_planted_with_the_derived_name(): void
    {
        foreach (array_keys(NameTheAgencyPermissions::NAMES) as $slug) {
            DB::table('admin_permissions')->where('slug', $slug)->delete();
            DB::table('admin_permissions')->insert(['slug' => $slug, 'name' => NameTheAgencyPermissions::derived($slug), 'name_ar' => null, 'category' => 'Host Agencies', 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->assertSame(4, (new NameTheAgencyPermissions())->run());

        $row = DB::table('admin_permissions')->where('slug', 'agencies.suspend-agency')->first();
        $this->assertSame(['Suspend and resume agencies', 'إيقاف الوكالات وإعادة تشغيلها'], [$row->name, $row->name_ar]);
        $this->assertSame(0, (new NameTheAgencyPermissions())->run(), 'a second run changes nothing');
    }

    public function test_the_upgrade_keeps_a_name_an_admin_chose_and_a_name_another_row_holds(): void
    {
        foreach (array_keys(NameTheAgencyPermissions::NAMES) as $slug) {
            DB::table('admin_permissions')->where('slug', $slug)->delete();
        }
        DB::table('admin_permissions')->where('name', 'Delete agencies')->delete();
        DB::table('admin_permissions')->insert([
            ['slug' => 'agencies.suspend-agency', 'name' => 'Freeze agencies', 'name_ar' => null, 'category' => 'Host Agencies', 'created_at' => now(), 'updated_at' => now()],
            ['slug' => 'agencies.browse-target-settings', 'name' => NameTheAgencyPermissions::derived('agencies.browse-target-settings'), 'name_ar' => 'اسم المسؤول', 'category' => 'Agency System', 'created_at' => now(), 'updated_at' => now()],
            ['slug' => 'agencies.delete-agency', 'name' => 'agencies.delete-agency', 'name_ar' => null, 'category' => 'Host Agencies', 'created_at' => now(), 'updated_at' => now()],
            ['slug' => 'qa-holds-the-name', 'name' => 'Delete agencies', 'name_ar' => null, 'category' => 'Host Agencies', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->assertSame(0, (new NameTheAgencyPermissions())->run());

        $this->assertSame('Freeze agencies', DB::table('admin_permissions')->where('slug', 'agencies.suspend-agency')->value('name'));
        $this->assertSame('اسم المسؤول', DB::table('admin_permissions')->where('slug', 'agencies.browse-target-settings')->value('name_ar'));
        $this->assertSame('agencies.delete-agency', DB::table('admin_permissions')->where('slug', 'agencies.delete-agency')->value('name'), 'the unique name is taken: left alone');
    }

    public function test_the_upgrade_task_is_declared(): void
    {
        $tasks = json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true)['slots']['data']['upgrade_tasks'];

        $this->assertContains(NameTheAgencyPermissions::class, $tasks);
    }
}
