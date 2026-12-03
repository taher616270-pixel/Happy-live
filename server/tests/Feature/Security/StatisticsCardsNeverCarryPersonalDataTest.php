<?php

namespace Tests\Feature\Security;

use App\Models\Admin;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The country and region portals' statistics cards read the accounts of a whole area for a manager who is not allowed to see a person's
 * email, phone, push token, social ids, location or balances. The "Top Followers" card once answered the whole `users` row of ten accounts.
 *
 * Every GET route of /country and /region under statistics/ (and the dashboard's data endpoints), plus the bundle that serves them together, is
 * called by an account holding EVERY permission of its type, over an area that holds one account with a sentinel in each sensitive column. No
 * key of the sensitive list may appear anywhere in any answer (at any depth), and no sentinel value may appear in the raw body.
 */
class StatisticsCardsNeverCarryPersonalDataTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    private const KEYS = '/(email|phone|token|firebase_uid|google_id|apple_id|notification_id|password|balance|total_charge_coins|target_usd|^lat$|^long$|latitude|longitude)/i';

    private const SENTINELS = [
        'email' => 'leak-sentinel@example.com',
        'phone' => '+201999000111',
        'notification_id' => 'FCMTOKENSENTINEL',
        'firebase_uid' => 'FIREBASEUIDSENTINEL',
        'google_id' => 'GOOGLEIDSENTINEL',
        'apple_id' => 'APPLEIDSENTINEL',
        'coin_balance' => 987654321,
        'diamond_balance' => 876543219,
        'total_charge_coins' => 765432198,
        'target_usd' => 654321987,
    ];

    private int $countryId;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The panel needs the MySQL schema.');
        }

        Cache::flush();
        Cache::put('host_agency', 1);
        $this->countryId = (int) DB::table('countries')->insertGetId(['name' => 'LK-' . uniqid(), 'e_name' => 'lk' . uniqid(), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $row = ['name' => 'LK Person', 'uid' => '77' . random_int(100000, 999999), 'country_id' => $this->countryId, 'online' => 1, 'lat' => '30.1234', 'long' => '31.4321', 'created_at' => now(), 'updated_at' => now()];
        foreach (self::SENTINELS as $column => $value) {
            if (Schema::hasColumn('users', $column)) {
                $row[$column] = $value;
            }
        }
        $this->userId = (int) DB::table('users')->insertGetId(array_filter($row, fn ($v, $k) => Schema::hasColumn('users', $k), ARRAY_FILTER_USE_BOTH));

        // a follower, so the person is a "top follower" with a real count
        $fan = (int) DB::table('users')->insertGetId(['name' => 'LK Fan', 'uid' => '78' . random_int(100000, 999999), 'country_id' => $this->countryId, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('follows')->insert(['user_id' => $fan, 'followed_user_id' => $this->userId, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function account(string $type): Admin
    {
        $id = (int) DB::table('admin_users')->insertGetId(['email' => 'lk_' . $type . uniqid() . '@x.com', 'password' => bcrypt('x'), 'name' => 'LK ' . $type, 'type' => $type,
            'country_id' => $type === 'country' ? $this->countryId : 0, 'created_at' => now(), 'updated_at' => now()]);
        $roleId = $this->adminRoleId('lk-' . uniqid(), ['name' => 'lk-role-' . uniqid(), 'type' => $type, 'admin_id' => $id]);
        foreach (DB::table('permission_types')->where('type', $type)->pluck('permission_id')->unique() as $permissionId) {
            DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        if ($type === 'region') {
            $regionId = DB::table('regions')->insertGetId(['name' => 'LK-' . uniqid(), 'manager_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('region_countries')->insert(['region_id' => $regionId, 'country_id' => $this->countryId, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    /** @return list<string> the statistics endpoints (path below the portal prefix) the portal serves */
    private function endpoints(string $portal): array
    {
        $found = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (! in_array('GET', $route->methods(), true) || str_contains($uri, '{') || ! str_starts_with($uri, $portal . '/')) {
                continue;
            }
            $below = substr($uri, strlen($portal) + 1);
            if (str_starts_with($below, 'statistics/') && $below !== 'statistics/bundle') {
                $found[$below] = true;
            }
        }
        $found['statistics/top-followers'] = true;

        return array_keys($found);
    }

    /** @return list<string> every key that reads as sensitive, at any depth */
    private function sensitiveKeys(mixed $data, string $path = ''): array
    {
        $hits = [];
        if (! is_array($data)) {
            return $hits;
        }
        foreach ($data as $key => $value) {
            if (is_string($key) && preg_match(self::KEYS, $key)) {
                $hits[] = $path . '/' . $key;
            }
            $hits = array_merge($hits, $this->sensitiveKeys($value, $path . '/' . $key));
        }

        return $hits;
    }

    private function sentinelsIn(string $body): array
    {
        return array_keys(array_filter(self::SENTINELS, fn ($value) => str_contains($body, (string) $value)));
    }

    public static function portals(): array
    {
        return ['country' => ['country'], 'region' => ['region']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('portals')]
    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_no_statistics_card_answers_a_personal_or_money_column_of_an_account(string $portal): void
    {
        $account = $this->account($portal);
        $endpoints = $this->endpoints($portal);
        $answered = [];
        $leaks = [];

        foreach ($endpoints as $endpoint) {
            Cache::flush();
            Cache::put('host_agency', 1);
            $this->app['auth']->forgetGuards();
            $response = $this->actingAs($account, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get("/{$portal}/{$endpoint}");
            if ($response->getStatusCode() !== 200) {
                continue;
            }
            $answered[] = $endpoint;
            $this->collect($leaks, $endpoint, $response->getContent());
        }

        $this->assertGreaterThanOrEqual(12, count($answered), 'most statistics cards did not answer: ' . implode(', ', $answered));
        $this->assertContains('statistics/top-followers', $answered, 'the Top Followers card did not answer: the test would pin nothing');
        $card = collect($this->actingAs($account, 'admin')->getJson("/{$portal}/statistics/top-followers")->json())->firstWhere('id', $this->userId);
        $this->assertNotNull($card, 'the account with the sentinels is not in the card: the test would pin nothing');
        $this->assertSame(1, $card['followers_count'] ?? null);

        // the same answers, asked for together
        Cache::flush();
        Cache::put('host_agency', 1);
        $this->app['auth']->forgetGuards();
        $urls = array_map(fn ($e) => "/{$portal}/{$e}", array_slice($endpoints, 0, 30));
        $bundle = $this->actingAs($account, 'admin')->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get("/{$portal}/statistics/bundle?" . http_build_query(['u' => $urls]));
        $bundle->assertOk();
        $this->collect($leaks, 'statistics/bundle', $bundle->getContent());

        $this->assertSame([], $leaks, "personal or money data in the statistics cards of /{$portal}");
    }

    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_top_followers_card_names_the_owner_country_and_region_portals(): void
    {
        $card = \App\Admin\Support\PanelSlots::all('dashboard.card')['getTopFollowers'] ?? null;

        $this->assertNotNull($card, 'the Top Followers card is not registered');
        $this->assertEqualsCanonicalizing(['admin', 'country', 'region'], $card['portals'] ?? [], 'a card that names no portal is drawn for the owner only');
    }

    private function collect(array &$leaks, string $endpoint, string $body): void
    {
        foreach ($this->sensitiveKeys(json_decode($body, true)) as $key) {
            $leaks[] = "{$endpoint}: key {$key}";
        }
        foreach ($this->sentinelsIn($body) as $column) {
            $leaks[] = "{$endpoint}: value of {$column}";
        }
    }
}
