<?php

namespace Modules\AgencyApp\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Services\SettingsService;

class AppFeatureController extends Controller
{
    public function show()
    {
        // same bare cache key
        // (host_agency is neither money- nor spoof-protected) and same
        // "default to enabled" fallback as the old Setting::where()->first().
        $data = [
            'host_agency' => (bool) (SettingsService::getSettingValue('host_agency') ?? true),
        ];

        return Common::apiResponse(true, '', $data, 200);

    }
}
