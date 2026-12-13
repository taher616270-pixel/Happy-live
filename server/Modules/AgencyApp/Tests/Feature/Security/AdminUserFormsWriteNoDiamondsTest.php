<?php

namespace Modules\AgencyApp\Tests\Feature\Security;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\AgencyApp\Tests\Concerns\ProbesPortalMoney;
use Tests\TestCase;

/**
 * Owner 2026-11-13: the administrator adds coins only - no diamonds of any kind, no dollars. The users forms of the panel had a
 * "Diamonds" field (user_diamond): on a host it ADDED the typed number to this month's diamonds (the target, then the pay in dollars),
 * on a plain user it set total_diamond_received up or down, with no ledger line either way. Its "guard" compared a hidden copy of the
 * old value the browser itself posts. The field is gone from both forms, and a posted value is written nowhere.
 */
class AdminUserFormsWriteNoDiamondsTest extends TestCase
{
    use DatabaseTransactions;
    use ProbesPortalMoney;

    private const MONTHLY = 87654;
    private const TOTAL = 123456;
    private const POSTED = 1000;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPortalMoneyProbe();
    }

    /** the levels feature's column the diamonds were counted into: a base without it never drew the field, a server with it (Meow Live) did */
    private function total(): bool
    {
        return \App\Support\UserColumns::has('total_diamond_received');
    }

    private function user(int $type, int $agency = 0): int
    {
        $id = (int) DB::table('users')->insertGetId([
            'name' => 'QA-AFD-' . $type, 'uid' => (string) random_int(10000000, 99999999),
            'country_id' => $this->country, 'agency_id' => $agency, 'is_host' => $agency ? 1 : 0, 'type_user' => $type,
            'created_at' => now(), 'updated_at' => now(),
        ] + ($this->total() ? ['total_diamond_received' => self::TOTAL] : []));
        if ($agency) {
            DB::table('monthly_diamond_receives')->insert(['user_id' => $id, 'agency_id' => $agency, 'month' => now()->month, 'year' => now()->year, 'monthly_diamond_received' => self::MONTHLY, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function host(): int
    {
        $agency = (int) DB::table('agencies')->insertGetId(['name' => 'QA-AFD-AG', 'type' => 1, 'country_id' => $this->country, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $this->user(1, $agency);
    }

    /** @return array{0: int, 1: ?int} this month's diamonds of the user, and the total received (where the column is) */
    private function diamonds(int $user): array
    {
        return [
            (int) DB::table('monthly_diamond_receives')->where('user_id', $user)->sum('monthly_diamond_received'),
            $this->total() ? (int) DB::table('users')->where('id', $user)->value('total_diamond_received') : null,
        ];
    }

    /**
     * An account holding every permission opens the edit page and saves it with a diamonds number: the hidden copy carries what the page
     * drew (the old "guard" compared the two and let it through), the name is changed so the save itself is measured.
     */
    private function saveWithDiamonds(string $screen, int $user, string $name): void
    {
        $admin = $this->account('employee', wildcard: true);
        $html = $this->opened("/admin/{$screen}/{$user}/edit", $admin);
        $old = preg_match('/name="oldDiamondValue"[^>]*value="([^"]*)"/', $html, $m) ? html_entity_decode($m[1]) : '';

        $response = $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->put("/admin/{$screen}/{$user}", ['name' => $name, 'user_diamond' => self::POSTED, 'oldDiamondValue' => $old, '_method' => 'PUT']);

        $this->assertSame($name, DB::table('users')->where('id', $user)->value('name'), 'the control: the save went through: ' . $response->getStatusCode() . ' ' . json_encode(optional(session('errors'))->toArray()) . ' ' . substr((string) $response->getContent(), 0, 600));
    }

    /** RED on 33784511a2 where users.total_diamond_received is: the platform's hosts form added the posted 1000 to the host's diamonds of the month (87654 -> 88654) */
    public function test_the_hosts_form_does_not_add_to_a_hosts_diamonds(): void
    {
        $host = $this->host();
        $before = $this->diamonds($host);
        $this->assertSame([self::MONTHLY, $this->total() ? self::TOTAL : null], $before, 'the fixture');

        $this->saveWithDiamonds('ag/users', $host, 'QA-AFD-HOST-RENAMED');

        $this->assertSame($before, $this->diamonds($host), 'the hosts form wrote the diamonds');
    }

    /** RED on 33784511a2 where users.total_diamond_received is: the shared users form set a plain user's total_diamond_received to the posted number (123456 -> 1000) */
    public function test_the_shared_users_form_does_not_set_a_users_diamonds(): void
    {
        $user = $this->user(0);
        $before = $this->diamonds($user);

        $this->saveWithDiamonds('free-users', $user, 'QA-AFD-USER-RENAMED');

        $this->assertSame($before, $this->diamonds($user), 'the shared users form wrote the diamonds');
    }

    /** RED on 33784511a2 where users.total_diamond_received is: an account holding every permission saw the Diamonds field and its hidden copy on both edit forms */
    public function test_no_users_form_draws_a_diamonds_field(): void
    {
        $admin = $this->account('employee', wildcard: true);
        foreach (['/admin/ag/users/' . $this->host() . '/edit', '/admin/free-users/' . $this->user(0) . '/edit'] as $uri) {
            $html = $this->opened($uri, $admin);
            $this->assertStringContainsString('QA-AFD-', $html, "{$uri}: the control, the user's form is on the page");
            $this->assertStringNotContainsString('name="user_diamond"', $html, "{$uri}: a diamonds field");
            $this->assertStringNotContainsString('name="oldDiamondValue"', $html, "{$uri}: the diamonds' hidden copy");
        }
    }
}
