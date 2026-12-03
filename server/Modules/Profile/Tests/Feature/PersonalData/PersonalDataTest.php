<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\PersonalData;

use Modules\Profile\Entities\Profile;
use App\Models\User;
use App\Support\ProfileUpdateParts;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Tests\TestCase;

class PersonalDataTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_edit_profile_request_saves_the_birthday_and_country_and_the_parts_read_it_back(): void
    {
        $user = User::factory()->create();
        $validated = ['birthday' => '١٩٩٠-٠٥-٠٦'];

        $rules = ProfileUpdateParts::rules($user, Request::create('/'), []);
        foreach (['birthday', 'country', 'country_id'] as $field) {
            $this->assertArrayHasKey($field, $rules);
        }
        $this->assertArrayNotHasKey('gender', $rules);

        ProfileUpdateParts::saved($user, Request::create('/'), $validated);

        $profile = Profile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('1990-05-06', substr((string) $profile->getRawOriginal('birthday'), 0, 10));

        $card = UserPayload::extras($profile, 'profile_card', $profile);
        $this->assertSame('1990-05-06', $card['birthday']);
        $this->assertArrayNotHasKey('province', $card);
        $this->assertArrayNotHasKey('city', $card);
    }

    public function test_the_profile_card_prints_the_gender_of_the_user(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['gender' => 0])->save();
        $profile = Profile::query()->firstOrCreate(['user_id' => $user->id]);

        $this->assertSame(0, UserPayload::extras($profile, 'profile_card', $profile)['gender']);
    }
}
