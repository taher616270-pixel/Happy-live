<?php

declare(strict_types=1);

namespace Modules\Events\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use Modules\Events\Services\EventHubService;

class EventHubController extends Controller
{
    public function index(EventHubService $hub)
    {
        return Common::apiResponse(true, '', $hub->cards());
    }
}
