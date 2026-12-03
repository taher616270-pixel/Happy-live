<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use App\Support\Identity\FirstInfo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\PersonalData\Services\CountryMode;
use Tests\TestCase;

/**
 * The details screen ("tell us about yourself") is the profile's: it names everything a new person still lacks (name, photo, date of birth,
 * gender, country), the base asks nothing, and the first-entry flag comes down only when nothing is missing.
 */
final class FirstInfoOfTheProfileTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
    }

    private function newcomer(array $attributes = []): User
    {
        $user = User::factory()->create($attributes + ['name' => '', 'is_first_login' => 1, 'gender_chosen' => 0, 'country_id' => null]);
        DB::table('profiles')->updateOrInsert(['user_id' => $user->id], ['avatar' => null, 'birthday' => null]);

        return $user->fresh();
    }

    public function test_a_new_person_lacks_everything_and_each_given_thing_leaves_the_list(): void
    {
        (new SettingsService())->set(CountryMode::OPTIONAL, '0');
        $me = $this->newcomer();
        $this->assertSame(['name', 'photo', 'birthday', 'gender', 'country'], FirstInfo::missing($me));

        $me->update(['name' => 'Layla']);
        DB::table('profiles')->where('user_id', $me->id)->update(['birthday' => '1995-05-05']);
        DB::table('users')->where('id', $me->id)->update(['gender_chosen' => 1]);
        $this->assertSame(['photo', 'country'], FirstInfo::missing($me->fresh()));

        DB::table('profiles')->where('user_id', $me->id)->update(['avatar' => 'avatars/a.jpg']);
        $country = \Modules\Profile\PersonalData\Entities\Country::query()->forceCreate(['id' => 9391, 'name' => 'nq', 'e_name' => 'Nq', 'iso' => 'NQ', 'phone_code' => '9391', 'status' => 1])->id;
        DB::table('users')->where('id', $me->id)->update(['country_id' => $country]);
        $this->assertSame([], FirstInfo::missing($me->fresh()));
    }

    public function test_a_country_the_panel_made_optional_is_not_missing(): void
    {
        $me = $this->newcomer(['name' => 'Layla']);
        (new SettingsService())->set(CountryMode::OPTIONAL, '1');
        $this->assertNotContains('country', FirstInfo::missing($me));
        (new SettingsService())->set(CountryMode::OPTIONAL, '0');
        $this->assertContains('country', FirstInfo::missing($me));
    }

    public function test_a_save_with_a_bio_and_a_birthday_but_no_name_keeps_the_flag_up(): void
    {
        $me = $this->newcomer();
        Sanctum::actingAs($me);

        $this->post('api/profile/update', ['bio' => 'hello', 'birthday' => '1995-05-05'], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(1, (int) DB::table('users')->where('id', $me->id)->value('is_first_login'), 'the name is still missing: the person is still at the details screen');
    }

    /** the panel can write the date of birth; the details screen then draws no field for it, so the call it sends carries none */
    public function test_a_newcomer_whose_birthday_is_already_stored_saves_his_details_without_sending_it(): void
    {
        (new SettingsService())->set(CountryMode::OPTIONAL, '1');
        $me = $this->newcomer();
        DB::table('profiles')->where('user_id', $me->id)->update(['birthday' => '1995-05-05']);
        Sanctum::actingAs($me);

        $this->post('api/profile/update', ['name' => 'Layla', 'gender' => 0], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame('Layla', (string) DB::table('users')->where('id', $me->id)->value('name'));
        $this->assertSame('1995-05-05', substr((string) DB::table('profiles')->where('user_id', $me->id)->value('birthday'), 0, 10), 'the stored date stays');
    }

    public function test_a_newcomer_with_no_birthday_stored_still_cannot_skip_it(): void
    {
        (new SettingsService())->set(CountryMode::OPTIONAL, '1');
        $me = $this->newcomer();
        Sanctum::actingAs($me);

        $this->post('api/profile/update', ['name' => 'Layla', 'gender' => 0], ['Accept' => 'application/json'])->assertStatus(422);

        $this->assertSame('', (string) DB::table('users')->where('id', $me->id)->value('name'), 'nothing was written');
    }

    public function test_the_flag_comes_down_when_nothing_is_missing(): void
    {
        (new SettingsService())->set(CountryMode::OPTIONAL, '1');
        $me = $this->newcomer();
        DB::table('profiles')->where('user_id', $me->id)->update(['avatar' => 'avatars/a.jpg']);
        Sanctum::actingAs($me);

        $this->post('api/profile/update', ['name' => 'Layla', 'gender' => 0, 'birthday' => '1995-05-05'], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(0, (int) DB::table('users')->where('id', $me->id)->value('is_first_login'));
    }

    /** the photo rides on the same call: it is saved before what is missing is worked out, and no letter stands in for it first */
    public function test_a_sign_up_call_with_the_photo_saves_it_before_the_missing_are_counted(): void
    {
        \Illuminate\Support\Facades\Storage::fake(\App\Helpers\Common::webDisk());
        \Illuminate\Support\Facades\Queue::fake([\App\Jobs\ConvertImageToWebPJob::class]);
        (new SettingsService())->set(CountryMode::OPTIONAL, '1');
        $me = $this->newcomer();
        Sanctum::actingAs($me);

        $this->post('api/profile/update', [
            'name' => 'Layla', 'gender' => 0, 'birthday' => '1995-05-05',
            'image' => \Illuminate\Http\UploadedFile::fake()->image('me.png', 200, 200),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(0, (int) DB::table('users')->where('id', $me->id)->value('is_first_login'));
        $this->assertNotEmpty(DB::table('profiles')->where('user_id', $me->id)->value('avatar'));
    }

    public function test_a_sign_up_call_without_the_photo_keeps_the_person_at_the_screen_and_leaves_no_letter_in_its_place(): void
    {
        (new SettingsService())->set(CountryMode::OPTIONAL, '1');
        $me = $this->newcomer();
        Sanctum::actingAs($me);

        $this->post('api/profile/update', ['name' => 'Layla', 'gender' => 0, 'birthday' => '1995-05-05'], ['Accept' => 'application/json'])->assertOk();

        $this->assertSame(1, (int) DB::table('users')->where('id', $me->id)->value('is_first_login'));
        $this->assertEmpty(DB::table('profiles')->where('user_id', $me->id)->value('avatar'));
        $this->assertSame(['photo'], FirstInfo::missing($me->fresh()));
    }
}
