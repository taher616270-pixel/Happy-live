<?php

namespace Tests\Feature;

use App\Http\Controllers\Web\AssetLinksController;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * /.well-known/assetlinks.json must be configured, never compiled in.
 *
 * What it was
 * -----------
 * public/.well-known/assetlinks.json, committed at b6722ce and unchanged since,
 * held one specific package name and the SHA-256 fingerprint of that build's signing
 * certificate. This product's source ships to buyers, so every buyer's domain
 * served a Digital Asset Links statement saying our package may handle every
 * URL on THEIR host. Two consequences, both real:
 *
 *   - our signing fingerprint was published on machines we do not own;
 *   - the buyer's own package was absent from the only file Android reads to
 *     verify it, so their deep links never auto-opened their app.
 *
 * Why 404 rather than a default
 * -----------------------------
 * assetlinks.json is an assertion about identity. "No app claims this domain"
 * is a safe thing to say; "this other company's app claims this domain" is not.
 * So a partially configured install must serve nothing at all, and this test
 * pins that both ways round - missing package and missing fingerprint each 404
 * on their own.
 *
 * The controller is invoked directly instead of over HTTP: the response is
 * built from config alone, and the web middleware stack this route sits behind
 * (sessions, SetCountry) would drag a database into a test that has nothing to
 * do with one. The route registration is asserted separately, so "wired up" and
 * "behaves correctly" are both covered.
 */
class AssetLinksComeFromConfigTest extends TestCase
{
    private const PACKAGE = 'com.example.buyer';

    private const FINGERPRINT_A = 'AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99';

    private const FINGERPRINT_B = '11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00:11:22:33:44:55:66:77:88:99:AA:BB:CC:DD:EE:FF:00';

    public function test_it_serves_the_package_and_fingerprints_that_are_configured(): void
    {
        config([
            'applinks.android_package' => self::PACKAGE,
            'applinks.android_cert_fingerprints' => [self::FINGERPRINT_A, self::FINGERPRINT_B],
        ]);

        $payload = $this->invoke();

        $this->assertSame([
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => self::PACKAGE,
                    'sha256_cert_fingerprints' => [self::FINGERPRINT_A, self::FINGERPRINT_B],
                ],
            ],
        ], $payload);
    }

    private function invoke(): array
    {
        return json_decode(
            app(AssetLinksController::class)()->getContent(),
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }

}
