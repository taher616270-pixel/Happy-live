<?php

namespace Tests\Unit\Admin;

use App\Admin\Support\PortalRoles;
use PHPUnit\Framework\TestCase;

/** The system roles are what the features registered: locked by slug, hidden or shown, position or not. The base names none. */
class PortalRolesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        PortalRoles::flush();
    }

    protected function tearDown(): void
    {
        PortalRoles::flush();
        parent::tearDown();
    }

    public function test_a_registered_role_is_locked_and_the_flags_split_the_lists(): void
    {
        PortalRoles::register('role_a', 'role_a', []);
        PortalRoles::register('role_b', 'role_b', ['holds_role' => false, 'hidden' => true]);

        $this->assertSame(['role_a', 'role_b'], PortalRoles::slugs());
        $this->assertTrue(PortalRoles::isSystem('role_b'));
        $this->assertSame(['role_a'], PortalRoles::visibleSlugs());
        $this->assertSame(['role_b'], PortalRoles::hiddenSlugs());
        $this->assertSame(['role_a'], PortalRoles::holderTypes());
    }

}
