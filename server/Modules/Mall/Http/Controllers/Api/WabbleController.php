<?php

namespace Modules\Mall\Http\Controllers\Api;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Mall\Services\MallService;
use Modules\Mall\Http\Resources\WareResourceAll;

/** GET mall/wabbleAll: every entrance banner of the store with the "none" row. */
class WabbleController extends Controller
{
    public function __construct(private MallService $mallService) {}

    public function all()
    {
        $bubble = $this->mallService->getAllWares(12);
        $resource = WareResourceAll::collection($bubble);
        $merged = $resource->toArray(request()); // مهم تمرر request() هنا
        $merged[] = [
            'id' => 0,
            'image_type' => 'png',
            'key_json' => (object)[],
            'image' => 'wappel.png',
            'img' => 'wappel.png',
        ];

        return Common::apiResponse(true, '', $merged, 200);
    }
}
