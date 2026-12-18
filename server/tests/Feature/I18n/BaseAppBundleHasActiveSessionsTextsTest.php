<?php

namespace Tests\Feature\I18n;

use App\Support\I18n\AppBundle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The four app keys of the app's ActiveSessions "Leave {name} first" dialog are strings of the base's app bundle, with their Arabic in the base's own
 * database/i18n/app files, so the bundle the app downloads returns them (the app's i18n_coverage_test fails on a key with no Arabic on the server).
 */
class BaseAppBundleHasActiveSessionsTextsTest extends TestCase
{
    use DatabaseTransactions;
    use I18nFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpI18n([['en', 1, 1], ['ar', 1, 0]]);
        DB::table('translation_keys')->delete();
        DB::table('translation_versions')->delete();
    }

    protected function tearDown(): void
    {
        $this->tearDownI18n();
        parent::tearDown();
    }

    public function test_the_bundle_returns_the_arabic_of_the_four_active_sessions_texts(): void
    {
        $this->importer()->importAppAssets(base_path('database/i18n/app'), false, false);

        $bundle = AppBundle::build('ar');
        foreach (['Leave {name} first', "You can't be in two places at once. Leave {name} and continue?", 'Leave', 'your current session'] as $key) {
            $this->assertNotEmpty($bundle[$key] ?? null, "no Arabic in the app bundle for: $key");
        }
    }
}
