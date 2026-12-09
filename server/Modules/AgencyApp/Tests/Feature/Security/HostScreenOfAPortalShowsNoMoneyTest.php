<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/**
 * Owner 2026-11-05: the country and the region see no money of the app - the hosts screen of a portal (Karam's crawl 11-12, A10 + A11):
 * no coin column whatever ?have_coins says, no coin or diamond balance in the edit form's markup (the hidden oldCoinBalance /
 * oldDiamondValue), no diamond field, and a posted user_diamond is not written. The platform's hosts screen keeps them.
 */
class HostScreenOfAPortalShowsNoMoneyTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    private const COINS = 98765;
    private const DIAMONDS = 87654;
    private const EMAIL = 'qa-hsm-secret@leak.test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
    }

    private function host(): int
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-HSM-AG', 'type' => 1, 'country_id' => $this->country, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $host = (int) DB::table('users')->insertGetId([
            'name' => 'QA-HSM-HOST', 'uid' => (string) random_int(10000000, 99999999),
            'country_id' => $this->country, 'agency_id' => $agency, 'is_host' => 1, 'type_user' => 1,
            'coin_balance' => self::COINS, 'email' => self::EMAIL, 'created_at' => now(), 'updated_at' => now(),
        ]);
        // a host's user_diamond is this month's diamonds received (UserHostingSurface), a row of monthly_diamond_receives
        DB::table('monthly_diamond_receives')->insert(['user_id' => $host, 'agency_id' => $agency, 'month' => now()->month, 'year' => now()->year, 'monthly_diamond_received' => self::DIAMONDS, 'created_at' => now(), 'updated_at' => now()]);

        return $host;
    }

    /** @return list<string> */
    private function needles(): array
    {
        return [self::EMAIL, (string) self::COINS, number_format(self::COINS), (string) self::DIAMONDS, number_format(self::DIAMONDS), 'name="oldCoinBalance"', 'name="oldDiamondValue"', 'name="user_diamond"'];
    }

    /**
     * RED on a3376290c1: the edit form carried both balances in hidden inputs and drew the diamond field; the show page and the edit form
     * carried the host's e-mail (Karam's second crawl, agencies 1.7.15). The lists threw there (the level
     * frames' call, agencies 1.7.14) - with that fixed and the money hook forced on, ?have_coins=1 draws the coin column (the mutation
     * of hostScreenShowsMoney()).
     */
    public function test_the_hosts_list_and_form_of_a_portal_carry_no_balance(): void
    {
        $host = $this->host();
        $found = [];
        foreach (['country' => ['/country/ag/users', '/country/ag/users?have_coins=1', "/country/ag/users/{$host}", "/country/ag/users/{$host}/edit"], 'region' => ['/region/ag/users', '/region/ag/users?have_coins=1', "/region/ag/users/{$host}"]] as $type => $uris) {
            $as = $this->account($type);
            foreach ($uris as $uri) {
                $html = (string) $this->actingAs($as, 'admin')->get($uri)->assertOk()->getContent();
                // Encore draws an exception of the grid in a 200 page, the trace naming the host: the control is that no exception is on it
                $this->assertStringNotContainsString('Exception', $html, "{$uri}: the page drew an exception");
                $this->assertStringContainsString('QA-HSM-HOST', $html, "{$uri}: the host is on the page");
                $marks = array_values(array_filter($this->needles(), fn ($n) => str_contains($html, $n)));
                if ($marks !== []) {
                    $found[$uri] = $marks;
                }
            }
        }
        $this->assertSame([], $found, 'a balance on a portal hosts page');
    }

    /** RED on a3376290c1: an account holding edit-user-balance-fields (the administrator role holds them all) set a host's diamonds from a portal */
    public function test_a_portal_does_not_write_a_hosts_diamonds(): void
    {
        $host = $this->host();
        $this->actingAs($this->account('country', wildcard: true), 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->put("/country/ag/users/{$host}", ['name' => 'QA-HSM-RENAMED', 'user_diamond' => 1, 'oldDiamondValue' => self::DIAMONDS, '_method' => 'PUT']);

        $row = DB::table('users')->where('id', $host)->first(['name', 'coin_balance']);
        $this->assertSame('QA-HSM-RENAMED', $row->name, 'the control: the save went through');
        $this->assertSame(self::DIAMONDS, (int) DB::table('monthly_diamond_receives')->where('user_id', $host)->sum('monthly_diamond_received'), 'a portal wrote the diamonds');
        $this->assertSame(self::COINS, (int) $row->coin_balance);
    }

    /**
     * RED on 5ed9590278: the platform's hosts form drew fields of columns a base may not have - `phone` (the login-by-phone feature's),
     * required, so the form showed it empty and refused every save ("The Phone field is required"); and the levels feature's
     * total_sender_level / total_received_level and the diamonds (written into total_diamond_received), a 500 (Unknown column) once
     * the phone was out of the way. Each is drawn only where its column is (UserColumns), and the save goes through.
     */
    public function test_the_platform_hosts_form_saves_what_the_browser_posts(): void
    {
        $host = $this->host();
        $admin = $this->account('employee', wildcard: true);
        $edit = (string) $this->actingAs($admin, 'admin')->get("/admin/ag/users/{$host}/edit")->assertOk()->getContent();
        // what the browser posts: every named input of the form as drawn, the name changed
        preg_match_all('/<input[^>]*name="([a-z_]+)"[^>]*value="([^"]*)"/i', $edit, $inputs, PREG_SET_ORDER);
        $payload = [];
        foreach ($inputs as [, $name, $value]) {
            $payload[$name] = html_entity_decode($value);
        }
        $this->assertArrayHasKey('name', $payload, 'the control: the form was read');
        $payload = ['name' => 'QA-HSM-SAVED', '_method' => 'PUT'] + array_diff_key($payload, array_flip(['_token', '_previous_', 'password']));

        $this->actingAs($admin, 'admin')->put("/admin/ag/users/{$host}", $payload);

        $this->assertSame('QA-HSM-SAVED', DB::table('users')->where('id', $host)->value('name'), 'the hosts form refused the save: ' . json_encode(optional(session('errors'))->toArray()));
    }

    /** the platform's hosts screen keeps the coin column and the e-mail; no diamonds field on any screen (owner 11-13: the administrator adds coins only) */
    public function test_the_platform_hosts_screen_keeps_the_balances(): void
    {
        $host = $this->host();
        $admin = $this->account('employee', wildcard: true);
        $list = (string) $this->actingAs($admin, 'admin')->get('/admin/ag/users?have_coins=1')->assertOk()->getContent();
        $this->assertStringNotContainsString('Exception', $list);
        $this->assertStringContainsString(number_format(self::COINS), $list);
        $edit = (string) $this->actingAs($admin, 'admin')->get("/admin/ag/users/{$host}/edit")->assertOk()->getContent();
        $this->assertStringNotContainsString('name="user_diamond"', $edit);
        $this->assertStringContainsString(self::EMAIL, $edit);
        $this->assertStringContainsString(self::EMAIL, (string) $this->actingAs($admin, 'admin')->get("/admin/ag/users/{$host}")->assertOk()->getContent());
    }
}
