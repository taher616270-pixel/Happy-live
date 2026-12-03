<?php

namespace Modules\Gifts\Tests\Feature\Admin;

use Tests\Concerns\GatesCanaryOverHttp;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The gifts canary gate (browse-gift) is a real gate over HTTP.
 *
 * A failed Permission::check() ends in Pjax::respond() and exit, so every refusal sends X-Requested-With: XMLHttpRequest and
 * gets a real 403 (see Tests\Concerns\GatesCanaryOverHttp).
 */
class GiftsCanaryGateOverHttpTest extends TestCase
{
    use GatesCanaryOverHttp;
    use LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    /** Enforced slug => the panel URL it is supposed to open. */
    private const CANARY_PAGES = [
        'browse-gift' => '/admin/gifts',
    ];

    /** Near-miss of each canary => the page it must NOT open. */
    private const NEAR_MISS_SLUGS = [
        'browse-gifts' => '/admin/gifts',
    ];

    /** A real slug that is none of the gates, held by the refused actor (zero permissions is refused by a different rule). */
    private const UNRELATED_SLUG = 'browse-bans';
}
