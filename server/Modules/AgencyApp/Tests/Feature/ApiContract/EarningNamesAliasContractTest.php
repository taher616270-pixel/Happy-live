<?php

namespace Modules\AgencyApp\Tests\Feature\ApiContract;

use Modules\AgencyApp\Transformers\Api\V1\AgencyResource;
use Modules\AgencyApp\Transformers\Api\V1\AgencyUsersTargetResource;
use Modules\AgencyApp\Transformers\Api\V1\HistoryAgencyResource;
use App\Http\Resources\Api\V1\ShowUserResource;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Phase 4 (money names in the DB): the API-side contract.
 *
 * Published APKs read the OLD money names (`salary`, `room_salary`, `pending_dollar`, `stop_transfer_salary`, `salaryTransfer`, (legacy-alias)
 * `user_salary`, `window_salary`). The new vocabulary (target earnings / earning withdrawal) must therefore reach the wire NEXT TO the
 * old name, same value, in the same payload - a straight rename kills every installed app (docs/NAMES-DICTIONARY.md). Two shapes:
 *
 *   ALIASED  the app reads it: old key AND new key present, equal values, both always present (a missing key is `null`, never absent:
 *            the app calls `.toDouble()` with no guard and `stop_transfer_salary` defaults to `true` = fail-closed when it is absent).
 *   RENAMED  nothing outside the backend reads it: the new key is present and the old one is gone.
 *
 * Every pair lives in ONE table (ALIASED / RENAMED below), so a name decision is a one-line change. The new names are the batch-C
 * proposal and follow Modules/AgencyApp/Tests/Support/phase4-name-map.php (`earning_usd` -> `target_earning`, `transfer_salary` -> `earnings_transfer_enabled`); legacy-alias
 * Mokalled confirms them in the plan review. The values are built from real rows / real resources, never copied from the code under test.
 *
 * The agency-target payloads (host-reports user_salary / window_salary, agency-data, user-agency-information) need a host-with-targets
 * world: they are pinned, with seeded amounts, by EarningNamesHostWorldContractTest (tests/Concerns/BuildsHostWithTargetsWorld).
 */
class EarningNamesAliasContractTest extends TestCase
{
    use DatabaseTransactions;
    use \Tests\Concerns\IsolatesAppSettingsFile;
    use \Modules\AgencyApp\Tests\Concerns\AssertsEarningNamePairs;
    use \Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;

    /** @var array<string, array{0: string, 1: string}> label => [old key path, new key path] - the 11 fields the app reads today, then the ones an OLDER published build read (review: git history of the app) */
    public const ALIASED = [
        'my_store.pending'         => ['pending_dollar', 'pending_earning_usd'], // legacy-alias
        'my_store.room_salary'            => ['room_salary', 'room_target_earning'],
        'app_setting.stop_transfer_salary' => ['stop_transfer_salary', 'stop_earnings_transfer'],
        'agency_users_target.salary'      => ['salary', 'target_earning'],
        'history_agency.salary'           => ['salary', 'target_earning'],
        'user_salary.salary'              => ['user_salary.salary', 'user_target_earning.target_earning'],
        'user_salary.window'              => ['window_salary', 'window_target_earning'],
        'user_salary.container'           => ['user_salary', 'user_target_earning'],
        // older builds (still on phones): they read these, so they are aliased too
        'all_users.transfer_flag'         => ['transfer_salary', 'earnings_transfer_enabled'], // legacy-alias
        'show_user.transfer_flag'         => ['transfer_salary', 'earnings_transfer_enabled'], // legacy-alias
        'agency_data.total_salary'        => ['total_salary', 'total_target_earning'],
        'agency_data.last_salary'         => ['last_salary', 'last_month_target_earning'],
        'agency_data.current_salary'      => ['current_salary', 'current_target_earning'],
        'agency_data.host_sallary'        => ['host_sallary', 'host_target_earning'],
        'user_agency_information.total_salary' => ['total_salary', 'total_target_earning'],
    ];

