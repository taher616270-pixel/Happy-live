<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Tests\Feature\Payment;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use App\Models\User;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

/**
 * The owner of a frozen shipping agency opens it and is told, in words and in his language, that it is frozen: a 200 with
 * `is_frozen: true` and `frozen_message`, never a 403 and never a screen with nothing on it.
 */
final class FrozenShippingAgencyOwnerSeesWhyTest extends AgencyRegressionTestCase
{
    private function agency(User $owner, bool $frozen): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'type' => 2, 'owner_id' => $owner->id, 'app_owner_id' => $owner->id, 'name' => 'frozen-ag', 'coins' => 10, 'status' => 1,
            'is_frozen' => $frozen ? 1 : 0, 'country_id' => $this->sharedCountryId(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function owner(): User
    {
        return User::factory()->create(['uid' => (string) random_int(10000000, 99999999)]);
    }

    public function test_a_frozen_agency_owner_gets_200_with_the_flag_and_a_message(): void
    {
        $owner = $this->owner();
        $this->agency($owner, true);
        Sanctum::actingAs($owner);

        $res = $this->getJson('/api/agencies/get-info')->assertOk();

        $res->assertJsonPath('data.is_frozen', true);
        $this->assertSame(__('paymentgateways::api_responses.shipping_agency_frozen'), $res->json('data.frozen_message'));
        $this->assertNotSame('paymentgateways::api_responses.shipping_agency_frozen', $res->json('data.frozen_message'), 'the key is missing from the language file');
        $this->assertSame('frozen-ag', $res->json('data.name'), 'the owner still sees his agency');
    }

    public function test_the_message_follows_the_owners_language_in_both_shipped_files(): void
    {
        $seen = [];
        foreach (['en', 'ar'] as $locale) {
            $text = __('paymentgateways::api_responses.shipping_agency_frozen', [], $locale);
            $this->assertNotSame('paymentgateways::api_responses.shipping_agency_frozen', $text, "{$locale} has no translation");
            $seen[$text] = true;
        }
        $this->assertCount(2, $seen, 'two languages carry the same text: one is an untranslated copy');
    }

    public function test_an_active_agency_owner_sees_no_frozen_flag_set(): void
    {
        $owner = $this->owner();
        $this->agency($owner, false);
        Sanctum::actingAs($owner);

        $res = $this->getJson('/api/agencies/get-info')->assertOk();

        $res->assertJsonPath('data.is_frozen', false);
        $this->assertNull($res->json('data.frozen_message'));
    }

    public function test_somebody_who_is_not_the_owner_gets_no_frozen_block(): void
    {
        $owner = $this->owner();
        $id = $this->agency($owner, true);
        Sanctum::actingAs($this->owner());

        $res = $this->getJson('/api/agencies/get-info/' . $id)->assertOk();

        $this->assertArrayNotHasKey('is_frozen', (array) $res->json('data'));
        $this->assertArrayNotHasKey('frozen_message', (array) $res->json('data'));
    }

    public function test_another_user_of_the_same_country_who_is_not_the_owner_gets_no_frozen_block(): void
    {
        $owner = $this->owner();
        $id = $this->agency($owner, true);
        // the acting user must CARRY the country (a column updated behind the model's back would leave the object without it)
        $neighbour = User::factory()->create(['uid' => (string) random_int(10000000, 99999999), 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['country_id' => $this->sharedCountryId()]);
        Sanctum::actingAs($neighbour);

        $res = $this->getJson('/api/agencies/get-info/' . $id)->assertOk();

        $this->assertArrayNotHasKey('is_frozen', (array) $res->json('data'), 'a user of the same country was treated as the owner');
        $this->assertArrayNotHasKey('frozen_message', (array) $res->json('data'));
        $this->assertSame($id, (int) $res->json('data.id'), 'the visitor view itself still works');
    }
}
