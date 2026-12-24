<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Models\User;
use App\Services\SettingsService;
use App\Support\ProfileUpdateParts;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\PersonalData\Entities\Country;
use Modules\Profile\PersonalData\Rules\AtLeast18;
use Modules\Profile\PersonalData\Services\CountryMode;
use Modules\Profile\PersonalData\Services\NewAccountCountry;
use Tests\TestCase;

/** Under 18 is refused, and the country mode decides who sets the country (auto: the IP, then a forced pick, then locked). */
class PersonalDataAgeAndCountryModeTest extends TestCase
{
    use DatabaseTransactions;

    private function country(int $id, string $iso): Country
    {
        return Country::query()->forceCreate(['id' => $id, 'name' => "n$iso", 'e_name' => "E $iso", 'iso' => $iso, 'phone_code' => '9' . $id, 'status' => 1]);
    }

    private function mode(string $mode): void
    {
        (new SettingsService())->set(CountryMode::KEY, $mode);
    }

    public function test_a_date_of_birth_under_18_is_refused_and_18_passes_even_in_arabic_digits(): void
    {
        $rule = fn (string $date): bool => Validator::make(['birthday' => $date], ['birthday' => [new AtLeast18()]])->passes();

        $this->assertFalse($rule(now()->subYears(17)->subDays(300)->toDateString()));
        $this->assertFalse($rule(now()->addDay()->toDateString()));
        $this->assertTrue($rule(now()->subYears(18)->toDateString()));
        $this->assertTrue($rule('١٩٩٠-٠٥-٠٦'));

        $rules = ProfileUpdateParts::checks(User::factory()->create(), Request::create('/'));
        $this->assertFalse(Validator::make(['birthday' => now()->subYears(10)->toDateString()], ['birthday' => $rules['birthday']])->passes(), 'the edit-profile request refuses it too');
        $this->assertTrue(Validator::make(['birthday' => '١٩٩٠-٠٥-٠٦'], ['birthday' => $rules['birthday']])->passes(), 'the edit-profile request accepts the Arabic digits the app displays and sends');
    }

    public function test_user_mode_is_the_default_and_nothing_is_required_or_locked(): void
    {
        $user = User::factory()->create();

        $this->assertSame('user', CountryMode::current());
        $this->assertFalse(CountryMode::requiredFor($user));
        $this->assertFalse(CountryMode::lockedFor($user));
    }

    public function test_auto_mode_takes_the_country_from_the_ip_header_only(): void
    {
        $this->country(9201, 'XQ');
        $this->mode('auto');
        $new = app(NewAccountCountry::class);
        // the header counts only from the CDN: switch on, and the connecting machine inside the CDN ranges
        config(['profile.country.trust_country_header' => true, 'profile.country.cdn_ranges' => ['173.245.48.0/20']]);
        $cdn = ['REMOTE_ADDR' => '173.245.48.9'];

        $this->app->instance('request', Request::create('/', 'POST', [], [], [], ['HTTP_CF_IPCOUNTRY' => 'xq'] + $cdn));
        $this->assertSame(['country_id' => 9201], $new->fieldsFor(['iso' => 'ZZ', 'phone' => '+0']), 'the header decides, never what the app sent');

        foreach (['XX', 'T1', 'QQ', ''] as $unknown) {
            $this->app->instance('request', Request::create('/', 'POST', [], [], [], ['HTTP_CF_IPCOUNTRY' => $unknown] + $cdn));
            $this->assertSame([], $new->fieldsFor(['iso' => 'XQ', 'phone' => '+9201']), "'{$unknown}' names no country: none, and the app's iso is not a way");
        }

        $this->app->instance('request', Request::create('/'));
        $this->assertSame([], $new->fieldsFor(['iso' => 'XQ']), 'no header and no file: none');
    }

    public function test_auto_mode_asks_for_a_country_when_none_then_locks_what_is_set(): void
    {
        $this->country(9202, 'XR');
        $this->country(9203, 'XS');
        $this->mode('auto');
        $user = User::factory()->create();
        $user->forceFill(['country_id' => null])->save();

        $answer = UserPayload::extras($user, 'my_data', $user);
        $this->assertTrue($answer['country_required']);
        $this->assertFalse($answer['country_locked']);

        // the forced pick is allowed once
        Sanctum::actingAs($user);
        $this->putJson('/api/me/country', ['country_id' => 9202])->assertOk();
        $user->refresh();
        $this->assertSame(9202, (int) $user->country_id);
        $this->assertTrue(CountryMode::lockedFor($user));
        $this->assertFalse(CountryMode::requiredFor($user));

        // then it cannot be edited, by either request nor the edit-profile write
        Sanctum::actingAs($user);
        $this->putJson('/api/me/country', ['country_id' => 9203])->assertStatus(403);
        ProfileUpdateParts::saved($user, Request::create('/'), ['country_id' => 9203]);
        $this->assertSame(9202, (int) $user->fresh()->country_id);
    }

    public function test_user_mode_lets_the_user_change_the_country(): void
    {
        $this->country(9204, 'XT');
        $this->country(9205, 'XU');
        $this->mode('user');
        $user = User::factory()->create();

        Sanctum::actingAs($user);
        $this->putJson('/api/me/country', ['country_id' => 9204])->assertOk();
        Sanctum::actingAs($user);
        $this->putJson('/api/me/country', ['country_id' => 9205])->assertOk();
        $this->assertSame(9205, (int) $user->fresh()->country_id);
    }
}
