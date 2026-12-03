<?php

namespace Tests\Feature\I18n;

use App\Support\I18n\AppBundle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The app key "Back to home" (the forced-exit dialog, a component that comes with mall and ranking) is a string of the base's app bundle: the base's own
 * database/i18n/app files carry its Arabic, so the bundle the app downloads returns it.
 */
class BaseAppBundleHasBackToHomeTest extends TestCase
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

    public function test_the_bundle_returns_the_arabic_of_back_to_home(): void
    {
        $this->importer()->importAppAssets(base_path('database/i18n/app'), false, false);

        $this->assertSame('الرجوع للرئيسية', AppBundle::build('ar')['Back to home'] ?? null);
    }
}
