<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Form;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Modules\AdminPositions\Tests\Concerns\CharacterizesPortalScreens;
use Tests\TestCase;

/**
 * #447 phase 2, before the merge: the host-agencies screen of the country portal (Portal\AgencyController) and of the region portal
 * (Region\AgencyController) - two classes on AgencyPortalTrait that differ in the scope predicate, the country an agency is saved with,
 * the BD/owner fields and the region's read-only rule. Pins, against a fixture written from them as they were at HEAD
 * (AGENCIES_SCREENS_WRITE=1 rewrites it on purpose; never in CI), what each lists (filters, sorts, flags), opens (profile tabs, create and
 * edit forms) and writes (store / update / destroy) for a manager, its sub account, a manager of another country, a country account
 * without a country, a region over one country, over two, over none, and a sub region - over agencies of two countries, of country 0 and
 * of no country, with money on them. After every write the agency's balances and the ledgers' row counts are recorded.
 */
class AgenciesScreensCharacterizationTest extends TestCase
{
    use CharacterizesPortalScreens;
    use DatabaseTransactions;

    protected const FIXTURE = __DIR__ . '/../../Fixtures/portal-screens/agencies.json';
    protected const WRITE_ENV = 'AGENCIES_SCREENS_WRITE';

    /**
     * The third country, only this class's: a country is in ONE region (owner decision F-1, the unique index of AdminPositions 1.4.0), and
     * country A is the first region's, so the region over two countries spans B and this one.
     */
    private const COUNTRY_C = 975003;

    /** the cells that tell the money rows of an agency profile apart */
    private const MARKERS = '/\b(?:\d{4}\.00|\d{4}\.\d\d|5,?000|7,?000|120\.5\d*|55\.5\d*|3,?301)\b/';

    /** @var array<string, int> */
    private array $ids = [];