    /**
     * The one pair whose two names do NOT carry the same value: `salaryTransfer` is the agency's wallet balance as an INT
     * (floor: the published app parses it with int.tryParse, #519) and `earning_transfer_balance_usd` is the exact balance as a number with
     * two decimals. 42.90 -> 42 and 42.9. Pinned apart from ALIASED (which demands equal values) in test_the_agency_balance_pair_*.
     *
     * @var array{0: string, 1: string}
     */
    public const BALANCE_PAIR = ['salaryTransfer', 'earning_transfer_balance_usd'];

    /** @var array<string, array{0: string, 1: string}> label => [old key, new key] - nothing outside the backend reads these */
    public const RENAMED = [
        'agency_request.additional_info.salary' => ['additional_info.salary', 'additional_info.requested_earning'],
    ];

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('The alias contract needs the real MySQL schema; got ' . DB::connection()->getDriverName());
        }

        Cache::flush();
        $this->backupAppSettingsFiles(json_encode(['android_current_version' => 1]));
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->user = User::factory()->create(['phone' => '+19995550177', 'coin_balance' => 1000]);
    }

    protected function tearDown(): void
    {
        $this->restoreAppSettingsFiles();

        parent::tearDown();
    }

    /** the users column behind the owner's transfer flag: the old name before the phase-4 migration, the new one after it */
    private function transferFlagColumn(): string
    {
        return Schema::hasColumn('users', 'earnings_transfer_enabled') ? 'earnings_transfer_enabled' : 'transfer_salary'; // legacy-alias
    }

    private function agency(int $id, ?int $owner, int $type = 1): Agency
    {
        Schema::disableForeignKeyConstraints();
        DB::table('agencies')->insert([
            'id' => $id, 'name' => 'QA-ALIAS-AGENCY-' . $id, 'type' => $type, 'country_id' => 0, 'app_owner_id' => $owner, 'coins' => 100,
            'phone' => '2000' . $id, 'phone_code' => '+20', 'status' => 1, 'is_frozen' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Schema::enableForeignKeyConstraints();

        return Agency::withoutGlobalScopes()->findOrFail($id);
    }

    private function resolved($resource, ?User $actingAs = null): array
    {
        $request = Request::create('/api/x', 'GET');
        if ($actingAs) {
            Sanctum::actingAs($actingAs);
            $request->setUserResolver(fn () => $actingAs);
        }

        return json_decode(json_encode($resource->resolve($request)), true);
    }

    public function test_the_owner_block_of_the_shipping_agency_carries_both_transfer_names(): void
    {
        $owner = User::factory()->create([$this->transferFlagColumn() => 1]);
        $agency = $this->agency(973101, $owner->id, 2);

        $payload = $this->resolved(new AgencyResource($agency), $owner);

        [$old, $new] = self::BALANCE_PAIR;
        $this->assertArrayHasKey($old, $payload, 'the key the published app reads stays');
        $this->assertArrayHasKey($new, $payload, 'the exact balance rides next to it');
    }

    public function test_the_agency_balance_pair_is_an_int_floor_next_to_the_exact_number(): void
    {
        $owner = User::factory()->create();
        // a host agency's wallet (the old transfer balance of agency_earning_transfers is gone, owner 11-13)
        $agency = $this->agency(973105, $owner->id);
        DB::table('agency_wallets')->insert(['agency_id' => $agency->id, 'balance' => 42.90, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $payload = $this->resolved(new AgencyResource($agency), $owner);

        [$old, $new] = self::BALANCE_PAIR;
        $this->assertSame(42, $payload[$old], 'floor, an int: the app parses it with int.tryParse');
        $this->assertEqualsWithDelta(42.9, $payload[$new], 0.0001, 'the exact balance, a number');
        $this->assertSame($payload[$old], (int) floor($payload[$new]), 'the int is always the floor of the exact one');
    }

    public function test_a_visitor_still_gets_no_owner_block_under_either_name(): void
    {
        $owner = User::factory()->create([$this->transferFlagColumn() => 1]);
        $agency = $this->agency(973102, $owner->id, 2);

        $payload = $this->resolved(new AgencyResource($agency), $this->user);

        $this->assertArrayNotHasKey('salaryTransfer', $payload);
        $this->assertArrayNotHasKey('earning_transfer_balance_usd', $payload, 'an alias must not widen who sees the wallet block');
        $this->assertArrayNotHasKey('dollar', $payload);
    }

    public function test_the_agency_members_target_row_carries_both_earning_names(): void
    {
        $owner = User::factory()->create();
        $agency = $this->agency(973103, $owner->id);
        $host = User::factory()->create(['agency_id' => $agency->id]);

        $payload = $this->resolved(new AgencyUsersTargetResource($host), $owner);

        $this->assertAliased('agency_users_target.salary', $payload);
    }

    public function test_the_agency_history_carries_both_earning_names_for_the_owner_and_zero_for_others(): void
    {
        $owner = User::factory()->create();
        $agency = $this->agency(973104, $owner->id);
        $names = $this->earningNames();
        DB::table($names['agency_table'])->insert(['agency_id' => $agency->id, $names['earning'] => 7.5, 'cut_amount' => 0, 'month' => now()->month, 'year' => now()->year, 'is_paid' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $asOwner = $this->resolved(new HistoryAgencyResource($agency), $owner);
        $asOther = $this->resolved(new HistoryAgencyResource($agency), $this->user);

        $this->assertAliased('history_agency.salary', $asOwner);
        $this->assertEqualsWithDelta(7.5, (float) $asOwner['target_earning'], 0.0001, 'the owner sees the seeded month, under the new name too');
        $this->assertAliased('history_agency.salary', $asOther);
        $this->assertSame('0', $asOther['target_earning'], 'a non-owner still sees 0 under the new name too');
    }

    public function test_nothing_else_reads_the_directly_renamed_keys(): void
    {
        $show = $this->resolved(new ShowUserResource($this->user));
        $this->assertAliased('show_user.transfer_flag', $show);
    }

    public function test_the_agency_request_listing_renames_the_additional_info_salary(): void
    {
        $info = (new class extends Model {})->forceFill(['country' => 1, 'history_app_info' => '[]', 'salary' => 5000, 'host' => 4, 'status' => 0]);
        $agency = (new Agency())->forceFill(['id' => 1, 'name' => 'A', 'img' => '', 'phone' => '1', 'notice' => '', 'contents' => '', 'status' => 1]);
        $agency->setRelation('additionalInfo', $info);

        $payload = $this->resolved(new \Modules\AgencyApp\Transformers\AgencyRequestResource($agency));

        $this->assertRenamed('agency_request.additional_info.salary', $payload);
        $this->assertSame(5000, $payload['additional_info']['requested_earning']);
    }

    public function test_every_table_row_names_two_different_spellings(): void
    {
        foreach (self::ALIASED as $label => [$old, $new]) {
            $this->assertNotSame($old, $new, $label);
            $this->assertStringNotContainsStringIgnoringCase('sallary', $new, "{$label}: no misspelling in a new key"); // legacy-alias
            $this->assertStringNotContainsStringIgnoringCase('salary', $new, "{$label}: the new vocabulary has no `salary`");
        }
        foreach (self::RENAMED as $label => [$old, $new]) {
            $this->assertNotSame($old, $new, $label);
            $this->assertStringNotContainsStringIgnoringCase('salary', $new, $label);
        }
        $this->assertCount(15, self::ALIASED, '9 of the 11 fields the app reads (the 11th, salaryTransfer, is BALANCE_PAIR) + the 6 an older build read (agency_report and user_report left with their endpoint)');
    }
}
