<?php

namespace Modules\Mall\Support;

/** The ware-type lists the store's panel screens and the profile's Packs tab show (id => English name). */
final class WareTypes
{
    /** The types the Packs tab of a user profile lists. */
    public const PACK_USER =
    [
        4 => 'Avatar Frame',
        5 => 'Bubble Frame',
        6 => 'Entering Special Effects',
        10 => 'Icon',
        12 => 'ware_type_12',
        11 => 'intro animation',
        13 => 'hide country',
        18 => 'colored name',
        19 => 'profile visitors hide in',
        20 => 'hide last active',
        22 => 'upload GIF image',
        28 => 'profile frame',
    ];

    /** The tabs of the dedicate-ware screen. */
    public const SELECTED_USED =
    [
        4 => 'Avatar Frame',
        5 => 'Bubble Frame',
        6 => 'Entering Special Effects',
        28 => 'profile frame',
    ];

    /** The type picker of the dedicate-ware form. */
    public const DEDICATE =
    [
        4 => 'Avatar Frame',
        5 => 'Bubble Frame',
        6 => 'Entering Special Effects',
        10 => 'Icon',
        11 => 'intro animation',
        12 => 'ware_type_12',
        13 => 'hide country',
        18 => 'colored name',
        19 => 'profile visitors hide in',
        20 => 'hide last active',
        22 => 'upload GIF image',
    ];

    /** The "get type" picker of the ware grid. */
    public const GET_TYPE =
    [
        4 => 'purchase',
    ];
}
