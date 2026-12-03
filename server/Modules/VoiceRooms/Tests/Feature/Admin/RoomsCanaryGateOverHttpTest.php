<?php

namespace Modules\VoiceRooms\Tests\Feature\Admin;

use Tests\Concerns\GatesCanaryOverHttp;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The rooms canary gate (browse-rooms) is a real gate over HTTP.
 *
 * A failed Permission::check() ends in Pjax::respond() and exit, so every refusal sends X-Requested-With: XMLHttpRequest and
 * gets a real 403 (see Tests\Concerns\GatesCanaryOverHttp).
 */
class RoomsCanaryGateOverHttpTest extends TestCase
{
    use GatesCanaryOverHttp;
    use LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    /** Enforced slug => the panel URL it is supposed to open. */
    private const CANARY_PAGES = [
        'browse-rooms' => '/admin/rooms',
    ];

    /** Near-miss of each canary => the page it must NOT open. */
    private const NEAR_MISS_SLUGS = [
        'browse-room' => '/admin/rooms',
    ];

    /** A real slug that is none of the gates, held by the refused actor (zero permissions is refused by a different rule). */
    private const UNRELATED_SLUG = 'browse-bans';

    protected function setUp(): void
    {
        parent::setUp();

        // the permission rows of a feature's panel screens are planted by feature:install / feature:upgrade, not by enabling the module
        if (! \Illuminate\Support\Facades\DB::table('admin_permissions')->where('slug', 'browse-rooms')->exists()) {
            $this->markTestSkipped('the panel rows of voice_rooms are not planted in this database (it has the module enabled, not installed with feature:install)');
        }
    }
}
