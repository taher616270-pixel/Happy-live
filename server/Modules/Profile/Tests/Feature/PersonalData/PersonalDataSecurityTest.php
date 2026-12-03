<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\PersonalData;

use App\Models\User;
use App\Support\ProfileUpdateParts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\Sanctum;
use Modules\Profile\PersonalData\Rules\AtLeast18;
use Modules\Profile\PersonalData\Services\IpCountry;
use Modules\Profile\PersonalData\Services\PersonalDataWriter;
use Modules\Profile\Entities\Profile;
use Tests\TestCase;

/**
 * Second security review: the CDN country header is believed only from the CDN (switch on, peer inside the ranges), the date of birth is a real
 * Y-m-d date, it cannot be skipped at sign-up, and the writer stores nothing else.
 */
class PersonalDataSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private function iso(array $server, array $config = []): ?string
    {
        config($config + ['profile.country.trust_country_header' => false, 'profile.country.cdn_ranges' => []]);

        return app(IpCountry::class)->iso(Request::create('/', 'POST', [], [], [], $server));
    }

    public function test_the_country_header_is_ignored_by_default_whoever_sends_it(): void
    {
        $this->assertNull($this->iso(['REMOTE_ADDR' => '8.8.8.8', 'HTTP_CF_IPCOUNTRY' => 'SA']));
        $this->assertNull($this->iso(['REMOTE_ADDR' => '173.245.48.9', 'HTTP_CF_IPCOUNTRY' => 'SA'], ['profile.country.cdn_ranges' => ['173.245.48.0/20']]), 'the ranges alone are not the switch');
    }

    public function test_the_switch_with_no_ranges_trusts_nobody(): void
    {
        $this->assertNull($this->iso(['REMOTE_ADDR' => '8.8.8.8', 'HTTP_CF_IPCOUNTRY' => 'SA'], ['profile.country.trust_country_header' => true]));
    }

    public function test_the_header_is_believed_only_from_a_peer_inside_the_cdn_ranges(): void
    {
        $on = ['profile.country.trust_country_header' => true, 'profile.country.cdn_ranges' => ['173.245.48.0/20', '2400:cb00::/32']];

        $this->assertSame('SA', $this->iso(['REMOTE_ADDR' => '173.245.48.9', 'HTTP_CF_IPCOUNTRY' => 'sa'], $on));
        $this->assertSame('SA', $this->iso(['REMOTE_ADDR' => '2400:cb00::1', 'HTTP_CF_IPCOUNTRY' => 'SA'], $on));
        $this->assertNull($this->iso(['REMOTE_ADDR' => '8.8.8.8', 'HTTP_CF_IPCOUNTRY' => 'SA'], $on), 'a client that reached the server directly');
        $this->assertNull($this->iso(['REMOTE_ADDR' => '8.8.8.8', 'HTTP_X_FORWARDED_FOR' => '173.245.48.9', 'HTTP_CF_IPCOUNTRY' => 'SA'], $on), 'a forwarded address is not the peer');
    }

    public function test_only_a_real_y_m_d_date_of_someone_18_or_older_is_a_date_of_birth(): void
    {
        $rule = fn (string $d): bool => Validator::make(['birthday' => $d], ['birthday' => [new AtLeast18()]])->passes();

        foreach (['-30 years', '0000-00-00', '2000-02-31', '1999-1-1', 'yesterday', 'now', '1990-05-06 25:00', '1850-01-01', '06/05/1990', '9999-12-31'] as $bad) {
            $this->assertFalse($rule($bad), "'{$bad}' is not a date of birth");
        }
        $this->assertTrue($rule('1990-05-06'));
        $this->assertTrue($rule('١٩٩٠-٠٥-٠٦'), 'Arabic digits are read');
        $this->assertTrue($rule(now()->subYears(18)->toDateString()));
        $this->assertFalse($rule(now()->subYears(18)->addDay()->toDateString()), 'the day before the 18th birthday');
    }

    public function test_the_sign_up_call_cannot_skip_the_date_of_birth_but_a_later_edit_can(): void
    {
        $fresh = User::factory()->create(['is_first_login' => 1]);
        $old = User::factory()->create(['is_first_login' => 0]);
        $judge = fn (User $u, array $data): bool => Validator::make($data, ['birthday' => ProfileUpdateParts::checks($u, Request::create('/'))['birthday']])->passes();

        $this->assertFalse($judge($fresh, []), 'first login without a birthday');
        $this->assertFalse($judge($fresh, ['birthday' => null]));
        $this->assertFalse($judge($fresh, ['birthday' => '06/05/1990']), 'not Y-m-d');
        $this->assertFalse($judge($fresh, ['birthday' => '1990-05-06 10:00']));
        $this->assertTrue($judge($fresh, ['birthday' => '1990-05-06']));
        $this->assertTrue($judge($old, []), 'an edit that does not touch the birthday');
        $this->assertFalse($judge($old, ['birthday' => '-30 years']));
    }

    public function test_the_sign_up_endpoint_refuses_a_first_login_without_a_birthday(): void
    {
        $user = User::factory()->create(['is_first_login' => 1]);
        Sanctum::actingAs($user);

        $refused = $this->postJson('/api/profile/update', ['name' => 'Someone']);
        $this->assertSame(422, $refused->getStatusCode(), $refused->getContent());
        $this->assertStringContainsString("birthday", $refused->getContent());
        $this->assertSame(1, (int) $user->fresh()->is_first_login, 'nothing was written');

        $this->postJson('/api/profile/update', ['name' => 'Someone', 'birthday' => '1990-05-06'])->assertOk();
        $this->assertSame(1, (int) $user->fresh()->is_first_login, 'the photo, the gender and the country are still missing: the person stays at the details screen');
        $this->assertSame('1990-05-06', substr((string) Profile::where('user_id', $user->id)->value('birthday'), 0, 10));
    }

    public function test_the_writer_stores_a_sound_date_and_nothing_else(): void
    {
        $user = User::factory()->create();
        $writer = app(PersonalDataWriter::class);

        $writer->save($user, ['birthday' => '١٩٩٠-٠٥-٠٦']);
        $this->assertSame('1990-05-06', substr((string) Profile::where('user_id', $user->id)->value('birthday'), 0, 10));

        foreach (['-30 years', '0000-00-00', now()->subYears(10)->toDateString(), '1990-05-06 10:00'] as $bad) {
            try {
                $writer->save($user, ['birthday' => $bad]);
                $this->fail("'{$bad}' reached the column");
            } catch (\Exception $e) {
                $this->assertSame('1990-05-06', substr((string) Profile::where('user_id', $user->id)->value('birthday'), 0, 10), 'the stored date stays');
            }
        }
    }
}
