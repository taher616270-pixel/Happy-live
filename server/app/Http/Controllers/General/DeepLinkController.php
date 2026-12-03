<?php

namespace App\Http\Controllers\General;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class DeepLinkController extends Controller
{
    public function index(Request $request, ?string $target = null)
    {
        return view('general.deeplink', [
            'androidLink' => Common::getSettingValue('android_link'),
            'iosLink' => Common::getSettingValue('ios_link'),
            'huaweiLink' => Common::getSettingValue('huawei_link'),
            'appName' => Common::getSettingValue('app_title_en'),
            'openAppUrl' => $this->openAppUrl($request, $target),
        ]);
    }

    /**
     * This page is only reached when Android did NOT hand the link to the app
     * (App Links unverified for this host, or the link was opened inside a
     * messaging app's in-app browser). Without this, the visitor who already has
     * the app installed sees nothing but a store button and cannot get into the
     * shared space. An `intent://` URL naming this install's package opens the
     * app on the same /deeplink URL, where the app's intent filter and link
     * handler take over. No package configured = no button (never guess one).
     */
    private function openAppUrl(Request $request, ?string $target): ?string
    {
        $package = (string) config('applinks.android_package');
        if ($package === '') {
            return null;
        }

        $path = '/deeplink' . ($target !== null && $target !== '' ? '/' . rawurlencode($target) : '');
        $query = http_build_query($request->query());

        return 'intent://' . $request->getHost() . $path . ($query !== '' ? '?' . $query : '')
            . '#Intent;scheme=https;package=' . $package . ';end';
    }
}
