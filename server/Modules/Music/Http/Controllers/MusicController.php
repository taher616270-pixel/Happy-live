<?php

namespace Modules\Music\Http\Controllers;

use Exception;
use App\Helpers\Common;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Database\QueryException;
use Modules\Music\Services\MusicService;
use App\Http\Controllers\Controller;
use Modules\Music\Http\Resources\MusicResource;
use App\Support\UploadObjectName;
use Illuminate\Support\Facades\Validator;


class MusicController extends Controller
{
    public function __construct(private MusicService $musicService) {}

    public function index()
    {
        $data = $this->musicService->all();
        return Common::apiResponse(1, '', MusicResource::collection($data));
    }

    public function userMusic(Request $request)
    {
        $data = $this->musicService->userMusic($request->user()->id);
        return Common::apiResponse(1, '', MusicResource::collection($data));
    }

    public function destroyUserMusic($id): JsonResponse
    {
        $this->musicService->destroyUserMusic(auth()->id(), $id);
        return Common::apiResponse(1, 'deleted successfully');
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // `url` is the object NAME the app was handed by
            // /generate-upload-link after it PUT the bytes; it is written to
            // music.url verbatim and every client then plays it in the room.
            // Same two-part shape check the reels publish path uses
            // (Modules\Reals\Http\Requests\RealStore), plus the extension:
            // 'required' alone let any authenticated user register a .php,
            // .html, .mp4 or an existing object anywhere on the disk as a
            // track. Shape first (it rejects traversal, absolute paths and
            // full URLs), then the audio allow-list.
            'url'         => [
                'required',
                'string',
                'max:255',
                // One stored object = one track. music.url had no unique index
                // (see 2026_09_14_143000), so the same object name could be
                // registered repeatedly, including by a user who did not
                // upload it. Checked here for a clean validation error; the
                // unique index is the race-safe backstop, caught below.
                'unique:music,url',
                function ($attribute, $value, $fail) {
                    $extension = strtolower((string) pathinfo((string) $value, PATHINFO_EXTENSION));

                    if (! UploadObjectName::isSafeReference((string) $value)
                        || ! in_array($extension, MusicService::ALLOWED_AUDIO_EXTENSIONS, true)
                    ) {
                        $fail(__('music::api_responses.music_file_not_audio'));
                    }
                },
            ],
            'name'        => 'nullable|string|max:255',
        ]);
        if ($validator->fails()) {
            return Common::apiResponse(0, __('api_responses.validation_error'), $validator->errors());
        }
        try {
            $this->musicService->create($request->user()->id, $request->url, $request->image, $request->name);
            return Common::apiResponse(1, 'created successfully');
        } catch (QueryException $exception) {
            // Two concurrent stores of the same object name pass the unique
            // validation together and one loses at the index. Report it as the
            // duplicate it is rather than a 500.
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                return Common::apiResponse(0, __('api_responses.validation_error'), [
                    'url' => [__('validation.unique', ['attribute' => 'url'])],
                ]);
            }

            throw $exception;
        } catch (Exception $exception) {
            // #380: MusicService::create() throws nothing of its own - the
            // one deliberate case (duplicate url) is already handled above -
            // so anything reaching here is internal.
            \Log::error('MusicController::store failed', ['error' => $exception->getMessage()]);
            return Common::apiResponse(0, __('api_responses.something_went_wrong'), null, 400);
        }
    }
}
