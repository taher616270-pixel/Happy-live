<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Support;

use Modules\AgencyApp\Entities\Agency;

/** The agencies' dropdowns of the panel filters (moved out of the base's FilterTrait: the agencies are this feature's own). */
final class AgencyFilterOptions
{
    /** id => "id:1  name:X" of the active agencies, behind a "no agency" option */
    public static function plain(): array
    {
        $ops = [];
        foreach (Agency::query()->where('status', 1)->get() as $agency) {
            $ops[$agency->id] = 'id:' . $agency->id . '  ' . 'name:' . $agency->name;
        }

        return [0 => 'no agency'] + $ops;
    }

    /** id => "X - 1 - <owner uid>" of the active agencies, behind a "no agency" option */
    public static function withOwner(): array
    {
        $ops = [];
        foreach (Agency::query()->with('owner')->where('status', 1)->get() as $agency) {
            $ops[$agency->id] = $agency->name . ' - ' . $agency->id . ' - ' . $agency->owner?->uid;
        }

        return [0 => 'no agency'] + $ops;
    }
}
