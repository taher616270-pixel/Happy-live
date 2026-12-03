<?php

namespace Modules\Banners\Services;

use RuntimeException;

/** the hours a country paid for could not be put on the banner: the approval is not taken, the request is rejected (no coin is given back) */
final class BannerPlacementNotApplied extends RuntimeException
{
}
