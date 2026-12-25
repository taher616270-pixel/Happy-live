<?php

namespace Modules\VoiceRooms\Tests\Feature\Agency;

use Modules\VoiceRooms\Entities\LiveTime;
use App\Models\User;
use App\Support\UserExtensions;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use PHPUnit\Framework\Attributes\Group;

/** N1ج: agencies registers User::getLiveTimeThisMonth itself, so the base can drop its copy; both must answer the same hours */
#[Group('needs:AgencyApp')]
class UserLiveTimeExtensionTest extends TestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('AgencyApp');
    }

    use DatabaseTransactions;

    public function test_the_agencies_provider_registers_the_method_under_its_own_name(): void
    {
        $this->assertSame('agencies', UserExtensions::registered()['methods']['getLiveTimeThisMonth'] ?? null);
    }

    public function test_the_extension_answers_the_same_hours_as_the_method_on_user(): void
    {
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
        LiveTime::create(['uid' => $user->id, 'start_time' => time(), 'hours' => 2.5, 'created_at' => now()->startOfMonth()->addHour()]);
        LiveTime::create(['uid' => $user->id, 'start_time' => time(), 'hours' => 1.5, 'created_at' => now()->startOfMonth()->addDay()]);
        LiveTime::create(['uid' => $user->id, 'start_time' => time(), 'hours' => 9, 'created_at' => now()->startOfMonth()->subDays(3)]);

        $viaExtension = UserExtensions::call($user, 'getLiveTimeThisMonth', []);

        $this->assertEquals(4.0, $viaExtension, 'rows of last month are outside the window');
        $this->assertEquals($user->getLiveTimeThisMonth(), $viaExtension);
    }

    public function test_a_member_who_joined_mid_month_counts_only_the_hours_since_the_join(): void
    {
        $agencyId = 987654;
        $user = User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'agency_id' => $agencyId]);
        $monthStart = now()->startOfMonth();
        \Modules\AgencyApp\Entities\UsersJoinedAgency::create([
            'agency_id' => $agencyId, 'user_id' => $user->id, 'type' => 2, 'join_date' => $monthStart->copy()->addDays(10),
        ]);
        LiveTime::create(['uid' => $user->id, 'start_time' => time(), 'hours' => 3, 'created_at' => $monthStart->copy()->addDays(2)]);
        LiveTime::create(['uid' => $user->id, 'start_time' => time(), 'hours' => 5, 'created_at' => $monthStart->copy()->addDays(12)]);
        LiveTime::create(['uid' => $user->id, 'start_time' => time(), 'hours' => 100, 'created_at' => $monthStart->copy()->addMonth()->addDays(2)]);

        $viaExtension = UserExtensions::call($user, 'getLiveTimeThisMonth', []);

        $this->assertEquals(5.0, $viaExtension, "the hours before the join are another agency's");
        $this->assertEquals($user->getLiveTimeThisMonth(), $viaExtension);
    }
}
