<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature;

use App\Support\I18n\AppBundle;
use App\Support\I18n\TranslationImporter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\PaymentGateways\Tests\Unit\PaymentGatewaysAppTextsFileTest;
use Tests\TestCase;

/**
 * The texts PaymentGatewaysAppTextsFileTest names reach the Arabic bundle the app downloads: this builds the bundle the importer makes from
 * the feature's own file (the only feature a throw-away statuses file switches on) and reads them from there.
 */
final class PaymentGatewaysAppTextsBundleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_bundle_the_importer_makes_carries_them(): void
    {
        $file = PaymentGatewaysAppTextsFileTest::file();
        // the importer reads only the modules a statuses file enables: switch this feature on in a throw-away one
        $statuses = tempnam(sys_get_temp_dir(), 'ms');
        file_put_contents($statuses, json_encode(['PaymentGateways' => true], JSON_THROW_ON_ERROR));
        try {
            TranslationImporter::forApp(null, $statuses)->importOwnedAppAssets(false, refresh: true);
        } finally {
            @unlink($statuses);
        }
        $bundle = AppBundle::build('ar');

        foreach (PaymentGatewaysAppTextsFileTest::KEYS as $key) {
            $this->assertArrayHasKey($key, $bundle, "the bundle does not carry: {$key}");
            $this->assertSame($file[$key] ?? null, $bundle[$key], "the bundle carries another text for: {$key}");
        }
    }
}
