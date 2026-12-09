<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use Tests\Feature\Portal\ShippingOwnerSingleMessageTest;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Tests\TestCase;

/**
 * The host-agency form's owner and BD fields (AgencyPortalTrait::ownerFieldRules / bdFieldRules), country and region portals. A user id that
 * does not exist and a user id of a country the manager does not run must get ONE answer - two would tell the manager that an id exists
 * elsewhere (the charger-agency form is pinned by ShippingOwnerSingleMessageTest). A BD is the other way
 * round by design: "any BD, in any country" (#338), so there is no out-of-scope BD to answer about - only a BD that does not exist is refused,
 * and one of another country is accepted. The pins compare the answers with each other AND pin the words, so a return to the old wording is caught. The region portal has no edit
 * or create on these forms (403, pinned below).
 */
class HostAgencyOwnerBdSingleMessageTest extends TestCase
{
    use CharacterizesPortalScreens;
    use DatabaseTransactions;

    protected const FIXTURE = __DIR__ . '/../../Fixtures/portal-screens/none.json';
    protected const WRITE_ENV = 'HOST_AGENCY_MESSAGE_NEVER_WRITES';

    protected function cacheSeed(): array
    {
        return ['host_agency' => 1];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanWorld(array_values(array_filter(
            ['users', 'profiles', 'charges', 'agency_join_requests', 'users_joined_agencies', 'packs', 'wares', 'gift_logs'],
            fn ($table) => Schema::hasTable($table)
        )));
        $all = ['browse-agency', 'show-agency', 'create-agency', 'edit-agency'];
        $this->seedWorld(['country' => $all, 'sub_country' => $all, 'region' => $all]);
        \App\Models\Admin::flushAllCachedPermissions();
    }

    private function user(int $id, int $country): int
    {
        DB::table('users')->insert([
            'id' => $id, 'name' => 'QA-PS-USER-' . $id, 'uid' => 960000000 + $id, 'country_id' => $country, 'coin_balance' => 1000,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    private function hostAgency(int $id, int $country): int
    {
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $id, 'name' => 'QA-PS-AGENCY-' . $id, 'type' => 1, 'country_id' => $country, 'app_owner_id' => null, 'coins' => 100, 'phone' => '1000' . $id, 'phone_code' => '+20',
            'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return $id;
    }

    /** the validation messages of the form, per field, for an update of the account's own host agency */
    private function answer(string $kind, string $prefix, int $agency, array $fields): array
    {
        $response = $this->as($kind)->from(url("/{$prefix}/agencies"))->put("/{$prefix}/agencies/{$agency}", $fields + ['name' => 'QA-PS-AGENCY-RENAMED', 'bd_id' => '']);

        return $this->page($response)['validation'] ?? [];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function managers(): array
    {
        return ['country manager' => ['country_a', 'country']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('managers')]
    public function test_a_missing_owner_and_an_owner_of_another_country_get_the_same_answer(string $kind, string $prefix): void
    {
        $agency = $this->hostAgency(972961, self::COUNTRY_A);
        $foreign = $this->user(971961, self::COUNTRY_B);

        $missing = $this->answer($kind, $prefix, $agency, ['app_owner_id' => 979961])['app_owner_id'] ?? null;
        $elsewhere = $this->answer($kind, $prefix, $agency, ['app_owner_id' => $foreign])['app_owner_id'] ?? null;

        $this->assertNotNull($missing, 'an owner that does not exist is refused');
        $this->assertNotNull($elsewhere, 'an owner of another country is refused');
        $this->assertSame($missing, $elsewhere, 'word for word the same: nothing tells which one the id was');
        $this->assertSame(['User not found'], $elsewhere, 'the exact words, so a return to the old wording is caught');
        $this->assertNull(DB::table('agencies')->where('id', $agency)->value('app_owner_id'), 'and nothing was stored');
    }

    public function test_the_region_portal_cannot_edit_or_create_host_agencies(): void
    {
        $foreign = $this->user(971963, self::COUNTRY_B);
        $agency = $this->hostAgency(972963, self::COUNTRY_A);

        $put = $this->as('region')->from(url('/region/agencies'))->put('/region/agencies/' . $agency, ['name' => 'QA-PS-AGENCY-RENAMED', 'app_owner_id' => $foreign, 'bd_id' => '']);
        $post = $this->as('region')->from(url('/region/agencies'))->post('/region/agencies', ['name' => 'QA-PS-AGENCY-NEW', 'app_owner_id' => $foreign, 'bd_id' => '']);

        $put->assertStatus(403);
        $post->assertStatus(403);
        $this->assertNull(DB::table('agencies')->where('id', $agency)->value('app_owner_id'));
        $this->assertSame(0, DB::table('agencies')->where('name', 'QA-PS-AGENCY-NEW')->count());
    }

    public function test_the_create_form_answers_the_same_way_for_the_owner(): void
    {
        $foreign = $this->user(971962, self::COUNTRY_B);

        $answer = function (int $owner): ?string {
            $response = $this->as('country_a')->from(url('/country/agencies'))->post('/country/agencies', ['name' => 'QA-PS-AGENCY-NEW', 'app_owner_id' => $owner, 'bd_id' => '']);

            return ($this->page($response)['validation']['app_owner_id'] ?? [])[0] ?? null;
        };

        $this->assertSame('User not found', $answer(979962));
        $this->assertSame($answer(979962), $answer($foreign));
        $this->assertSame(0, DB::table('agencies')->where('name', 'QA-PS-AGENCY-NEW')->count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('managers')]
    public function test_a_bd_that_does_not_exist_is_refused_and_a_bd_of_another_country_is_not_a_scope_question(string $kind, string $prefix): void
    {
        $agency = $this->hostAgency(972962, self::COUNTRY_A);
        $foreignBd = DB::table('admin_users')->insertGetId([
            'email' => 'qa-ps-bd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA PS BD', 'type' => 'bd', 'country_id' => self::COUNTRY_B, 'parent_id' => 0,
            'default' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $missing = $this->answer($kind, $prefix, $agency, ['bd_id' => 979963])['bd_id'] ?? null;
        $elsewhere = $this->answer($kind, $prefix, $agency, ['bd_id' => $foreignBd])['bd_id'] ?? null;

        $this->assertSame(['The selected BD no longer exists. Pick another BD.'], $missing, 'a BD that does not exist is refused on bd_id, in these exact words');
        $this->assertNull($elsewhere, 'a BD of another country is accepted (#338: any BD, in any country) - the form has no out-of-scope BD answer to leak');
    }
}
