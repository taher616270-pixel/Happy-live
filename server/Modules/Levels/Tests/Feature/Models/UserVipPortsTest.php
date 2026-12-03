<?php

namespace Modules\Levels\Tests\Feature\Models;

use Modules\Mall\Enums\WareType;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * User asks the privilege QUESTION (vip.privilege_has, which Mall's getPackWithType* readers put to the VIP feature; never the VIP model or gate directly): whether a behaviour privilege is held comes from its answer.
 */
final class UserVipPortsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Vip');
    }

    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private function user(array $attrs = []): User
    {
        $u = new User();
        $u->setRawAttributes($attrs + ['id' => 910001, 'received_level' => 2, 'sender_level' => 1, 'sub_receiver_num' => 0, 'sub_sender_num' => 0, 'total_diamond_received' => 0, 'total_diamond_send' => 0], true);

        return $u;
    }

    public function test_a_behaviour_privilege_is_asked_of_the_privilege_question(): void
    {
        $type = WareType::behaviourTypes()[0];
        $asked = [];
        FeatureCalls::register('vip.privilege_has', 'vip', function ($user, $kind) use (&$asked): bool {
            $asked[] = [$user instanceof User ? $user->id : $user, (int) $kind];

            return true;
        });
        $u = $this->user();

        $this->assertTrue($u->getPackWithType($type));
        $this->assertTrue($u->getPackWithTypeV2($type));
        $this->assertTrue($u->getPackWithTypeV3($type));
        $this->assertSame([[910001, $type], [910001, $type], [910001, $type]], $asked, 'the three readers ask vip.privilege_has, never read a pack for a behaviour type');
    }
}
