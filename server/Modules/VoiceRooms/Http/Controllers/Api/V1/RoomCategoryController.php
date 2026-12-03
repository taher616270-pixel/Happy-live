<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1;

use App\Helpers\Common;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;

use Modules\VoiceRooms\Domain\Services\RoomCategoryService;
use Illuminate\Support\Facades\Validator;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomCategoryResource;



class RoomCategoryController extends Controller
{
    public function __construct(private RoomCategoryService $roomCategoryService)
    {
    }

    public function getTypes()
    {
        $data = $this->roomCategoryService->getByType();
        return Common::apiResponse(1, '', RoomCategoryResource::collection($data), 200);
    }
}
