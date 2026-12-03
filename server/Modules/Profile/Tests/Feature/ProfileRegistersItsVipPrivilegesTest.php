<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Support\FeatureSwitch;
use App\Support\UserPayload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Profile\Entities\Profile;
use Modules\Profile\Http\Requests\ProfileRequest;
use Modules\Profile\Services\ProfileService;
use Modules\Profile\Tests\Support\RequiresFeatures;
use Modules\Vip\Tests\Support\GrantsBehaviourByVip;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Owner 11-05: VIP itself holds the icon only; the profile registers the privileges it reads (19 hide visits, 13 hide country, 22 animated
 * picture) from its own provider, as `switch` kinds, with no VIP class named and no `requires: vip`. Profile off = nothing of it is listed.
 */
final class ProfileRegistersItsVipPrivilegesTest extends RegressionTestCase
{
    use GrantsBehaviourByVip;
    use RequiresFeatures;

    private const KINDS = [19, 13, 22];

    protected function tearDown(): void
    {
        Cache::forget('app_feature_status_profile');
        FeatureSwitch::flush();
        parent::tearDown();
    }

    private function slot(int $kind): ?array
    {
        return PanelSlots::get('vip.privileges', (string) $kind);
    }

    public function test_the_profile_registers_each_of_its_three_kinds_as_a_switch_with_its_own_texts(): void
    {
        foreach (self::KINDS as $kind) {
            $slot = $this->slot($kind);
            $this->assertNotNull($slot, "kind {$kind} is not registered by the profile");
            $this->assertSame('switch', $slot['mode']);
            $this->assertNotSame('', trim((string) $slot['name']));
            $this->assertNotSame('', trim((string) $slot['name_en']));
            $this->assertNotSame($slot['name'], $slot['name_en'], "kind {$kind}: the Arabic and English names must differ");
            $this->assertStringNotContainsString('profile::vip', (string) $slot['name_en'], 'a translation key leaked');
        }
        $visits = $this->slot(19);
        $this->assertSame(['hide_visits', 'visit_hidden', true], [$visits['payload'], $visits['card_flag'], $visits['user_switch']]);
        $country = $this->slot(13);
        $this->assertSame(['hide_country', 'country_hidden', true], [$country['payload'], $country['card_flag'], $country['user_switch']]);
        $gif = $this->slot(22);
        $this->assertSame('vip_upload_gif', $gif['card_flag']);
        $this->assertArrayNotHasKey('payload', $gif);
        $this->assertTrue($gif['user_switch']);
        $this->assertArrayNotHasKey('switch', $visits + $country + $gif);
    }

    public function test_the_registration_names_no_vip_class_and_the_profile_does_not_require_vip(): void
    {
        $provider = (string) file_get_contents(base_path('Modules/Profile/Providers/ProfileServiceProvider.php'));
        $this->assertStringNotContainsString('Modules\Vip', $provider);
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        $this->assertNotContains('vip', $manifest['requires']);
        $this->assertNotContains('vip', array_map(fn ($r) => explode(':', (string) $r)[0], $manifest['requires']));
    }

    public function test_with_the_profile_off_none_of_its_kinds_is_listed(): void
    {
        Cache::forever('app_feature_status_profile', false);
        FeatureSwitch::flush();
        foreach (self::KINDS as $kind) {
            $this->assertNull($this->slot($kind), "kind {$kind} is listed while the profile is off");
        }
    }

    public function test_a_member_whose_level_carries_19_and_13_answers_the_payloads_and_one_without_does_not(): void
    {
        $this->requireFeatures('Vip');
        $with = $this->makeUser();
        $without = $this->makeUser();
        $this->grantBehaviourByVip((int) $with->id, [19, 13]);
        foreach (['hide_visits', 'hide_country'] as $key) {
            $this->assertTrue((bool) UserPayload::value(null, $key, $with, false), "{$key} not held with VIP");
            $this->assertFalse((bool) UserPayload::value(null, $key, $without, false), "{$key} held without VIP");
        }
    }

    private function gif(): UploadedFile
    {
        $hex = '474946383961' . '0100010080000000' . '000000ffffff' . '21ff0b4e45545343415045322e30030100000000'
            . '21f904040a0000002c0000000001000100000202440100' . '21f904040a0000002c0000000001000100000202440100' . '3b';
        $path = sys_get_temp_dir() . '/pvp_' . uniqid() . '.bin';
        file_put_contents($path, hex2bin($hex));

        return new UploadedFile($path, 'avatar.gif', 'image/gif', null, true);
    }

    private function setAvatar(int $userId, UploadedFile $file): void
    {
        $request = ProfileRequest::create('/api/v1/profile/update', 'POST', [], [], ['image' => $file]);
        $request->setUserResolver(fn () => \App\Models\User::find($userId));
        app(ProfileService::class)->updateProfile($request);
    }

    public function test_a_gif_picture_is_accepted_for_a_level_that_carries_22_without_any_store_pack(): void
    {
        $this->requireFeatures('Vip');
        Storage::fake('public');
        Storage::fake('local');
        Queue::fake();
        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        $this->grantBehaviourByVip((int) $user->id, [22]);

        $this->setAvatar((int) $user->id, $this->gif());

        $this->assertStringEndsWith('.gif', (string) Profile::where('user_id', $user->id)->value('avatar'));
    }

    public function test_a_gif_picture_is_refused_for_a_member_without_the_privilege_even_with_a_store_pack_of_22(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        Queue::fake();
        $user = $this->makeUser();
        Profile::firstOrCreate(['user_id' => $user->id]);
        \Illuminate\Support\Facades\DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 22, 'get_type' => 4, 'target_id' => null, 'num' => 1, 'use_num' => 1,
            'expire' => 0, 'is_used' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $before = Profile::where('user_id', $user->id)->value('avatar');

        try {
            $this->setAvatar((int) $user->id, $this->gif());
        } catch (\Throwable) {
        }

        $this->assertSame($before, Profile::where('user_id', $user->id)->value('avatar'));
    }
}
