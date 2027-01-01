<?php
namespace Modules\Vip\Traits;

use Modules\Vip\Support\VipPayment;
use Modules\Vip\Support\ShortOfCoins;
use Exception;
use App\Exceptions\CValidationException;
use App\Helpers\Common;

trait HandlesApiExceptions
{
    public function wrap(callable $callback)
    {
        try {
            return $callback();
        } catch (ShortOfCoins $e) {
            // The unified insufficient-balance shape (#277 item 2), replacing
            // the bare 400 + translated sentence every VIP purchase refusal
            // used to answer with - a different status/body than the same
            // refusal on every other spend endpoint (Mall, SpecialId, gifts).
            return VipPayment::insufficient($e->required, $e->available);
        } catch (CValidationException $e) {
            // #284: a caller-chosen status (e.g. 404 for "that vip_id is not
            // yours"). Without this catch, wrap()'s generic branch below
            // forced every service-thrown exception to 400, discarding
            // whatever status the service deliberately picked.
            return Common::apiResponse(false, $e->getMessage(), null, $e->getStatusCode());
        } catch (Exception $e) {
            // #380: VipService's own refusals are all a bare \Exception with
            // a fixed, safe, translated message (ShortOfCoins/
            // CValidationException are already handled above). Anything else
            // (a QueryException, ...) is internal.
            if (get_class($e) !== Exception::class) {
                \Log::error('HandlesApiExceptions::wrap failed', [
                    'class' => get_class($e),
                    'error' => $e->getMessage(),
                ]);
                return Common::apiResponse(false, __('api_responses.something_went_wrong'), null, 400);
            }
            return Common::apiResponse(false, $e->getMessage(), null, 400);
        }
    }
}
