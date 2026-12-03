<?php

namespace App\Http\Controllers\Api\V1;

use App\Helpers\Common;
use Illuminate\Http\Request;
use App\Domain\Services\HomeService;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;

class HomeController extends Controller
{


    public function __construct(private HomeService $homeService) {}


    public function getImages()
    {
        // what the installed features add to this answer, by the type the app asks: nothing installed = an empty object
        $data = (object) $this->homeService->imageIndex(\request()->type ?? '');
        return Common::apiResponse(1, 'ok', $data, 200);
    }

}