    protected function cacheSeed(): array
    {
        return ['host_agency' => 1];
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // the targets and earnings tabs print the month and year the screen is opened in, and the fixture was recorded in
        // October 2026: without a frozen clock this test is green for one month a year (#657)
        \Illuminate\Support\Carbon::setTestNow('2026-10-04 12:00:00');

        $extra = array_values(array_filter(
            ['users', 'profiles', 'charges', 'gift_logs', 'user_coin_logs', 'user_target_earnings', 'agency_target_earnings', 'agency_join_requests', 'users_joined_agencies', 'charge_agencies', 'chat_messages'],
            fn ($table) => Schema::hasTable($table)
        ));
        $this->cleanWorld($extra);

        // and the profile's tabs (Karam 11-12): without them every profile case was the header alone, the tabs' bodies pinned by nothing
        $slugs = ['browse-agency', 'show-agency', 'create-agency', 'edit-agency', 'delete-agency', 'member-switch-agencies', 'charge-history-switch-agencies', 'earnings-transfer-switch-agencies', 'join-switch-agencies', 'target-switch-agencies'];
        $this->seedWorld(['country' => $slugs, 'sub_country' => ['browse-agency', 'show-agency'], 'region' => $slugs]);

        $countryRole = $this->adminRoleId('qa-ps-country');
        $regionRole = $this->adminRoleId('qa-ps-region');
        $this->accounts['country_null'] = $this->makeAccount(976041, 'country', 'country-null', null, null, $countryRole);
        $this->accounts['region_two'] = $this->makeAccount(976042, 'region', 'region-two', self::COUNTRY_B, null, $regionRole);
        $this->accounts['region_empty'] = $this->makeAccount(976043, 'region', 'region-empty', null, null, $regionRole);
        $subRegionRole = $this->adminRoleId('qa-ps-sub_region', ['name' => 'QA PS sub_region']);
        $this->permit($subRegionRole, 'browse-agency');
        $this->permit($subRegionRole, 'show-agency');
        $this->accounts['sub_region'] = $this->makeAccount(976044, 'sub_region', 'sub-region', null, 976005, $subRegionRole);

        DB::table('countries')->insert([
            'id' => self::COUNTRY_C, 'name' => 'QA-PS-COUNTRY-C', 'e_name' => 'QA-PS-COUNTRY-C', 'status' => 1, 'coins' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $two = DB::table('regions')->insertGetId(['name' => 'QA-PS-REGION-TWO', 'manager_id' => 976042, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([self::COUNTRY_B, self::COUNTRY_C] as $country) {
            DB::table('region_countries')->insert(['region_id' => $two, 'country_id' => $country, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('regions')->insert(['name' => 'QA-PS-REGION-EMPTY', 'manager_id' => 976043, 'created_at' => now(), 'updated_at' => now()]);
        \App\Models\Admin::flushAllCachedPermissions();

        // BDs: the application's one default (country 0), one of each country
        foreach (['DEFAULT' => [976701, 0, 1], 'A' => [976702, self::COUNTRY_A, 0], 'B' => [976703, self::COUNTRY_B, 0]] as $tag => [$id, $country, $default]) {
            $this->ids['BD-' . $tag] = $id;
            DB::table('admin_users')->insert([
                'id' => $id, 'email' => 'qa-ps-bd-' . strtolower($tag), 'password' => bcrypt('x'), 'name' => 'QA PS BD ' . $tag, 'type' => 'bd', 'country_id' => $country,
                'default' => $default, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // users: owners, a member, free users that can become owners, a member of another agency
        foreach ([
            'UA1' => [971601, self::COUNTRY_A, 972701, 1], 'UA2' => [971602, self::COUNTRY_A, 972701, 0], 'UA3' => [971603, self::COUNTRY_A, 0, 0], 'UA4' => [971604, self::COUNTRY_A, 0, 0],
            'UA5' => [971605, self::COUNTRY_A, 0, 0], 'UA6' => [971606, self::COUNTRY_A, 0, 0], 'UA7' => [971607, self::COUNTRY_A, 0, 0], 'UA8' => [971608, self::COUNTRY_A, 0, 0],
            'UA9' => [971609, self::COUNTRY_A, 0, 0], 'UA10' => [971617, self::COUNTRY_A, 0, 0], 'UR1' => [971614, self::COUNTRY_A, 972702, 0], 'UB1' => [971610, self::COUNTRY_B, 972710, 1], 'UB2' => [971611, self::COUNTRY_B, 0, 0], 'UB3' => [971618, self::COUNTRY_B, 0, 0], 'UB4' => [971619, self::COUNTRY_B, 0, 0],
            'UZ' => [971612, 0, 0, 0], 'UNULL' => [971613, null, 0, 0],
        ] as $tag => [$id, $country, $agency, $host]) {
            $this->ids[$tag] = $id;
            DB::table('users')->insert([
                'id' => $id, 'name' => 'QA-PS-USER-' . $tag, 'uid' => 960000000 + $id, 'country_id' => $country, 'agency_id' => $agency, 'is_host' => $host,
                'coin_balance' => $id % 1000, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // agencies: label => [id, type, country, owner user, bd, coins, created]. ZERO has country 0, which is no country row: the table's
        // foreign key refuses it, and production holds such rows from before it
        Schema::disableForeignKeyConstraints();
        $old = now()->subDays(40);
        foreach ([
            'A1' => [972701, 1, self::COUNTRY_A, 971601, 976702, 5000, now()], 'A2' => [972702, 1, self::COUNTRY_A, null, 976701, 0, $old], 'A-UPD' => [972703, 1, self::COUNTRY_A, null, 976702, 150, $old],
            'A-FORGE' => [972704, 1, self::COUNTRY_A, null, 976702, 250, $old], 'A-NOEDIT' => [972705, 1, self::COUNTRY_A, null, 976702, 350, $old], 'A-OWN2' => [972706, 1, self::COUNTRY_A, null, 976702, 450, $old],
            'A-DEL' => [972707, 1, self::COUNTRY_A, null, 976702, 550, $old], 'A-DEL2' => [972708, 1, self::COUNTRY_A, null, 976702, 650, $old],
            'B1' => [972710, 1, self::COUNTRY_B, 971610, 976703, 7000, now()], 'B-UPD' => [972711, 1, self::COUNTRY_B, null, 976703, 850, $old], 'ZERO' => [972712, 1, 0, null, 976701, 950, $old],
            'NULLC' => [972713, 1, null, null, 976701, 1050, $old], 'C1' => [972714, 1, self::COUNTRY_C, null, 976701, 1100, $old], 'S-A' => [972720, 2, self::COUNTRY_A, null, null, 1150, $old], 'S-B' => [972721, 2, self::COUNTRY_B, null, null, 1250, $old],
        ] as $label => [$id, $type, $country, $owner, $bd, $coins, $created]) {
            $this->ids[$label] = $id;
            DB::table('agencies')->insert([
                'id' => $id, 'name' => 'QA-PS-AGENCY-' . $label, 'type' => $type, 'country_id' => $country, 'app_owner_id' => $owner, 'bd_id' => $bd ?? 0, 'coins' => $coins, 'phone' => '1000' . $id, 'phone_code' => '+20',
                'status' => 1, 'is_frozen' => 0, 'old_usd' => 10, 'target_usd' => 20, 'target_token_usd' => 30, 'created_at' => $created, 'updated_at' => $created,
            ]);
        }

        Schema::enableForeignKeyConstraints();

        // the money a profile shows: charges the agency made and received, its salaries, the gifts of its members, requests, a rate
        $charge = fn (int $id, int $charger, string $chargerType, int $user, string $userType, string $amount) => DB::table('charges')->insert([
            'id' => $id, 'charger_id' => $charger, 'charger_type' => $chargerType, 'user_id' => $user, 'user_type' => $userType, 'amount' => $amount, 'amount_type' => 1,
            'usd' => $amount / 100, 'created_at' => '2026-09-01 10:00:00', 'updated_at' => '2026-09-01 10:00:00',
        ]);
        $charge(978601, 972701, 'agency', 971602, 'user', '4401.00');
        $charge(978602, 972701, 'agency', 972702, 'agency', '4402.00');
        $charge(978603, 976002, 'country', 972701, 'agency', '4403.00');
        $charge(978604, 972720, 'agency', 971603, 'user', '4404.00');
        $charge(978605, 976004, 'country', 972720, 'agency', '4405.00');
        $charge(978606, 972710, 'agency', 971611, 'user', '4406.00');
        DB::table('agency_target_earnings')->insert(['id' => 979101, 'agency_id' => 972701, 'earning_usd' => '55.5000', 'cut_amount' => '5.2500', 'month' => (int) now()->month, 'year' => (int) now()->year, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_target_earnings')->insert(['id' => 979102, 'user_id' => 971601, 'earning_usd' => '10.0000', 'agency_earning_usd' => '120.5000', 'month' => (int) now()->month, 'year' => (int) now()->year, 'user_agency_id' => 972701, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('gift_logs')->insert(['id' => 979103, 'giftId' => 1, 'giftName' => 'QA-PS-GIFT', 'roomowner_id' => 971602, 'giftNum' => 1, 'giftPrice' => '3301', 'sender_id' => 971602, 'receiver_id' => 971601, 'agency_id' => 972701, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('agency_join_requests')->insert([['id' => 979104, 'user_id' => 971603, 'agency_id' => 972701, 'status' => 0, 'created_at' => now(), 'updated_at' => now()], ['id' => 979105, 'user_id' => 971604, 'agency_id' => 972710, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]]);
    }

    /** the agency's own columns a write must or must not change: identity, tenancy, owner and every balance */
    private function row(string $label): ?array
    {
        $row = DB::table('agencies')->where('id', $this->ids[$label])->first([
            'name', 'type', 'country_id', 'app_owner_id', 'bd_id', 'phone', 'phone_code', 'status', 'is_frozen', 'coins', 'old_usd', 'target_usd', 'target_token_usd', 'monthly_activity', 'created_by', 'deleted_at',
        ]);

        return $row ? json_decode(json_encode($row), true) : null;
    }

    private function created(string $tag): ?array
    {
        $row = DB::table('agencies')->where('name', 'QA-PS-AGENCY-' . $tag)->first(['name', 'type', 'country_id', 'app_owner_id', 'bd_id', 'phone', 'phone_code', 'status', 'is_frozen', 'coins', 'old_usd', 'target_usd', 'target_token_usd', 'monthly_activity', 'deleted_at']);

        return $row ? json_decode(json_encode($row), true) : null;
    }

    /** the users a write may re-home: their agency seat */
    private function seats(array $tags): array
    {
        $out = [];
        foreach ($tags as $tag) {
            $row = DB::table('users')->where('id', $this->ids[$tag])->first(['agency_id', 'is_host', 'coin_balance']);
            $out[$tag] = $row ? json_decode(json_encode($row), true) : null;
            // an agency a write created has an auto-increment id, which survives the rollback: say "created", not the number
            if ($row && (int) $row->agency_id !== 0 && ! in_array((int) $row->agency_id, $this->ids, true)) {
                $out[$tag]['agency_id'] = 'created';
            }
        }

        return $out;
    }

    private function ledger(): array
    {
        $out = [];
        foreach (['agencies', 'charges', 'agency_target_earnings', 'user_target_earnings', 'users_joined_agencies', 'user_coin_logs', 'gift_logs', 'agency_join_requests', 'charge_agencies', 'users'] as $table) {
            $out[$table] = Schema::hasTable($table) ? DB::table($table)->count() : null;
        }
        $out['agencies_not_deleted'] = DB::table('agencies')->whereNull('deleted_at')->count();
        $out['sum_agency_coins'] = (int) DB::table('agencies')->sum('coins');
        $out['sum_user_di'] = (int) DB::table('users')->sum('coin_balance');

        return $out;
    }

    /** an error page echoes the request it refused and a stack: only the status is the behaviour */
    private function read($response, ?string $markers = null): array
    {
        $page = $this->page($response, $markers);
        if ($page['status'] >= 500) {
            return ['status' => $page['status'], 'exception_panel' => $page['exception_panel']];
        }

        return $page;
    }

    private function wrote($response, ?array $row, array $seats = [], bool $lean = false): array
    {
        $page = $this->read($response);
        if ($lean) {
            $page = array_intersect_key($page, array_flip(['status', 'location', 'validation']));
        }

        return $page + ['row' => $row, 'seats' => $seats, 'ledger' => $this->ledger()];
    }

    private function lite(array $page): array
    {
        $page['text_md5'] = ($page['text'] ?? null) === null ? null : md5($page['text']);
        $page['text_length'] = ($page['text'] ?? null) === null ? null : mb_strlen($page['text']);
        unset($page['text']);

        return $page;
    }

    /** a list sorted by a column most rows tie on has no defined order among the ties: pin the rows that differ, and the rest as a set */
    private function tied(array $page, array $distinct): array
    {
        $names = $page['names_in_order'];
        $page['names_in_order'] = array_values(array_filter($names, fn ($name) => in_array($name, $distinct, true)));
        $page['tied_rows_as_a_set'] = array_values(array_diff($names, $distinct));
        sort($page['tied_rows_as_a_set']);
        unset($page['text']);

        return $page;
    }

    /** the name of the uid "where" filter input: an md5 of file, lines and label, so read from the page, never typed */
    private function filterParam(string $prefix, string $kind): array
    {
        $html = (string) $this->as($kind)->get($prefix)->getContent();
        preg_match_all('/name="([0-9a-f]{32})"/', $html, $found);
        $names = array_values(array_unique($found[1]));

        return ['name' => $names[0] ?? 'missing', 'count' => count($names)];
    }

    private function controllerOf(string $uri): string
    {
        foreach ($this->app['router']->getRoutes()->get('GET') as $route) {
            if ($route->uri() === $uri) {
                return $route->getControllerClass();
            }
        }

        $this->fail("no GET route {$uri}");
    }

    private function destroyDirect(string $controller, string $kind, string $ids): array
    {
        $this->as($kind);
        $request = Request::create('/x/agencies/' . $ids, 'DELETE');
        $route = collect($this->app['router']->getRoutes()->get('GET'))->first(fn ($candidate) => $candidate->getControllerClass() === $controller && $candidate->getActionMethod() === 'index');
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);

        try {
            $response = app($controller)->destroy($ids);
            $body = method_exists($response, 'getContent') ? json_decode($response->getContent(), true) : null;

            return ['status' => method_exists($response, 'getStatusCode') ? $response->getStatusCode() : 200, 'body' => $body];
        } catch (HttpException $e) {
            return ['status' => $e->getStatusCode(), 'body' => $e->getMessage()];
        } catch (\Throwable $e) {
            return ['thrown' => get_class($e), 'body' => $e->getMessage()];
        }
    }

    /** a form on the model, bound to a store/update route the way the framework would hand it to saving() */
    private function formFor(string $kind, string $mode, array $posted, array $stored = []): Form
    {
        $this->as($kind);
        $request = Request::create('/portal/x', $mode === 'create' ? 'POST' : 'PUT', $posted);
        $route = (new \Illuminate\Routing\Route($mode === 'create' ? 'POST' : 'PUT', '/portal/x', []))->name($mode === 'create' ? 'portal.store' : 'portal.update');
        $route->bind($request);
        $request->setRouteResolver(fn () => $route);
        $this->app->instance('request', $request);

        $form = new Form(new Agency());
        if ($stored !== []) {
            $form->model()->forceFill($stored)->syncOriginal();
        }
        foreach ($posted as $key => $value) {
            $form->input($key, $value);
        }

        return $form;
    }

    /** what a hook of the controller decides for a form: the country it stamps, or the refusal */
    private function hook(string $controller, string $method, Form $form): array
    {
        $instance = app($controller);
        $reflection = new \ReflectionMethod($instance, $method);

        try {
            $reflection->invoke($instance, $form);

            return ['model_country_id' => $form->model()->country_id, 'input_country_id' => $form->input('country_id')];
        } catch (HttpException $e) {
            return ['status' => $e->getStatusCode(), 'message' => $e->getMessage()];
        } catch (\Illuminate\Validation\ValidationException $e) {
            return ['validation' => $e->errors()];
        } catch (\Throwable $e) {
            return ['thrown' => get_class($e), 'message' => $e->getMessage()];
        }
    }

    /** @return array<string, mixed> */
    /**
     * The parts a run may be cut into (AGENCIES_SCREENS_PART): one per account's reads, the profile tabs and forms ('pages'), and the writes
     * ('writes', one part: each write sees the rows the previous ones left). A whole portal is several minutes of requests on a loaded
     * machine, over the 3 minutes a run may take; the parts are written and compared one at a time, in this order, into the same flat
     * fixture. No part named: the whole portal, as before.
     *
     * @return list<string>
     */
    private static function parts(string $portal): array
    {
        return $portal === 'country'
            ? ['country_a', 'sub_country_a', 'country_b', 'country_null', 'pages', 'writes']
            : ['region', 'region_two', 'region_empty', 'sub_region', 'pages', 'writes'];
    }

    private function portal(string $portal, ?string $part = null): array
    {
        $in = fn (string $p): bool => $part === null || $part === $p;
        $out = [];
        $prefix = '/' . $portal . '/agencies';
        $profile = $portal === 'country' ? '/country/agencies/profile/' : '/region/profile-agency/';
        $kinds = $portal === 'country'
            ? ['country_a', 'sub_country_a', 'country_b', 'country_null']
            : ['region', 'region_two', 'region_empty', 'sub_region'];
        $manager = $portal === 'country' ? 'country_a' : 'region';
        $second = $portal === 'country' ? 'country_b' : 'region_two';
        $editors = $portal === 'country' ? ['country_a', 'country_b', 'country_null'] : ['region', 'region_two', 'region_empty'];

        $param = $this->filterParam($prefix, $manager);
        if ($in($manager)) {
            $out['filter_param'] = ['count' => $param['count'], 'is_md5' => (bool) preg_match('/^[0-9a-f]{32}$/', $param['name'])];
        }

        foreach ($kinds as $kind) {
            if (! $in($kind)) {
                continue;
            }
            $k = $kind . '_';
            $out[$k . 'index'] = $this->read($this->as($kind)->get($prefix), '/\b(?:5,?000|7,?000|\d{2,4})\b/');
            $out[$k . 'filter_id'] = $this->lite($this->read($this->as($kind)->get($prefix . '?id=' . $this->ids['A1'])));
            $out[$k . 'filter_id_foreign'] = $this->lite($this->read($this->as($kind)->get($prefix . '?id=' . $this->ids['B1'])));
            $out[$k . 'filter_owner_uid'] = $this->lite($this->read($this->as($kind)->get($prefix . '?' . $param['name'] . '=' . (960000000 + $this->ids['UA1']))));
            $out[$k . 'filter_owner_uid_foreign'] = $this->lite($this->read($this->as($kind)->get($prefix . '?' . $param['name'] . '=' . (960000000 + $this->ids['UB1']))));
            $out[$k . 'sorted_name_asc'] = $this->lite($this->read($this->as($kind)->get($prefix . '?_sort[column]=name&_sort[type]=asc')));
            $out[$k . 'sorted_name_desc'] = $this->lite($this->read($this->as($kind)->get($prefix . '?_sort[column]=name&_sort[type]=desc')));
            $out[$k . 'sorted_owner_asc'] = $this->tied($this->read($this->as($kind)->get($prefix . '?_sort[column]=owner.name&_sort[type]=asc')), ['QA-PS-USER-UA1', 'QA-PS-USER-UB1']);
            $out[$k . 'sorted_phone_desc'] = $this->lite($this->read($this->as($kind)->get($prefix . '?_sort[column]=phone&_sort[type]=desc')));
            if (! in_array($kind, ['country_null', 'region_empty', 'country_b'], true)) {
                // a page past the last one redirects and exits inside the grid: only a list that has a second page. The region over two
                // countries lists three agencies: two a page, so its page 2 is a real one (with three a page it was an error page whose
                // trace named the machine's path, Hind 11-22)
                $out[$k . ($kind === 'region_two' ? 'page_2_of_2' : 'page_2_of_3')] = $this->lite($this->read($this->as($kind)->get($prefix . '?per_page=' . ($kind === 'region_two' ? 2 : 3) . '&page=2')));
            }
            foreach (['created=today', 'created=month', 'active=1', 'pending=1', 'active=1&created=month'] as $flag) {
                $out[$k . 'flag_' . str_replace(['=', '&'], ['_', '_'], $flag)] = $this->lite($this->read($this->as($kind)->get($prefix . '?' . $flag)));
            }

            foreach (['A1', 'B1', 'ZERO', 'NULLC', 'S-A', 'S-B'] as $label) {
                $out[$k . 'profile_' . $label] = $this->read($this->as($kind)->get($profile . $this->ids[$label]), self::MARKERS);
                $out[$k . 'show_' . $label] = $this->lite($this->read($this->as($kind)->get($prefix . '/' . $this->ids[$label]), self::MARKERS));
            }
            $out[$k . 'profile_missing'] = $this->read($this->as($kind)->get($profile . '979999'));
        }
        if (! $in('pages') && ! $in('writes')) {
            return $out;
        }
        if ($in('pages')) {
        // the tabs of a profile and their filters, for the manager and a second account
        $tabs = [
            'tab_members' => 'tab=members', 'tab_charges' => 'tab=charges', 'tab_earnings' => 'tab=earnings', 'tab_salary_legacy' => 'tab=salary', 'tab_requests' => 'tab=requests', 'tab_targets' => 'tab=targets',
            'tab_targets_month' => 'tab=targets&month=8&year=2026', 'tab_unknown' => 'tab=zzz', 'tab_members_page_2' => 'tab=members&members_page=2',
        ];
        foreach ($tabs as $case => $query) {
            foreach ([$manager, $second] as $kind) {
                $target = in_array($kind, ['country_b'], true) ? 'B1' : 'A1';
                $out[$kind . '_' . $case] = $this->lite($this->read($this->as($kind)->get($profile . $this->ids[$target] . '?' . $query), self::MARKERS));
            }
        }
        // a shipping agency opened through the host-agency screen: its own profile, with its own tabs and filters
        foreach (['tab=charges', 'tab=resived', 'tab=charges&filter_by=user', 'tab=charges&filter_by=agency&filter_id=972702', 'tab=resived&sender_type=country', 'tab=resived&sender_id=976004'] as $query) {
            $out[$manager . '_shipping_' . preg_replace('/[^a-z0-9]+/i', '_', $query)] = $this->lite($this->read($this->as($manager)->get($profile . $this->ids['S-A'] . '?' . $query), self::MARKERS));
        }

        // the forms: the create page and the edit page of an own, a foreign, a country-0 and a missing agency - as accounts that hold the slugs
        foreach ($editors as $kind) {
            $k = $kind . '_';
            $out[$k . 'create'] = $this->read($this->as($kind)->get($prefix . '/create'));
            foreach (['A-UPD', 'B-UPD', 'ZERO', 'NULLC', 'S-A'] as $label) {
                $out[$k . 'edit_' . $label] = $this->read($this->as($kind)->get($prefix . '/' . $this->ids[$label] . '/edit'));
            }
            $out[$k . 'edit_missing'] = $this->read($this->as($kind)->get($prefix . '/979999/edit'));
        }
        }
        if (! $in('writes')) {
            return $out;
        }

        // a write that goes back answers with the page it came from: say which, so the redirect is the screen's and not the previous request's
        $w = fn (string $kind) => $this->as($kind)->from(url($prefix));
        $data = fn (string $tag, array $more = []) => array_merge([
            'name' => 'QA-PS-AGENCY-' . $tag, 'bd_id' => $this->ids['BD-A'], 'app_owner_id' => $this->ids['UA3'], 'phone' => '1011' . crc32($tag) % 100000, 'phone_code' => '+20', 'status' => 1,
        ], $more);

        $out['update_own'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-UPD'], $data('RENAMED')), $this->row('A-UPD'), $this->seats(['UA3']));
        $out['update_name_only'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-UPD'], ['name' => 'QA-PS-AGENCY-RENAMED-2']), $this->row('A-UPD'), $this->seats(['UA3']));
        // the same forged columns WITHOUT a forged country, sent first: the refusal of a foreign country in the next case stops that request
        // before the save, so this is the case that pins "an update ignores balances, flags, type and ownership columns it has no field for"
        $out['update_money_forged_same_country'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-FORGE'], $data('FORGED', [
            'app_owner_id' => '', 'coins' => 999991, 'old_usd' => 99992, 'target_usd' => 99993, 'target_token_usd' => 99994, 'monthly_activity' => 99995, 'is_frozen' => 1, 'type' => 2,
            'created_by' => 1, 'deleted_at' => '2020-01-01 00:00:00',
        ])), $this->row('A-FORGE'));
        $out['update_money_forged'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-FORGE'], $data('FORGED', [
            'app_owner_id' => '', 'coins' => 999991, 'old_usd' => 99992, 'target_usd' => 99993, 'target_token_usd' => 99994, 'monthly_activity' => 99995, 'is_frozen' => 1, 'type' => 2,
            'country_id' => self::COUNTRY_B, 'created_by' => 1, 'deleted_at' => '2020-01-01 00:00:00',
        ])), $this->row('A-FORGE'));
        $out['update_country_forged_only'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('COUNTRYFORGED', ['app_owner_id' => '', 'country_id' => self::COUNTRY_B])), $this->row('A-OWN2'));
        $out['update_foreign'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['B-UPD'], $data('STOLEN', ['coins' => 888881])), $this->row('B-UPD'));
        $out['update_country_zero'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['ZERO'], $data('ZEROED')), $this->row('ZERO'));
        $out['update_country_null'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['NULLC'], $data('NULLED')), $this->row('NULLC'));
        $out['update_missing'] = $this->wrote($w($manager)->put($prefix . '/979999', $data('GHOST')), null);
        $out['update_owner_already_owns_another'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('OWNTAKEN', ['app_owner_id' => $this->ids['UA1']])), $this->row('A-OWN2'));
        $out['update_owner_is_a_member_elsewhere'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('MEMBER', ['app_owner_id' => $this->ids['UR1']])), $this->row('A-OWN2'), $this->seats(['UR1']));
        $out['update_owner_of_another_country'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('FOREIGNOWNER', ['app_owner_id' => $this->ids['UB2']])), $this->row('A-OWN2'), $this->seats(['UB2']));
        $out['update_owner_missing_user'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('GHOSTOWNER', ['app_owner_id' => 979999])), $this->row('A-OWN2'));
        $out['update_owner_not_a_number'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('TEXTOWNER', ['app_owner_id' => 'abc'])), $this->row('A-OWN2'));
        $out['update_bd_of_another_country'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('BDB', ['app_owner_id' => '', 'bd_id' => $this->ids['BD-B']])), $this->row('A-OWN2'));
        $out['update_bd_missing'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('BDGHOST', ['app_owner_id' => '', 'bd_id' => 979999])), $this->row('A-OWN2'));
        $out['update_bd_cleared'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-OWN2'], $data('BDCLEARED', ['app_owner_id' => '', 'bd_id' => ''])), $this->row('A-OWN2'));
        $out['update_owner_cleared'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-UPD'], $data('NOOWNER', ['app_owner_id' => ''])), $this->row('A-UPD'), $this->seats(['UA3']));
        $out['update_invalid'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['A-NOEDIT'], ['name' => '', 'bd_id' => 'x']), $this->row('A-NOEDIT'));
        $out['update_by_account_without_edit'] = $this->wrote($w($portal === 'country' ? 'sub_country_a' : 'sub_region')->put($prefix . '/' . $this->ids['A-NOEDIT'], $data('BYSUB', ['coins' => 777771])), $this->row('A-NOEDIT'));
        $out['update_by_other_tenant'] = $this->wrote($w($portal === 'country' ? 'country_b' : 'region_empty')->put($prefix . '/' . $this->ids['A-NOEDIT'], $data('OTHER')), $this->row('A-NOEDIT'));
        $out['update_by_second_account'] = $this->wrote($w($portal === 'country' ? 'country_null' : 'region_two')->put($prefix . '/' . $this->ids['A-NOEDIT'], $data('SECOND', ['app_owner_id' => ''])), $this->row('A-NOEDIT'));
        $out['update_a_shipping_agency_through_this_screen'] = $this->wrote($w($manager)->put($prefix . '/' . $this->ids['S-A'], $data('SHIPPED', ['app_owner_id' => ''])), $this->row('S-A'));

        $store = fn (string $kind, string $tag, array $more = []) => $w($kind)->post($prefix, $data($tag, $more));
        $out['store_own'] = $this->wrote($store($manager, 'NEW1', ['app_owner_id' => $this->ids['UA5']]), $this->created('NEW1'), $this->seats(['UA5']));
        $out['store_country_forged'] = $this->wrote($store($manager, 'NEW2', ['app_owner_id' => $this->ids['UA6'], 'country_id' => self::COUNTRY_B]), $this->created('NEW2'), $this->seats(['UA6']));
        $out['store_money_forged'] = $this->wrote($store($manager, 'NEW3', ['app_owner_id' => $this->ids['UA10'], 'coins' => 555551, 'old_usd' => 55552, 'target_usd' => 55553, 'is_frozen' => 1, 'type' => 2]), $this->created('NEW3'), $this->seats(['UA10']));
        $out['store_default_bd'] = $this->wrote($w($manager)->post($prefix, ['name' => 'QA-PS-AGENCY-NEW4', 'app_owner_id' => $this->ids['UA7']]), $this->created('NEW4'), $this->seats(['UA7']));
        $out['store_owner_missing'] = $this->wrote($w($manager)->post($prefix, ['name' => 'QA-PS-AGENCY-NEW5', 'bd_id' => $this->ids['BD-A']]), $this->created('NEW5'));
        $out['store_name_missing'] = $this->wrote($w($manager)->post($prefix, ['app_owner_id' => $this->ids['UA8'], 'bd_id' => $this->ids['BD-A']]), null, $this->seats(['UA8']));
        $out['store_owner_taken'] = $this->wrote($store($manager, 'NEW6', ['app_owner_id' => $this->ids['UA1']]), $this->created('NEW6'));
        $out['store_owner_of_another_country'] = $this->wrote($store($manager, 'NEW7', ['app_owner_id' => $this->ids['UB3']]), $this->created('NEW7'), $this->seats(['UB3']));
        $out['store_bd_of_another_country'] = $this->wrote($store($manager, 'NEW8', ['app_owner_id' => $this->ids['UA9'], 'bd_id' => $this->ids['BD-B']]), $this->created('NEW8'), $this->seats(['UA9']));
        $out['store_by_account_without_create'] = $this->wrote($store($portal === 'country' ? 'sub_country_a' : 'sub_region', 'NEW9'), $this->created('NEW9'));
        $out['store_by_second_account'] = $this->wrote($store($second, 'NEW10', ['app_owner_id' => $this->ids['UB4'], 'bd_id' => $this->ids['BD-B']]), $this->created('NEW10'), $this->seats(['UB4']));
        $out['store_by_country_less_account'] = $this->wrote($store($portal === 'country' ? 'country_null' : 'region_empty', 'NEW11', ['app_owner_id' => $this->ids['UNULL']]), $this->created('NEW11'), $this->seats(['UNULL']));

        $out['delete_route_single'] = $this->wrote($w($manager)->delete($prefix . '/' . $this->ids['A-DEL']), $this->row('A-DEL'), [], true);
        $out['delete_route_batch'] = $this->wrote($w($manager)->delete($prefix . '/' . $this->ids['A-DEL'] . ',' . $this->ids['A-DEL2']), $this->row('A-DEL'), [], true);
        $controller = $this->controllerOf(ltrim($prefix, '/'));
        $gone = fn (string $label) => DB::table('agencies')->where('id', $this->ids[$label])->whereNull('deleted_at')->doesntExist();
        $out['destroy_foreign'] = $this->destroyDirect($controller, $manager, (string) $this->ids['B-UPD']) + ['gone' => $gone('B-UPD')];
        $out['destroy_country_zero'] = $this->destroyDirect($controller, $manager, (string) $this->ids['ZERO']) + ['gone' => $gone('ZERO')];
        $out['destroy_batch_with_foreign'] = $this->destroyDirect($controller, $manager, $this->ids['A-DEL'] . ',' . $this->ids['B-UPD']) + ['own_gone' => $gone('A-DEL'), 'foreign_gone' => $gone('B-UPD')];
        $out['destroy_batch_malformed'] = $this->destroyDirect($controller, $manager, $this->ids['A-DEL'] . ',05') + ['own_gone' => $gone('A-DEL')];
        $out['destroy_missing'] = $this->destroyDirect($controller, $manager, '979999');
        $out['destroy_by_other_tenant'] = $this->destroyDirect($controller, $portal === 'country' ? 'country_b' : 'region_empty', (string) $this->ids['A-DEL']) + ['own_gone' => $gone('A-DEL')];
        $out['destroy_own'] = $this->destroyDirect($controller, $manager, (string) $this->ids['A-DEL']) + ['gone' => $gone('A-DEL'), 'ledger' => $this->ledger()];
        $out['destroy_own_batch'] = $this->destroyDirect($controller, $manager, $this->ids['A-DEL2'] . ',' . $this->ids['A-NOEDIT']) + ['gone_1' => $gone('A-DEL2'), 'gone_2' => $gone('A-NOEDIT'), 'ledger' => $this->ledger()];

        // the country an agency is saved with: decided in a hook that runs inside saving(), so it is called on a real form. The region
        // refuses every write before it gets there, so for the region this is the only way its rule is reachable at all.
        $hook = 'assignAgencyCountryOnSave';
        $cases = $portal === 'country'
            ? [
                'no_value' => [[], ['country_id' => self::COUNTRY_A]],
                'own' => [['country_id' => (string) self::COUNTRY_A], ['country_id' => self::COUNTRY_A]],
                'other' => [['country_id' => self::COUNTRY_B], ['country_id' => self::COUNTRY_A]],
                'zero' => [['country_id' => '0'], ['country_id' => self::COUNTRY_A]],
                'empty' => [['country_id' => ''], ['country_id' => self::COUNTRY_A]],
                'trailing_text' => [['country_id' => self::COUNTRY_A . 'abc'], ['country_id' => self::COUNTRY_A]],
                'array' => [['country_id' => [self::COUNTRY_A]], ['country_id' => self::COUNTRY_A]],
            ]
            : [
                'bd_in_region' => [['bd_id' => $this->ids['BD-A']], []],
                'bd_in_second_country' => [['bd_id' => $this->ids['BD-B']], []],
                'bd_out_owner_in' => [['bd_id' => $this->ids['BD-B'], 'app_owner_id' => $this->ids['UA3']], []],
                'default_bd_owner_in_second' => [['bd_id' => $this->ids['BD-DEFAULT'], 'app_owner_id' => $this->ids['UB2']], []],
                'default_bd_owner_in_first' => [['bd_id' => $this->ids['BD-DEFAULT'], 'app_owner_id' => $this->ids['UA3']], []],
                'default_bd_owner_nowhere_new' => [['bd_id' => $this->ids['BD-DEFAULT'], 'app_owner_id' => $this->ids['UZ']], []],
                'default_bd_owner_nowhere_stored_country' => [['bd_id' => $this->ids['BD-DEFAULT'], 'app_owner_id' => $this->ids['UZ']], ['country_id' => self::COUNTRY_A]],
                'bd_missing' => [['bd_id' => 979999], []],
            ];
        foreach ($editors as $kind) {
            foreach ($cases as $case => [$posted, $stored]) {
                $out['hook_' . $kind . '_' . $case] = $this->hook($controller, $hook, $this->formFor($kind, $stored === [] ? 'create' : 'edit', $posted, $stored));
            }
        }
        $out['hook_admin_account'] = $this->hook($controller, $hook, $this->formFor('admin', 'create', []));

        $out['admin_on_this_portal'] = $this->lite($this->read($this->as('admin')->get($prefix)));
        $out['other_portal_account_on_this_portal'] = $this->lite($this->read($this->as($portal === 'country' ? 'region' : 'country_a')->get($prefix)));
        $out['final_ledger'] = $this->ledger();

        return $out;
    }

