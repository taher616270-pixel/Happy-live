<?php

namespace Modules\Family\Tests\Feature;

use App\Admin\Support\UserRowActions;
use Illuminate\Http\Request;
use Modules\Family\Admin\Actions\KickOfFamilyAction;
use Modules\Family\Providers\FamilyServiceProvider;
use ReflectionProperty;
use Tests\TestCase;

/** The "kick from family" button is the families' own (the agencies' provider drew it until now): same screens, capability prefix and order. */
final class FamilyUserRowActionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        UserRowActions::flush();
        FamilyServiceProvider::registerUserRowActions();
    }

    protected function tearDown(): void
    {
        UserRowActions::flush();
        FamilyServiceProvider::registerUserRowActions();
        parent::tearDown();
    }

    private function buttons(): array
    {
        $p = new ReflectionProperty(UserRowActions::class, 'buttons');
        $p->setAccessible(true);

        return $p->getValue();
    }

    public function test_the_button_keeps_the_screens_the_capability_and_the_order_it_had(): void
    {
        $b = $this->buttons();

        $this->assertSame('families', $b['kick-family']['owner']);
        $this->assertSame('kick-family-switch', $b['kick-family']['permission']);
        $this->assertSame(['users', 'hosts'], $b['kick-family']['screens']);
        $this->assertNull($b['kick-family-open']['permission']);
        $this->assertSame(['free-users', 'users-family'], $b['kick-family-open']['screens']);
        $this->assertSame([11, 11], [$b['kick-family']['order'], $b['kick-family-open']['order']]);
    }

    public function test_only_a_user_in_a_family_gets_it_and_it_builds_the_families_action(): void
    {
        $b = $this->buttons();
        $in = (object) ['id' => 8, 'family_id' => 5];
        $out = (object) ['id' => 9, 'family_id' => 0];

        foreach (['kick-family', 'kick-family-open'] as $key) {
            $this->assertTrue(($b[$key]['when'])($in), $key);
            $this->assertFalse(($b[$key]['when'])($out), $key);
        }
        $this->assertInstanceOf(KickOfFamilyAction::class, ($b['kick-family-open']['make'])($in, new Request()));
    }
}
