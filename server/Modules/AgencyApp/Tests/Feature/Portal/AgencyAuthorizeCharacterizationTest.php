<?php

namespace Modules\AgencyApp\Tests\Feature\Portal;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * Portal scope plan, step 4 (one-record authorization), step 1: what the six agency controllers answer for ONE record, as they are
 * before authorize*() moves onto PortalScope - agencies, shipping ("charge") agencies and agency hosts, in the region and the country
 * portal. Each screen's show / edit / update is asked for an id inside the account's scope, one outside it, one that does not exist
 * and malformed ones; destroy is asked too and must stay unrouted. The migration must not move a single answer.
 *
 * Two facts the test records rather than prefers:
 *  - the region portal is view-only for these screens (#344): edit / update answer 403 before any scope check, even for its own rows;
 *  - shipping agencies and hosts check ONE id (no per-member batch loop like the agencies' authorizeAgency): the scope query is
 *    `where id = ?`, which MySQL reads as the leading number of a string, so `5abc` is judged - and served - as 5.
 */
class AgencyAuthorizeCharacterizationTest extends TestCase
{
    use DatabaseTransactions, FillsRows, ProvisionsAdminRbac;

    private int $home;

    private int $away;

    private array $ids = [];

    private array $names = [];

    private array $account = [];

    private int $bd = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Cache::put('host_agency', 1);   // the agency screens' web-agency-feature switch

        $this->home = $this->fillRow('countries', ['name' => 'AZ-H-' . uniqid(), 'e_name' => 'azh' . uniqid(), 'status' => '1']);
        $this->away = $this->fillRow('countries', ['name' => 'AZ-A-' . uniqid(), 'e_name' => 'aza' . uniqid(), 'status' => '1']);

        $region = $this->portalAccount('region', 0);
        $regionId = DB::table('regions')->insertGetId(['name' => 'AZ R' . uniqid(), 'manager_id' => $region, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $this->home, 'created_at' => now(), 'updated_at' => now()]);
        $this->account['region'] = $region;
        $this->account['country'] = $this->portalAccount('country', $this->home);
        Admin::flushAllCachedPermissions();

        // an agency update moves the agency's hosts to the default BD when its BD changes: the system's default BD must exist
        $this->bd = (int) $this->fillRow('admin_users', ['email' => 'az_bd_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'AZ default BD', 'type' => 'bd', 'country_id' => 0, 'default' => 1]);

        // every record carries a name that says whose it is, so a page can be checked for WHICH record it shows
        foreach ([['agency', 'agencies', 1, 'AZAGENCY'], ['shipping', 'agencies', 2, 'AZSHIP'], ['host', 'users', null, 'AZHOST']] as [$kind, $table, $type, $tag]) {
            foreach (['own' => $this->home, 'foreign' => $this->away] as $which => $country) {
                $this->names[$kind][$which] = $tag . strtoupper($which) . 'X';
                $row = ['name' => $this->names[$kind][$which], 'country_id' => $country];
                $this->ids[$kind][$which] = $this->fillRow($table, $type === null ? $row + ['is_host' => 1] : $row + ['type' => $type]);
            }
        }
    }

    private function portalAccount(string $type, int $country): int
    {
        $id = (int) DB::table('admin_users')->insertGetId([
            'email' => 'az_' . uniqid(), 'password' => bcrypt('x'), 'name' => 'AZ ' . $type, 'type' => $type, 'country_id' => $country,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('az-' . $type . '-' . uniqid(), ['type' => $type]);
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        foreach (['agency', 'shipping-agency', 'host'] as $name) {
            foreach (['browse', 'show', 'create', 'edit', 'delete'] as $verb) {
                $slug = "{$verb}-{$name}";
                $permissionId = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                    ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
                DB::table('admin_role_permissions')->insertOrIgnore(['role_id' => $roleId, 'permission_id' => $permissionId]);
            }
        }

        return $id;
    }

    /** a page that answered 200 shows THIS record and no trace of the foreign one */
    private function assertShowsOnly(string $kind, string $which, $response, string $context): void
    {
        $other = $which === 'own' ? 'foreign' : 'own';
        $html = (string) $response->getContent();

        $this->assertStringContainsString($this->names[$kind][$which], $html, "{$context}: the page does not show the {$which} record");
        $this->assertStringNotContainsString($this->names[$kind][$other], $html, "{$context}: the {$other} record is on the page");
    }

    private function send(string $who, string $method, string $uri, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs(Admin::findOrFail($this->account[$who]), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->call($method, $uri, $data);
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> portal, record kind, uri prefix */
    public static function screens(): array
    {
        return [
            'region agencies' => ['region', 'agency', '/region/agencies'],
            'region shipping agencies' => ['region', 'shipping', '/region/charge-agencies'],
            'region hosts' => ['region', 'host', '/region/ag/users'],
            'country agencies' => ['country', 'agency', '/country/agencies'],
            'country shipping agencies' => ['country', 'shipping', '/country/charge-agencies'],
            'country hosts' => ['country', 'host', '/country/ag/users'],
        ];
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the region's three screens: view-only (#344) */
    public static function regionScreens(): array
    {
        return array_filter(self::screens(), fn (array $screen) => $screen[0] === 'region');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> the country's three screens: they write their own rows */
    public static function countryScreens(): array
    {
        return array_filter(self::screens(), fn (array $screen) => $screen[0] === 'country');
    }

    /** @return array<string, array{0: string, 1: string, 2: string}> authorizeAgency() is the one per-member loop; the other screens judge a single id */
    public static function memberLoopScreens(): array
    {
        return array_filter(self::screens(), fn (array $screen) => $screen[0] === 'country' && $screen[1] === 'agency');
    }

    #[DataProvider('screens')]
    public function test_show_serves_an_own_record_and_hides_a_foreign_or_missing_one(string $who, string $kind, string $base): void
    {
        $own = $this->ids[$kind]['own'];
        $foreign = $this->ids[$kind]['foreign'];
        $response = $this->send($who, 'GET', "{$base}/{$own}");
        $this->assertSame(200, $response->getStatusCode(), 'own');
        $this->assertShowsOnly($kind, 'own', $response, "{$who}/{$kind} show");
        // the agencies' show is profile(): an agency outside the scope (or none) was `throw new Exception('Agency not found')`, a 500.
        // Approved change (#447 step 3, #508 defect 1): it is a 404 like every other screen's missing record.
        $refused = 404;
        $this->assertSame($refused, $this->send($who, 'GET', "{$base}/{$foreign}")->getStatusCode(), 'foreign');
        $this->assertSame($refused, $this->send($who, 'GET', "{$base}/987654321")->getStatusCode(), 'missing');
    }

    #[DataProvider('screens')]
    public function test_edit_follows_the_portals_write_policy_then_the_scope(string $who, string $kind, string $base): void
    {
        $own = $this->ids[$kind]['own'];
        $foreign = $this->ids[$kind]['foreign'];

        if ($who === 'region') {
            // view-only portal (#344): refused before the scope is asked, own row or not (a charge agency has no edit page at all, 11-12: a 404)
            $refused = $kind === 'shipping' ? 404 : 403;
            $this->assertSame($refused, $this->send($who, 'GET', "{$base}/{$own}/edit")->getStatusCode(), 'own');
            $this->assertSame($refused, $this->send($who, 'GET', "{$base}/{$foreign}/edit")->getStatusCode(), 'foreign');

            return;
        }

        if ($kind === 'shipping') {
            // a charge agency is the platform admin's alone (agencies 1.7.5, 11-12): the portals list it and open it, there is no edit page
            $this->assertSame(404, $this->send($who, 'GET', "{$base}/{$own}/edit")->getStatusCode(), 'own');
            $this->assertSame(404, $this->send($who, 'GET', "{$base}/{$foreign}/edit")->getStatusCode(), 'foreign');

            return;
        }

        $response = $this->send($who, 'GET', "{$base}/{$own}/edit");
        $this->assertSame(200, $response->getStatusCode(), 'own');
        $this->assertShowsOnly($kind, 'own', $response, "{$who}/{$kind} edit");
        $this->assertSame(404, $this->send($who, 'GET', "{$base}/{$foreign}/edit")->getStatusCode(), 'foreign');
        $this->assertSame(404, $this->send($who, 'GET', "{$base}/987654321/edit")->getStatusCode(), 'missing');
    }

    #[DataProvider('screens')]
    public function test_update_never_touches_a_foreign_record(string $who, string $kind, string $base): void
    {
        $table = $kind === 'host' ? 'users' : 'agencies';
        $foreign = $this->ids[$kind]['foreign'];
        $before = (array) DB::table($table)->where('id', $foreign)->first();

        $code = $this->send($who, 'PUT', "{$base}/{$foreign}", ['name' => 'hijacked', '_token' => csrf_token()])->getStatusCode();

        // a charge agency has no PUT route on a portal (agencies 1.7.5, 11-12): the verb itself is refused, 405, for the region too
        $refused = $kind === 'shipping' ? 405 : ($who === 'region' ? 403 : 404);
        $this->assertSame($refused, $code, 'foreign');
        $this->assertSame($before, (array) DB::table($table)->where('id', $foreign)->first(), 'the foreign row is untouched');
        $this->assertSame($refused, $this->send($who, 'PUT', "{$base}/987654321", ['name' => 'x', '_token' => csrf_token()])->getStatusCode(), 'missing');
    }

    #[DataProvider('regionScreens')]
    public function test_the_region_portal_cannot_write_even_its_own_record(string $who, string $kind, string $base): void
    {
        $table = $kind === 'host' ? 'users' : 'agencies';
        $own = $this->ids[$kind]['own'];
        $before = (array) DB::table($table)->where('id', $own)->first();

        $this->assertSame($kind === 'shipping' ? 405 : 403, $this->send($who, 'PUT', "{$base}/{$own}", ['name' => 'renamed by region', '_token' => csrf_token()])->getStatusCode());
        $this->assertSame($before, (array) DB::table($table)->where('id', $own)->first(), 'the own row is untouched too');
    }

    #[DataProvider('countryScreens')]
    public function test_the_country_portal_updates_its_own_record_and_the_change_persists(string $who, string $kind, string $base): void
    {
        $table = $kind === 'host' ? 'users' : 'agencies';
        $own = $this->ids[$kind]['own'];
        $foreign = $this->ids[$kind]['foreign'];
        $foreignBefore = (array) DB::table($table)->where('id', $foreign)->first();

        if ($kind === 'shipping') {
            // a charge agency is the platform admin's alone (agencies 1.7.5, 11-12): the country has no way to write it, own row or not
            $ownBefore = (array) DB::table($table)->where('id', $own)->first();
            $this->assertSame(405, $this->send($who, 'PUT', "{$base}/{$own}", ['name' => 'AZRENAMED', '_token' => csrf_token()])->getStatusCode());
            $this->assertSame($ownBefore, (array) DB::table($table)->where('id', $own)->first(), 'the own charge agency is untouched');
            $this->assertSame($foreignBefore, (array) DB::table($table)->where('id', $foreign)->first());

            return;
        }

        // what the browser posts: the agency's form asks a BD (no agency without a BD, agencies 1.8.37) and the number
        $form = $kind === 'agency' ? ['bd_id' => (string) $this->bd, 'phone' => '1012345678', 'phone_code' => '+20'] : [];
        $response = $this->send($who, 'PUT', "{$base}/{$own}", ['name' => 'AZRENAMED', '_token' => csrf_token()] + $form);

        $this->assertContains($response->getStatusCode(), [200, 302], 'the own update is accepted: ' . $response->getStatusCode() . ' ' . substr((string) $response->getContent(), 0, 200));
        $this->assertSame('AZRENAMED', DB::table($table)->where('id', $own)->value('name'), 'the change persisted');
        $this->assertSame($foreignBefore, (array) DB::table($table)->where('id', $foreign)->first(), 'and only that row changed');
    }

    #[DataProvider('screens')]
    public function test_no_screen_routes_a_delete(string $who, string $kind, string $base): void
    {
        // agencies, shipping agencies and their hosts are permanent entities: never deleted from a portal
        $table = $kind === 'host' ? 'users' : 'agencies';

        foreach (['own', 'foreign'] as $which) {
            $id = $this->ids[$kind][$which];
            $this->assertContains($this->send($who, 'DELETE', "{$base}/{$id}")->getStatusCode(), [404, 405], "{$which}");
            $this->assertTrue(DB::table($table)->where('id', $id)->exists(), "{$which} row stays");
        }

        $own = $this->ids[$kind]['own'];
        $foreign = $this->ids[$kind]['foreign'];
        $this->assertContains($this->send($who, 'DELETE', "{$base}/{$own},{$foreign}")->getStatusCode(), [404, 405], 'a batch');
        $this->assertSame(2, DB::table($table)->whereIn('id', [$own, $foreign])->count());
    }

    #[DataProvider('screens')]
    public function test_a_malformed_or_batched_id_on_show(string $who, string $kind, string $base): void
    {
        $own = $this->ids[$kind]['own'];
        $foreign = $this->ids[$kind]['foreign'];
        $answers = [];
        $bodies = [];

        foreach (["{$own},{$foreign}", "{$foreign},{$own}", "{$own}abc", "abc", "0", "-1", "{$own}%0A"] as $shape) {
            $response = $this->send($who, 'GET', "{$base}/{$shape}");
            $answers[$shape] = $response->getStatusCode();
            $bodies[$shape] = $response;
        }

        // whatever answered 200 for a shape is the OWN record's page, never the foreign one's
        foreach ($answers as $shape => $code) {
            if ($code === 200) {
                $this->assertShowsOnly($kind, 'own', $bodies[$shape], "{$who}/{$kind} shape {$shape}");
            }
        }

        // never a foreign record: any shape that names the foreign one first is refused
        $this->assertNotSame(200, $answers["{$foreign},{$own}"], "{$who}/{$kind}: a foreign id first");
        foreach (['abc', '0', '-1'] as $junk) {
            $this->assertSame(404, $answers[$junk], "junk {$junk}");   // was 500 for the agencies (#508 defect 1)
        }

        // The show of an agency and of a shipping agency finds ONE id (`where id = ?`, MySQL reads the leading number), so `own,foreign` is
        // served as the own record - and `foreign,own` is refused. The per-member loop is in authorizeAgency(), which edit/update/destroy
        // call (below).
        //
        // The HOSTS screen is strict since the merge of the two portals' hosts into one class (#447 wave C, PortalAgencyUsersController):
        // its guard is PortalScope::authorize('user', $id), which judges every id of the route through Ids::each() - a plain positive
        // integer or nothing - so `own,foreign`, `own` + junk and `own` + newline are all a 404, never the own record. Approved: a guard
        // and the vendor must never look at different rows ('5,9' truncating to 5, '05', '+5').
        $strict = $kind === 'host';
        $this->assertSame($strict ? 404 : 200, $answers["{$own},{$foreign}"], $strict ? 'a batch is not an id: refused' : 'own id first');

        // Shapes that lead with the own id: the shipping agencies judge `where id = ?` (MySQL reads the leading number), so these are served
        // as the own record - never as the foreign one that follows. The hosts refuse them (above).
        if ($kind !== 'agency') {
            $this->assertSame($strict ? 404 : 200, $answers["{$own}abc"], $strict ? 'own id + junk is refused' : 'own id + junk is judged as the own id');
            $this->assertSame($strict ? 404 : 200, $answers["{$own}%0A"], $strict ? 'own id + newline is refused' : 'own id + newline likewise');
        }
    }

    #[DataProvider('memberLoopScreens')]
    public function test_a_batch_that_names_a_foreign_record_is_refused_where_the_member_loop_exists(string $who, string $kind, string $base): void
    {
        $own = $this->ids[$kind]['own'];
        $foreign = $this->ids[$kind]['foreign'];
        $before = (array) DB::table('agencies')->whereIn('id', [$own, $foreign])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();

        foreach (["{$own},{$foreign}", "{$foreign},{$own}", "{$own},{$own},{$foreign}"] as $batch) {
            $this->assertSame(404, $this->send($who, 'GET', "{$base}/{$batch}/edit")->getStatusCode(), "edit {$batch}");
            $this->assertSame(404, $this->send($who, 'PUT', "{$base}/{$batch}", ['name' => 'hijacked', '_token' => csrf_token()])->getStatusCode(), "update {$batch}");
        }

        $this->assertSame($before, (array) DB::table('agencies')->whereIn('id', [$own, $foreign])->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), 'neither row changed');
    }
}
