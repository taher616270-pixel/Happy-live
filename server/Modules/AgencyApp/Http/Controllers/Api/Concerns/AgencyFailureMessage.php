<?php

namespace Modules\AgencyApp\Http\Controllers\Api\Concerns;

use App\Exceptions\CValidationException;
use App\Support\Errors\SafeRefusal;
use Modules\AgencyApp\Support\Roles\AgencyMembershipRefused;

/** What the agency API tells a caller when a request failed: its own refusals word for word, anything internal as a generic message. */
trait AgencyFailureMessage
{
    /**
     * #380: AgencyService's own refusals are all a bare \Exception (or
     * \App\Exceptions\CValidationException, already handled globally by
     * Handler.php for uncaught cases) with a fixed, safe, translated
     * message. Anything else (a QueryException, ...) is internal.
     */
    private function agencyFailureMessage(\Throwable $e, string $operation): string
    {
        // a refusal of the rules between a host agency and its owner carries the user's own translated words as well (owner 11-14)
        if ($e instanceof CValidationException || $e instanceof AgencyMembershipRefused) {
            return $e->getMessage();
        }
        // a plain \Exception's words, or a ValidationException's first error (an upload over the size limit, 725129b108) (Salim 11-17)
        $safe = SafeRefusal::message($e);
        if ($safe !== null) {
            return $safe;
        }

        \Log::error($operation, [
            'class' => get_class($e),
            'error' => $e->getMessage(),
        ]);

        return __('api_responses.something_went_wrong');
    }
}
