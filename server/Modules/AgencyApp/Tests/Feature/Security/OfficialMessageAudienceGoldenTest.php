<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use App\Support\OfficialMessageAudiences;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Modules\CustomerService\Entities\OfficialMessageAdmin;
use Modules\CustomerService\Jobs\DeliverSendMessageJob;
use Modules\CustomerService\Support\AnnouncementDelivery;
use Modules\Family\Providers\FamilyServiceProvider;
use Tests\TestCase;

/**
 * W5 B-wave: who an official message reaches, per feature audience, recorded from the job as it was when the audiences were
 * still queried inside it (Agency / Bd / ShippingAgency / Family models). The same expectations must hold when those queries
 * live behind OfficialMessageAudiences and the features register them: this file is the before/after.
 *
 * The sender is a country manager, so every audience is cut to their country and the foreign rows below must never appear.
 */
// the job and its model are the customer_service add-on's since dc2a6ad99a (App\Jobs\OfficialMessageJob is gone; OfficialMessageJob is
// only the old queue name of DeliverSendMessageJob there)
#[\PHPUnit\Framework\Attributes\Group('needs:CustomerService')]
class OfficialMessageAudienceGoldenTest extends TestCase
{
    use DatabaseTransactions;

    private int $own;
    private int $foreign;
    private int $managerId;

    /** @var array<string,int> */
    private array $u = [];
    private int $agencyId;
    private int $familyId;
    private int $foreignFamilyId;
    private int $foreignAgencyId;

