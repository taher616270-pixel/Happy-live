<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Http\Requests\ProfileRequest;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Support\CountryResourceParts;
use Modules\Profile\Services\ProfileService;
use Modules\Profile\Social\Jobs\UserVisitJob;
use Modules\Profile\Tests\Support\HidesVisitsHolders;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 11-06: the member can switch off any privilege he holds. The profile reads each of its three through the one generic call
 * `vip.privilege_has` (true only when he holds it AND his switch is open) and registers each with `user_switch`.
 * The call is planted by the test: holds + open = answers true, anything else = false (a held privilege with the switch closed is "not listed").
 */
final class ProfileHonoursTheVipSwitchesTest extends RegressionTestCase
{
    use HidesVisitsHolders;

    public function test_the_three_kinds_are_registered_with_the_members_own_switch(): void
    {
        foreach ([19, 13, 22] as $kind) {
            $this->assertTrue(PanelSlots::get('vip.privileges', (string) $kind)['user_switch'] ?? false, "kind {$kind} has no user_switch");
        }
        foreach ([19, 13, 22] as $kind) {
            $this->assertArrayNotHasKey('switch', PanelSlots::get('vip.privileges', (string) $kind));
        }
    }

    // 19 hide visits

    public function test_19_holder_with_the_switch_open_leaves_no_visit(): void
    {
        $visitor = User::factory()->create();
        $owner = User::factory()->create();
        $this->holdsOpen([$visitor->id], 19);

        (new UserVisitJob($visitor->id, $owner->id))->handle();

        $this->assertSame(0, DB::table('profile_visitors')->where('user_id', $owner->id)->count());
    }

    public function test_19_holder_with_the_switch_closed_is_recorded_like_anyone(): void
    {
        $visitor = User::factory()->create();
        $owner = User::factory()->create();
        $this->holdsOpen([], 19);

        (new UserVisitJob($visitor->id, $owner->id))->handle();

        $this->assertSame(1, DB::table('profile_visitors')->where('user_id', $owner->id)->where('visitor_id', $visitor->id)->count());
    }

    // 13 hide country

    private function memberWithCountry(): User
    {
        $iso = 'Q' . chr(random_int(65, 90));
        $country = Country::create(['iso' => $iso, 'iso3' => $iso . 'X', 'e_name' => 'Qland ' . $iso, 'name' => 'Qland ' . $iso, 'phone_code' => '+999', 'status' => 1, 'flag' => 'f.png']);
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['country_id' => $country->id]);

        return User::find($user->id);
    }

    public function test_13_holder_with_the_switch_open_shows_an_empty_country(): void
    {
        $user = $this->memberWithCountry();
        $this->holdsOpen([$user->id], 13);

        $this->assertEquals((object) [], CountryResourceParts::screens()['user_v1']($user, null)['country']);
    }

    public function test_13_holder_with_the_switch_closed_shows_his_country(): void
    {
        $user = $this->memberWithCountry();
        $this->holdsOpen([], 13);

        $country = CountryResourceParts::screens()['user_v1']($user, null)['country'];
        $this->assertNotEquals((object) [], $country);
        $this->assertNotEmpty((array) $country);
    }

    // 22 animated picture

    private function gif(): UploadedFile
    {
        $hex = '474946383961' . '0100010080000000' . '000000ffffff' . '21ff0b4e45545343415045322e30030100000000'
            . '21f904040a0000002c0000000001000100000202440100' . '21f904040a0000002c0000000001000100000202440100' . '3b';
        $path = sys_get_temp_dir() . '/pvs_' . uniqid() . '.bin';
        file_put_contents($path, hex2bin($hex));

        return new UploadedFile($path, 'avatar.gif', 'image/gif', null, true);
    }

    private function setAvatar(int $userId): void
    {
        $request = ProfileRequest::create('/api/v1/profile/update', 'POST', [], [], ['image' => $this->gif()]);
        $request->setUserResolver(fn () => User::find($userId));
        app(ProfileService::class)->updateProfile($request);
    }

    public function test_22_holder_with_the_switch_open_gets_the_gif(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $this->holdsOpen([$user->id], 22);

        $this->setAvatar((int) $user->id);

        $this->assertStringEndsWith('.gif', (string) Profile::where('user_id', $user->id)->value('avatar'));
    }

    public function test_22_holder_with_the_switch_closed_is_refused_the_gif(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Queue::fake();
        $user = User::factory()->create();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $before = Profile::where('user_id', $user->id)->value('avatar');
        $this->holdsOpen([], 22);

        try {
            $this->setAvatar((int) $user->id);
        } catch (\Throwable) {
        }

        $this->assertSame($before, Profile::where('user_id', $user->id)->value('avatar'));
    }
}
