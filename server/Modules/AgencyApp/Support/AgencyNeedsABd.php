<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use Encore\Admin\Form;
use Modules\AgencyApp\Services\Earnings\BdEntitlement;

/**
 * No agency without a BD (owner 11-24): there is no default BD to fall back to, so a BD is made first and named on the agency. Without
 * the BD add-on there is no BD at all, and the agency is saved with none (as a country is not asked for without the positions).
 */
final class AgencyNeedsABd
{
    /** A save of the agency form that would leave it without a BD: a posted empty box, or no box posted on an agency that has none. */
    public static function missing(Form $form): bool
    {
        if (! BdEntitlement::addonInstalled() || filled($form->bd_id)) {
            return false;
        }

        return request()->has('bd_id') || empty($form->model()->bd_id);
    }
}