    private array $delivered = [];

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }

        $this->own = $this->country('OWN');
        $this->foreign = $this->country('FOREIGN');

        $this->managerId = ((int) DB::table('admin_users')->max('id')) + 1000;
        DB::table('admin_users')->insert([
            'id' => $this->managerId, 'email' => 'qa-omg-mgr-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA mgr',
            'type' => 'country', 'country_id' => $this->own, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (['owner', 'adm', 'mem1', 'mem2', 'plain', 'bd', 'famOwner', 'famAdmin', 'famMember', 'ship'] as $k) {
            $this->u[$k] = $this->user($this->own);
        }
        foreach (['fOwner', 'fBd', 'fFamOwner', 'fMember'] as $k) {
            $this->u[$k] = $this->user($this->foreign);
        }

        $this->agencyId = $this->agency($this->u['owner'], $this->own);
        $this->foreignAgencyId = $this->agency($this->u['fOwner'], $this->foreign);
        DB::table('users')->whereIn('id', [$this->u['owner'], $this->u['adm'], $this->u['mem1'], $this->u['mem2']])->update(['agency_id' => $this->agencyId]);
        $this->agency($this->u['ship'], $this->own, 2);
        DB::table('users')->where('id', $this->u['ship'])->update(['agency_id' => $this->agencyId]);
        DB::table('users')->where('id', $this->u['fMember'])->update(['agency_id' => $this->foreignAgencyId]);
        DB::table('agency_user_jobs')->insert(['agency_id' => $this->agencyId, 'user_id' => $this->u['adm'], 'type' => 'requestManger', 'created_at' => now(), 'updated_at' => now()]);

        DB::table('users')->whereIn('id', [$this->u['bd'], $this->u['fBd']])->update(['is_bd' => 1]);
        $this->bd($this->u['bd'], $this->own);
        $this->bd($this->u['fBd'], $this->foreign);

        $this->familyId = $this->family($this->u['famOwner'], $this->own);
        $this->foreignFamilyId = $this->family($this->u['fFamOwner'], $this->foreign);
        DB::table('family_user')->insert([
            ['user_id' => $this->u['famAdmin'], 'family_id' => $this->familyId, 'user_type' => 1, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
            ['user_id' => $this->u['famMember'], 'family_id' => $this->familyId, 'user_type' => 0, 'status' => 1, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $spy = new class($this) {
            public function __construct(private $t) {}

            // the job hands who it addressed to the add-on's delivery (it was CustomNotification::officialMsg before dc2a6ad99a)
            public function toUsers($message, $ids): void
            {
                $this->t->record(array_values(array_map('intval', (array) $ids)));
            }

            public function __call($n, $a)
            {
                return null;
            }
        };
        app()->instance(AnnouncementDelivery::class, $spy);
    }

    protected function tearDown(): void
    {
        // the providers booted once for the process: put their registrations back for the tests that follow
        OfficialMessageAudiences::flush();
        AgencyAppServiceProvider::registerOfficialMessageAudiences();
        FamilyServiceProvider::registerOfficialMessageAudiences();
        parent::tearDown();
    }

    public function record(array $ids): void
    {
        $this->delivered[] = $ids;
    }

    private function country(string $l): int
    {
        return (int) DB::table('countries')->insertGetId(['name' => 'QA-OMG-' . $l . uniqid(), 'e_name' => 'QA-' . $l, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function user(int $country): int
    {
        return (int) DB::table('users')->insertGetId(['name' => 'QA-OMG-' . uniqid(), 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function agency(int $owner, int $country, int $type = 1): int
    {
        return (int) DB::table('agencies')->insertGetId([
            'name' => 'QA-OMG-agency-' . uniqid(), 'app_owner_id' => $owner, 'type' => $type, 'country_id' => $country,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function bd(int $appUser, int $country): void
    {
        DB::table('admin_users')->insert([
            'email' => 'qa-omg-bd-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA bd', 'type' => 'bd',
            'app_id' => (string) $appUser, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function family(int $owner, int $country): int
    {
        return (int) DB::table('families')->insertGetId([
            'name' => 'QA-OMG-fam-' . uniqid(), 'user_id' => $owner, 'country_id' => $country, 'current_level_id' => 1, 'total_diamond' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** the users the job handed to officialMsg, ignoring the 0 a null app_id / user_id becomes; sorted */
    private function sendJob(array $columns, array $request): array
    {
        // the Send page's rows are the add-on's table since dc2a6ad99a (official_messages was the base's)
        $id = (int) DB::table((new OfficialMessageAdmin())->getTable())->insertGetId(array_merge([
            'title' => 'QA-OMG-' . uniqid(), 'content' => 'x', 'type' => 2, 'user_id' => 0,
            'admin_id' => $this->managerId, 'admin_type' => 'country', 'created_at' => now(), 'updated_at' => now(),
        ], $columns));
        $this->delivered = [];
        (new DeliverSendMessageJob(OfficialMessageAdmin::find($id), $request, Admin::find($this->managerId)))->handle();

        $all = array_merge(...($this->delivered ?: [[]]));
        $all = array_values(array_unique(array_filter($all, fn ($i) => $i > 0)));
        sort($all);

        return $all;
    }

    private function ids(string ...$keys): array
    {
        $ids = array_map(fn ($k) => $this->u[$k], $keys);
        sort($ids);

        return $ids;
    }

    private function single(string $feature, ?string $sub, string $title, array $ids = []): array
    {
        $cols = ['feature' => $feature, 'sub_feature' => $sub, 'member_title' => $title, 'feature_ids' => implode(',', $ids)];

        return $this->sendJob($cols, ['feature' => $feature, 'sub_feature' => $sub, 'member_title' => $title]);
    }

    private function multi(string $key): array
    {
        return $this->sendJob(['type_feature' => 'multi', 'multi_feature' => json_encode([$key])], ['member_title' => 'owner']);
    }

    public function test_the_base_audience_all_users_and_picked_users_stay_inside_the_sender_scope(): void
    {
        $inside = $this->single('users', 'all', 'owner');
        $this->assertContains($this->u['plain'], $inside);
        $this->assertNotContains($this->u['fOwner'], $inside, 'a country manager never reaches another country with "all users"');

        $this->assertSame($this->ids('plain'), $this->single('users', 'ids', 'owner', [$this->u['plain'], $this->u['fOwner']]));
        $this->assertSame([], $this->single('users', 'ids', 'owner'), 'picked users with nobody picked reaches nobody');
        $this->assertSame([], $this->single('users', 'whatever', 'owner'));
    }

    public function test_the_audiences_of_the_features_are_asked_by_key_and_a_dotted_key_cannot_reach_a_multi_entry(): void
    {
        OfficialMessageAudiences::flush();
        OfficialMessageAudiences::register('users_country', 'qa', fn () => [$this->u['plain']]);
        OfficialMessageAudiences::register('multi.vips', 'qa', fn () => [$this->u['bd']]);

        $this->assertSame($this->ids('plain'), $this->single('users_country', 'country', 'owner', [$this->own]));
        $this->assertSame($this->ids('bd'), $this->multi('vips'));
        $this->assertSame([], $this->single('multi.vips', null, 'owner'), 'the single path never answers a multi entry');
    }

    public function test_agency_owner_by_your_country_and_by_picked_ids(): void
    {
        $this->assertSame($this->ids('owner'), $this->single('agency', 'your_country', 'owner'));
        $this->assertSame($this->ids('owner'), $this->single('agency', 'ids', 'owner', [$this->agencyId, $this->foreignAgencyId]));
        $this->assertSame($this->ids('owner'), $this->single('agency', 'country', 'owner', [$this->own, $this->foreign]));
        $this->assertSame([], $this->single('agency', 'country', 'owner', [$this->foreign]));
    }

    public function test_agency_admins(): void
    {
        $this->assertSame($this->ids('adm'), $this->single('agency', 'ids', 'admin', [$this->agencyId, $this->foreignAgencyId]));
    }

    public function test_agency_members_title_keeps_its_current_answer(): void
    {
        // members are User rows and the job plucks `user_id` from them: that is null today, so nobody is addressed.
        // Recorded as is: this refactor moves the query, it does not change who is reached.
        $this->assertSame([], $this->single('agency', 'ids', 'members', [$this->agencyId]));
    }

    public function test_an_agency_sub_feature_the_entity_does_not_support_reaches_nobody(): void
    {
        $this->assertSame([], $this->single('agency', 'logout', 'owner'));
        $this->assertSame([], $this->single('agency', 'nonsense', 'owner'));
    }

    public function test_bds_and_shipping_agencies(): void
    {
        $this->assertSame($this->ids('bd'), $this->single('bds', 'your_country', 'owner'));
        $this->assertSame($this->ids('ship'), $this->single('shipping_agency', 'your_country', 'owner'));
        $this->assertSame([], $this->single('bds', 'country', 'owner', [$this->foreign]));
    }

    public function test_family_titles(): void
    {
        $ids = [$this->familyId, $this->foreignFamilyId];
        $this->assertSame($this->ids('famOwner'), $this->single('family', 'ids', 'owner', $ids));
        $this->assertSame($this->ids('famAdmin'), $this->single('family', 'ids', 'admin', $ids));
        $this->assertSame($this->ids('famMember'), $this->single('family', 'ids', 'members', $ids));
        $this->assertSame($this->ids('famOwner'), $this->single('family', 'your_country', 'owner'));
    }

    public function test_multi_feature_audiences(): void
    {
        $this->assertSame($this->ids('owner', 'adm', 'mem1', 'mem2', 'ship'), $this->multi('host_users'));
        $this->assertSame($this->ids('owner'), $this->multi('host_agencies'));
        $this->assertSame($this->ids('ship'), $this->multi('charge_agencies'));
        $this->assertSame($this->ids('famOwner'), $this->multi('families'));
        $this->assertSame($this->ids('bd'), $this->multi('bds'));
    }

    public function test_an_unknown_feature_and_an_unknown_multi_key_reach_nobody(): void
    {
        $this->assertSame([], $this->single('qa-nothing', 'all', 'owner'));
        $this->assertSame([], $this->multi('qa-nothing'));
    }

    public function test_the_job_asks_the_registry_and_hands_it_the_senders_filters(): void
    {
        $seen = [];
        OfficialMessageAudiences::register('agency', 'agencies', function (array $f) use (&$seen) {
            $seen = $f;

            return [$this->u['plain']];
        });

        $this->assertSame($this->ids('plain'), $this->single('agency', 'country', 'admin', [$this->own, $this->foreign]));
        $this->assertSame('country', $seen['sub_feature']);
        $this->assertSame([$this->own, $this->foreign], $seen['feature_ids']);
        $this->assertSame([$this->own], $seen['scope'], 'the sender scope travels with the filters');
        $this->assertSame($this->own, $seen['admin_area_id']);
        $this->assertSame('admin', $seen['member_title']);
    }

    public function test_a_feature_that_is_not_installed_addresses_nobody_and_no_message_goes_out(): void
    {
        OfficialMessageAudiences::flush();

        $this->assertSame([], $this->single('agency', 'your_country', 'owner'));
        $this->assertSame([], $this->single('bds', 'your_country', 'owner'));
        $this->assertSame([], $this->single('shipping_agency', 'your_country', 'owner'));
        $this->assertSame([], $this->single('family', 'ids', 'owner', [$this->familyId]));
        foreach (['host_users', 'host_agencies', 'charge_agencies', 'families', 'bds'] as $key) {
            $this->assertSame([], $this->multi($key), $key);
        }
        $this->assertSame([], $this->delivered === [] ? [] : array_merge(...$this->delivered), 'nothing was handed to officialMsg for a missing single-feature audience');
    }

    /** @return array<string,array{0:string,1:?string,2:string,3:list<int>}> */
    public static function singleFeatures(): array
    {
        return [
            'agency' => ['agency', 'your_country', 'owner', []],
            'family' => ['family', 'your_country', 'owner', []],
            'bds' => ['bds', 'your_country', 'owner', []],
            'shipping_agency' => ['shipping_agency', 'your_country', 'owner', []],
        ];
    }

    /**
     * @dataProvider singleFeatures
     */
    public function test_a_single_feature_message_goes_out_only_when_its_audience_is_registered(string $feature, ?string $sub, string $title, array $ids): void
    {
        // not registered: nobody is addressed AND officialMsg is not called at all (the personal copy is not re-sent either)
        OfficialMessageAudiences::flush();
        $this->assertSame([], $this->single($feature, $sub, $title, $ids));
        $this->assertSame([], $this->delivered, "{$feature}: a message went out with no audience installed");

        // registered: the audience is asked and the message goes out once with what it answered
        OfficialMessageAudiences::register($feature, 'qa', fn () => [$this->u['plain']]);
        $this->assertSame($this->ids('plain'), $this->single($feature, $sub, $title, $ids));
        $this->assertCount(1, $this->delivered, "{$feature}: the message did not go out");

        // registered but answering nobody: the message still goes out (once, to an empty list), as it does for an installed feature
        OfficialMessageAudiences::register($feature, 'qa', fn () => []);
        $this->assertSame([], $this->single($feature, $sub, $title, $ids));
        $this->assertCount(1, $this->delivered, "{$feature}: a registered, empty audience must still send the message");
    }

    public function test_the_registrations_belong_to_the_features(): void
    {
        $owners = OfficialMessageAudiences::registered();

        foreach (['agency', 'shipping_agency', 'multi.host_users', 'multi.host_agencies', 'multi.charge_agencies'] as $key) {
            $this->assertSame('agencies', $owners[$key] ?? null, $key);
        }
        foreach (['bds', 'multi.bds'] as $key) {
            $this->assertSame('bd', $owners[$key] ?? null, $key);
        }
        foreach (['family', 'multi.families'] as $key) {
            $this->assertSame('families', $owners[$key] ?? null, $key);
        }
    }

    public function test_a_key_has_one_owner_the_same_owner_replaces_and_a_bad_key_is_refused(): void
    {
        OfficialMessageAudiences::register('qa_one', 'a', fn () => [1]);
        OfficialMessageAudiences::register('qa_one', 'a', fn () => [2]);
        $this->assertSame([2], OfficialMessageAudiences::ids('qa_one', []));
        $this->assertSame([], OfficialMessageAudiences::ids('qa_missing', []));

        try {
            OfficialMessageAudiences::register('qa_one', 'b', fn () => [3]);
            $this->fail('a second owner took the key');
        } catch (\LogicException) {
            $this->assertSame([2], OfficialMessageAudiences::ids('qa_one', []));
        }

        $this->expectException(\InvalidArgumentException::class);
        OfficialMessageAudiences::register('Bad Key', 'a', fn () => []);
    }

    public function test_a_failing_audience_fails_the_job_instead_of_reaching_fewer_people(): void
    {
        OfficialMessageAudiences::register('agency', 'agencies', fn () => throw new \RuntimeException('feature broke'));

        $this->expectExceptionMessage('feature broke');
        $this->single('agency', 'your_country', 'owner');
    }

    public function test_the_scope_helper_keeps_the_fail_closed_sentinel(): void
    {
        $this->assertSame([0], OfficialMessageAudiences::withinScope([], []));
        $this->assertSame([0], OfficialMessageAudiences::withinScope([7], [8]));
        $this->assertSame([7], OfficialMessageAudiences::withinScope([7, 8], [7]));
        $this->assertSame([7, 8], OfficialMessageAudiences::withinScope([7, 8], []), 'an administrator (scope []) may pick any country');
    }
}