    public static function portals(): array
    {
        return ['country' => ['country'], 'region' => ['region']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_the_screen_lists_shows_and_writes_as_it_did(string $portal): void
    {
        $part = getenv('AGENCIES_SCREENS_PART') ?: null;
        if ($part === null) {
            $this->compareOrWrite($this->portal($portal), $portal);

            return;
        }
        $this->assertContains($part, self::parts($portal), "AGENCIES_SCREENS_PART names no part of {$portal}");
        $observed = $this->portal($portal, $part);
        $this->assertNotSame([], $observed, "{$portal}: part {$part} observed nothing");
        $fixture = is_file(static::FIXTURE) ? (json_decode((string) file_get_contents(static::FIXTURE), true) ?: []) : [];

        if (getenv(static::WRITE_ENV) === '1') {
            $this->assertEmpty(getenv('CI'), static::WRITE_ENV . ' must not be set in CI');
            // the first part starts the portal afresh, so a case the screen no longer has does not linger; the next parts append in order,
            // and a part written again replaces its own cases where they stand
            $fixture[$portal] = array_replace($part === self::parts($portal)[0] ? [] : ($fixture[$portal] ?? []), $observed);
            file_put_contents(static::FIXTURE, json_encode($fixture, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . "\n");

            return;
        }
        foreach ($observed as $case => $value) {
            $this->assertSame($fixture[$portal][$case] ?? null, $value, "{$portal}: {$case}");
        }
    }

    /**
     * The row-action closure of the grid runs once per listed agency, bound by Encore to its own displayer: anything it reads off `$this`
     * is not the screen. The first merged version asked `$this->agencyPortalIsReadOnly()` in there and every portal that lists an agency
     * answered 500 (undefined method on DropdownActions) while the fixture above, which records a 5xx as a status, stayed green for the
     * pages it compared. A list that HAS rows must open, for a manager who may use the row actions, in every portal.
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    public function test_a_list_with_rows_opens_for_a_manager_who_may_use_the_row_actions(string $portal): void
    {
        $kind = $portal === 'country' ? 'country_a' : 'region';
        $role = $this->adminRoleId('qa-ps-' . ($portal === 'country' ? 'country' : 'region'));
        $this->permit($role, '*');
        \App\Models\Admin::flushAllCachedPermissions();

        $response = $this->as($kind)->get('/' . $portal . '/agencies');

        $this->assertSame(200, $response->getStatusCode(), "{$portal}: the agencies list answered {$response->getStatusCode()} for a manager with rows to show");
        $this->assertStringContainsString('QA-PS-AGENCY-A1', $response->getContent(), "{$portal}: the list must show an agency for this to mean anything");
    }

    public function test_the_fixture_is_not_vacuous(): void
    {
        $this->assertFixtureIsNotVacuous([
            'country' => ['country_a_index', 'country_a_profile_A1', 'country_a_create', 'country_a_edit_A-UPD', 'sub_country_a_index', 'country_b_index', 'country_null_index'],
            'region' => ['region_index', 'region_profile_A1', 'region_two_index', 'region_two_profile_B1', 'region_empty_index', 'sub_region_index'],
        ]);

        $f = json_decode((string) file_get_contents(static::FIXTURE), true);
        $agencies = fn (array $page) => array_values(array_filter($page['names_in_order'], fn ($name) => str_starts_with($name, 'QA-PS-AGENCY-')));

        $this->assertContains('QA-PS-AGENCY-A1', $agencies($f['country']['country_a_index']));
        $this->assertNotContains('QA-PS-AGENCY-B1', $agencies($f['country']['country_a_index']), 'a country never lists another country\'s agencies');
        $this->assertNotContains('QA-PS-AGENCY-ZERO', $agencies($f['country']['country_a_index']), 'nor the agencies of country 0');
        $this->assertSame([], $agencies($f['country']['country_null_index']), 'a country account without a country reaches nobody');
        $this->assertSame([], $agencies($f['region']['region_empty_index']), 'a region with no country reaches nobody');
        $this->assertContains('QA-PS-AGENCY-B1', $agencies($f['region']['region_two_index']), 'a region lists the agencies of every country it spans');
        $this->assertContains('QA-PS-AGENCY-C1', $agencies($f['region']['region_two_index']), 'both of them');
        $this->assertNotContains('QA-PS-AGENCY-A1', $agencies($f['region']['region_two_index']), 'and not a country of another region');
        $this->assertNotContains('QA-PS-AGENCY-C1', $agencies($f['region']['region_index']));
        $this->assertNotContains('QA-PS-AGENCY-B1', $agencies($f['region']['region_index']));
        $this->assertSame(404, $f['country']['country_a_profile_B1']['status'], 'an agency out of scope is not found (it was a 500 page: #508 defect 1)');
        $this->assertSame(404, $f['country']['update_foreign']['status']);
        $this->assertSame(850, $f['country']['update_foreign']['row']['coins'], 'a refused update leaves the balance alone');
        $forged = $f['country']['update_money_forged_same_country'];
        $this->assertSame(302, $forged['status'], 'the forged update is a real, saved update (no country in it to refuse)');
        $this->assertSame([250, 0, 0, null], [$forged['row']['coins'], $forged['row']['is_frozen'], $forged['row']['deleted_at'] === null ? 0 : 1, $forged['row']['app_owner_id']], 'and it moved no balance, froze nothing, deleted nothing');
        $this->assertSame(1, $forged['row']['type'], 'nor did it turn a host agency into a charger agency');
        $this->assertSame(403, $f['region']['update_own']['status'], 'a region manager only writes its own accounts: agencies are view-only');
        $this->assertSame(150, $f['region']['update_own']['row']['coins']);
    }
}
