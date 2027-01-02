<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\Admin as AdminAccount;
use App\Models\AppFeature;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Invitation\Services\InvitationEarnings;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * Money review of the invitation feature, 11-04 (mariam, b1): a reward in fractions of a coin broke the ledger. The panel form took 0.5
 * and 2.5; users.coin_balance and user_coin_logs.amount are whole-coin columns and each rounded the fraction its own way
 * (the balance half to even, the ledger line up, the company wallet half away from zero), so a bonus of 2.5 put 2 on the balance, a ledger
 * line of 3 and a "before" of -0.5; an extract of three 0.4 rows paid 1, of three 0.5 rows paid 2, and a total under half a coin threw "user N not
 * found" (407) and stayed open.
 *
 * The rule now: every coin that is written, credited, logged or said is a whole number. The form refuses a fraction; a setting an older form
 * left with one is read as its whole coins; extract pays each row's whole coins and mark the row claimed even when it pays nothing.
 * The rows below are planted the way the old form made them (a decimal(12,2) amount), because the shape that broke is the fractional row.
 */
final class InvitationPaysWholeCoinsOnlyTest extends TestCase
{
    use DatabaseTransactions;
    use ProvisionsAdminRbac;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('stop_invite_code', '0');
        foreach (['invitation_withdrawal_limit' => '100000', 'earn_from_invitation' => '10', 'invitation_code_date' => '0'] as $name => $value) {
            $this->config($name, $value);
        }
    }

    // ---------------------------------------------------------------- helpers

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey($key));
    }

    private function config(string $name, string $value): void
    {
        DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        Cache::forget('all_configs');
    }

    /** an hour-old row by default: a credit that changes nothing reports 0 updated rows, and a user made this second has nothing to change (see the lone half-coin test) */
    private function user(int $coins = 10, array $attrs = []): User
    {
        return User::factory()->create($attrs + ['is_logout' => 1, 'notification_id' => null, 'coin_balance' => $coins, 'updated_at' => now()->subHour()]);
    }

    private function earn(int $parent, ?int $user, string $type, string $amount): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $parent, 'user_id' => $user, 'source_type' => $type, 'amount' => $amount,
            'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    private function openRows(int $parent): int
    {
        return DB::table('user_earn_invitations')->where('parent_id', $parent)->where('is_claimed', 0)->count();
    }

    private function actAsAdmin(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email' => 'heba-whole-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'W', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $roleId = $this->adminRoleId('administrator');
        DB::table('admin_role_users')->insert(['role_id' => $roleId, 'user_id' => $adminId, 'created_at' => now(), 'updated_at' => now()]);
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(), 'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('admin_role_permissions')->insert(['role_id' => $roleId, 'permission_id' => $permissionId, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs(AdminAccount::find($adminId), 'admin');

        AppFeature::query()->updateOrCreate(['slug' => 'invite_code'], ['name' => 'invite_code', 'status' => 1]);
        Cache::forget('app_feature_status_invite_code');
    }

    // ---------------------------------------------------------------- the form

    private function form(array $over = []): array
    {
        return $over + [
            'value' => '2.5', 'name' => 'earn_from_invitation',
            'invitation_code_date' => '3', 'invitation_withdrawal_limit' => '1000', 'content' => 'x', 'content_en' => 'y',
        ];
    }

    private function stored(string $name): ?string
    {
        $v = DB::table('configs')->where('name', $name)->value('value');

        return $v === null ? null : (string) $v;
    }

    public function test_the_settings_form_refuses_a_fraction_of_a_coin_and_of_a_day_and_takes_whole_numbers(): void
    {
        $this->actAsAdmin();
        $names = ['invitation_withdrawal_limit' => 'invitation_withdrawal_limit', 'invitation_code_date' => 'invitation_code_date'];

        foreach (['invitation_withdrawal_limit' => '1000.5', 'invitation_code_date' => '0.5'] as $field => $fraction) {
            $this->post('/admin/invitation-code/settings', $this->form([$field => $fraction]))->assertSessionHasErrors($field);

            $this->assertNotSame($fraction, $this->stored($names[$field]), "{$field}: the panel stored {$fraction}");
        }

        // the commission rate may have a fraction, but of two places: the rate booked on each row is a decimal(20,2) and the screens print it
        $this->post('/admin/invitation-code/settings', $this->form(['value' => '33.333']))->assertSessionHasErrors('value');
        $this->assertNotSame('33.333', $this->stored('earn_from_invitation'), 'the panel stored a rate of three decimals');

        $this->post('/admin/invitation-code/settings', $this->form())->assertSessionHasNoErrors();
        $this->assertSame(['3', '1000', '2.5'], array_map(fn (string $n) => $this->stored($n), ['invitation_code_date', 'invitation_withdrawal_limit', 'earn_from_invitation']));
        $this->post('/admin/invitation-code/settings', $this->form(['invitation_withdrawal_limit' => '0']))->assertSessionHasNoErrors();
        $this->assertSame('0', $this->stored('invitation_withdrawal_limit'), 'zero is a valid limit');
    }

    public function test_the_settings_page_shows_the_whole_coins_a_fraction_an_older_form_left_behind_really_allows(): void
    {
        $this->actAsAdmin();
        $this->config('invitation_withdrawal_limit', '3500.5');

        $html = $this->get('/admin/invitation-code/settings')->assertOk()->getContent();

        $this->assertSame(1, preg_match('/<input[^>]*name="invitation_withdrawal_limit"[^>]*>/', $html, $tag), 'the page has the limit field');
        $this->assertStringContainsString('value="3500"', $tag[0], 'the limit shows the whole coins really used');
    }

    // ---------------------------------------------------------------- extract: rows an older form wrote with fractions

    public function test_extract_pays_the_whole_coins_of_every_row_and_the_ledger_line_says_what_the_balance_got(): void
    {
        $cases = [
            'three of 0.40'           => [['0.40', '0.40', '0.40'], 0],
            'three of 0.50'           => [['0.50', '0.50', '0.50'], 0],
            'one of 1.50'             => [['1.50'], 1],
            'one of 2.50'             => [['2.50'], 2],
            'one of 3.50'             => [['3.50'], 3],
            'the five of the verdict' => [['0.40', '0.50', '1.50', '2.50', '3.50'], 6],
            'whole rows as before'    => [['60.00', '40.00'], 100],
        ];
        $svc = app(InvitationEarnings::class);

        foreach ($cases as $name => [$amounts, $paid]) {
            $user = $this->user(10);
            foreach ($amounts as $i => $amount) {
                $this->earn($user->id, null, 'charge_percentage', $amount);
            }
            $offered = $svc->summary($user->id)['accumulated_commission'];

            $reply = $svc->extract($user->id);

            $after = $this->balance($user->id);
            $this->assertSame($paid, $after - 10, "{$name}: the balance moved by " . ($after - 10) . ' instead of the sum of the whole coins');
            $this->assertEquals($paid, $offered, "{$name}: the screen offered {$offered}");
            $this->assertSame($paid > 0 ? 'success' : 'empty', $reply['status'], $name . ' ' . json_encode($reply));
            $this->assertEquals($paid, $reply['claimed'], $name);
            $this->assertSame(0, $this->openRows($user->id), "{$name}: a row was left open");

            $lines = DB::table('user_coin_logs')->where('user_id', $user->id)->get();
            if ($paid === 0) {
                $this->assertCount(0, $lines, "{$name}: a ledger line for nothing");
                continue;
            }
            $this->assertCount(1, $lines, $name);
            $this->assertEquals($paid, $lines[0]->amount, "{$name}: the ledger line says {$lines[0]->amount}");
            $this->assertEquals($after, $lines[0]->amount_before + $lines[0]->amount, "{$name}: before {$lines[0]->amount_before} + {$lines[0]->amount} is not the balance {$after}");
        }
    }

    public function test_the_withdrawal_limit_counts_the_whole_coins_a_row_pays(): void
    {
        $this->config('invitation_withdrawal_limit', '100');
        $user = $this->user(0);
        $this->earn($user->id, null, 'charge_percentage', '60.90');
        $this->earn($user->id, null, 'charge_percentage', '40.90');

        $reply = app(InvitationEarnings::class)->extract($user->id);

        $this->assertSame('success', $reply['status']);
        $this->assertSame(100, $this->balance($user->id), '60 + 40 whole coins fit the limit of 100; the fractions are not paid and do not count');
        $this->assertSame(0, $this->openRows($user->id));
    }

    public function test_a_lone_half_coin_row_pays_nothing_throws_nothing_and_is_no_longer_open(): void
    {
        // the credit writes updated_at as PHP's now(): a user last touched this very second, whose balance a half coin does not change, made the UPDATE
        // report 0 rows and the credit throw "user N not found" (407 to the app) with the rows still open. The clock is frozen so the shape is not a coin toss.
        $this->travelTo(Carbon::parse('2026-11-04 12:00:00'));
        $parent = $this->user(10, ['updated_at' => '2026-11-04 12:00:00']);
        $this->earn($parent->id, null, 'charge_percentage', '0.50');

        $reply = app(InvitationEarnings::class)->extract($parent->id);

        $this->assertSame('empty', $reply['status']);
        $this->assertSame(0, $this->openRows($parent->id), 'the half coin row stays open and every extract reads it again');
        $this->assertSame(10, $this->balance($parent->id));
        $this->assertSame(0, DB::table('user_coin_logs')->where('user_id', $parent->id)->count());

        $other = $this->user(10, ['updated_at' => '2026-11-04 12:00:00']);
        $this->earn($other->id, null, 'charge_percentage', '0.50');
        Sanctum::actingAs($other);
        $this->postJson('/api/invitations/extract')->assertStatus(422)->assertJsonPath('data.status', 'empty');
        $this->assertSame(0, $this->openRows($other->id));
    }
}
