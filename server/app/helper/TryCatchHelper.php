<?php

namespace App\helper;

use Exception;
use App\Helpers\Common;

class TryCatchHelper
{
    /**
     * Forwarded $e->getMessage() unconditionally for every caller
     * (a feature controller's account switch, UserController::stats/spaces/
     * and other profile endpoints, other feature controllers). Only
     * add_account()'s callback throws anything of its own
     * (`throw new \Exception('can not add yourself')`, a bare Exception,
     * the codebase's established deliberate-safe-message convention - see
     * AuthController and the feature controllers) - every other caller's exception here
     * is a genuine internal failure (a QueryException from the underlying
     * service call) with no deliberate throw at all, and was leaking raw.
     */
    public static function handle(callable $callback, int $successCode = 200, int $errorCode = 407)
    {
        try {
            $result = $callback();
            return Common::apiResponse(true, '', $result, $successCode);
        } catch (Exception $e) {
            if (get_class($e) !== Exception::class) {
                \Log::error('TryCatchHelper: unhandled exception', [
                    'error' => $e->getMessage(),
                    'class' => get_class($e),
                ]);
                return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, $errorCode);
            }
            return Common::apiResponse(false, $e->getMessage(), null, $errorCode);
        }
    }
}
