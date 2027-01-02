<?php

declare(strict_types=1);

namespace Modules\Family\Support;

use Modules\Family\Entities\Family;

/** The families' dropdown of the panel filters. */
final class FamilyFilterOptions
{
    /** id => name of the active families, behind a "no family" option */
    public static function options(): array
    {
        $ops = [];
        foreach (Family::query()->where('status', 1)->get() as $family) {
            $ops[$family->id] = $family->name;
        }

        return [0 => __('no family')] + $ops;
    }
}
