<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /.well-known/assetlinks.json — Android App Links verification.
 *
 * This used to be public/.well-known/assetlinks.json, committed with
 * one specific package name and that build's SHA-256 signing fingerprint spelled out.
 * The source ships to buyers, so every buyer's domain served a Digital Asset
 * Links statement naming our package: our signing identity published on their
 * host, and their own app absent from the file it needs to be in, so Android
 * never auto-verified their deep links.
 *
 * Both fields now come from config/applinks.php (env), and the response is
 * built only when both are present. 404 on an unconfigured install is the
 * correct answer — "no app claims this domain" — and is materially safer than
 * emitting a default, which would be a false claim about somebody else's app.
 */
class AssetLinksController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $package = (string) config('applinks.android_package');
        $fingerprints = (array) config('applinks.android_cert_fingerprints');

        abort_if($package === '' || $fingerprints === [], 404);

        return response()->json([
            [
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => $package,
                    'sha256_cert_fingerprints' => array_values($fingerprints),
                ],
            ],
        ]);
    }
}
