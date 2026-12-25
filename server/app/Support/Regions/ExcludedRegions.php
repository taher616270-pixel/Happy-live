<?php

declare(strict_types=1);

namespace App\Support\Regions;

/**
 * Regions this install never offers (the rooms' country list filters them
 * out even when an old database row still holds one). This install excludes
 * none: both lists are empty, so every country row is offered as before.
 * To exclude a region, add its ISO alpha-2 code to isos() and its alpha-3
 * code to iso3s() at the same position.
 */
final class ExcludedRegions
{
    /** @return list<string> ISO alpha-2 codes never offered */
    public static function isos(): array
    {
        return [];
    }

    /** @return list<string> ISO alpha-3 codes never offered, same order as isos() */
    public static function iso3s(): array
    {
        return [];
    }
}
