<?php

namespace Modules\VoiceRooms\Http\Controllers\Api\V1\Concerns;

use Exception;
use Illuminate\Support\Facades\Log;

trait RoomFailureMessage
{
    /**
     * #380: every catch in this controller forwarded $e->getMessage() to the
     * client. RoomRepoService's own refusals are all a bare \Exception or
     * \Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException with a fixed, safe,
     * translated message; RoomBlacklistRepository throws nothing of its own
     * at all. Anything else (a QueryException, ...) is internal.
     */
    private function roomFailureMessage(\Throwable $e, string $operation): string
    {
        if (get_class($e) === Exception::class || $e instanceof \Modules\VoiceRooms\Exceptions\RoomPermissionDeniedException) {
            return $e->getMessage();
        }

        Log::error($operation, [
            'class' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        return __('api_responses.something_went_wrong');
    }
}
