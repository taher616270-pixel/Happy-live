<?php

namespace Tests\Feature\Admin;

use Tests\Concerns\GatesCanaryOverHttp;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The base canary gates (users, settings) are real gates, and the rows that back them are the rows the panel consults.
 *
 * A failed Permission::check() ends in Pjax::respond() and exit, so every refusal sends X-Requested-With: XMLHttpRequest and
 * gets a real 403 (see Tests\Concerns\GatesCanaryOverHttp).
 */
class AdminCanaryGatesOverHttpTest extends TestCase
{
    use GatesCanaryOverHttp;
    use LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    /** Enforced slug => the panel URL it is supposed to open. */
    private const CANARY_PAGES = [
        'browse-users' => '/admin/users',
        'browse-settings' => '/admin/settings',
    ];

    /** Near-miss of each canary => the page it must NOT open. */
    private const NEAR_MISS_SLUGS = [
        'browse-user' => '/admin/users',
        'browse-setting' => '/admin/settings',
    ];

    /** A real slug that is none of the gates, held by the refused actor (zero permissions is refused by a different rule). */
    private const UNRELATED_SLUG = 'browse-bans';
}
