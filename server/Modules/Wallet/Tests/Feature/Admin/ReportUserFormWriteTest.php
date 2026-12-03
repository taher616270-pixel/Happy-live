<?php

namespace Modules\Wallet\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * What the Agency Hosts Reports screen (admin/report_user) is allowed to do to
 * a `users` row.
 *
 * The controller behind it is a copy of the old UserSettingController form,
 * taken before 8641570 and bb8763f2 fixed that one, so it carries the same
 * three defects: an editable absolute field on every balance column, the three
 * runtime-owned columns, and dead fields that make the save throw before it
 * reaches any of them. bb8763f2 named this file as the remaining half of its
 * own work and said why it is urgent rather than dormant: the dead fields are
 * the only thing keeping the other two families from firing.
 *
 * That ordering is the whole point of this suite, so it is pinned rather than
 * assumed. test_the_screen_cannot_save_anything_today measures the crash on
 * the real route; every test after it strips the three dead names FIRST, the
 * way this repo's documented false green (2026-09-04) requires - without that
 * strip the save explodes in the mutator, the balance is untouched for a
 * reason that has nothing to do with money, and all of them pass green against
 * code that never ran.
 *
 * Payloads are scraped out of the rendered edit page rather than hand-built,
 * because the set of fields a laravel-admin form actually posts is not
 * reliably derivable from reading form().
 */
class ReportUserFormWriteTest extends TestCase
{
    use \Modules\Wallet\Tests\Support\NeedsOtherFeatures;

    use ProvisionsAdminRbac;
    use DatabaseTransactions;

    /**
     * The three names this form posts at attributes `users` does not have.
     *
     *   monthly_diamond_received  left `users` in 2025_08_28_083440 for the
     *       monthly_diamond_receives table, but
     *       User::setMonthlyDiamondReceivedAttribute() still catches the name
     *       and calls increment() with it. The field renders empty, so the
     *       save dies on `Non-numeric value passed to increment method`
     *       before a single column is written. The mutator fires whether or
     *       not the column exists, so no schema escapes it.
     *
     *   lang, current_app_version  never created by any migration. Past the
     *       mutator the save reaches MySQL and dies there instead, on
     *       SQLSTATE[42S22] Unknown column 'lang' in 'field list'.
     *
     * Verified against the live schema on 2026-09-15: every other name this
     * form binds resolves to a real column.
     */
    private const CRASHERS = [
        'monthly_diamond_received',
        'lang',
        'current_app_version',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->needs(['users.monthly_diamond_send', 'users.total_diamond_send', 'users.total_diamond_received', 'users.family_id'], ['admin/report_user']);

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin form guards need the MySQL schema.');
        }

        // admin/report_user carries the 'web-agency-feature' middleware, which
        // is a bare Cache::get('host_agency') with no database behind it. Absent,
        // every request here 403s and the assertions below would measure the
        // middleware instead of the form.
        Cache::put('host_agency', 1);
    }

    /**
     * An operator who can reach admin/report_user and edit there.
     *
     * type='employee' is not decoration: AuthenticateWeb logs anything else out
     * of /admin/* and bounces it to the login page, so an actor built with
     * type='administrator' never reaches the controller and every assertion
     * below would pass against a 302.
     */
    private function loginAsReportOperator(): void
    {
        $adminId = DB::table('admin_users')->insertGetId([
            'email'   => 'qa-reportuser-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-ReportUser',
            'type'       => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insert([
            'role_id' => $roleId, 'user_id' => $adminId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        // Encore's route-permission middleware wants an attached permission
        // whose http_path passes - the wildcard row platform admins carry.
        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name' => 'All permission ' . uniqid(), 'slug' => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find($adminId), 'admin');
    }

    private function makeUser(array $attributes = []): User
    {
        return User::factory()->create($attributes + [
            'uid'              => (string) random_int(10000000, 99999999),
            'type_user'         => 0,
            'agency_id'         => 0,
            'exchange_diamonds' => 0,
            'coin_balance'                => 0,
        ]);
    }

    private function column(int $userId, string $column)
    {
        return DB::table('users')->where('id', $userId)->value($column);
    }

    /**
     * The payload the admin's browser would actually send: every input the
     * edit page rendered, at the values it rendered them.
     */
    private function renderedEditPayload(int $userId): array
    {
        $response = $this->get('/admin/report_user/' . $userId . '/edit');
        $response->assertOk();

        $dom = new \DOMDocument();
        @$dom->loadHTML($response->getContent());
        $xpath = new \DOMXPath($dom);

        $payload = [];

        foreach ($xpath->query('//form//input') as $input) {
            $name = $input->getAttribute('name');
            $type = strtolower($input->getAttribute('type'));

            if ($name === '' || in_array($name, ['_token', '_method'], true)) {
                continue;
            }
            if (in_array($type, ['file', 'submit', 'button'], true)) {
                continue;
            }
            if (in_array($type, ['checkbox', 'radio'], true) && ! $input->hasAttribute('checked')) {
                continue;
            }

            $payload[$name] = $input->getAttribute('value');
        }

        foreach ($xpath->query('//form//textarea') as $textarea) {
            if ($textarea->getAttribute('name') !== '') {
                $payload[$textarea->getAttribute('name')] = $textarea->textContent;
            }
        }

        foreach ($xpath->query('//form//select') as $select) {
            if ($select->getAttribute('name') === '') {
                continue;
            }

            $value = '';
            foreach ($xpath->query('.//option', $select) as $option) {
                if ($option->hasAttribute('selected')) {
                    $value = $option->getAttribute('value');
                    break;
                }
            }

            $payload[$select->getAttribute('name')] = $value;
        }

        return $payload;
    }

    /** The rendered payload with the dead names removed, i.e. a save that can land. */
    private function livePayload(int $userId): array
    {
        return array_diff_key($this->renderedEditPayload($userId), array_flip(self::CRASHERS));
    }

    private function save(int $userId, array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->put('/admin/report_user/' . $userId, $payload + [
            '_token'  => csrf_token(),
            '_method' => 'PUT',
        ]);
    }

    /**
     * Coins paid into the user's wallet by another writer while the admin's page sits open. The package purchase this used to go
     * through (ExchangeService::create) is retired and refuses every id, so the payout is the column moving under the page, which is
     * all these tests need: what a stale save does to coins it never saw.
     */
    private function payOut(User $user, int $coins): void
    {
        DB::table('users')->where('id', $user->id)->increment('coin_balance', $coins);
    }

    // ---- family 3: the dead fields, which gate the other two ---------------

    /**
     * The screen saves at all.
     *
     * Deliberately the only test here that posts the page back exactly as it
     * was rendered, dead names included. It is the measurement behind calling
     * this screen broken rather than merely risky, and it is what makes the
     * strip in every other test a documented step instead of a convenience:
     * while this is red, nothing below it can be trusted to have run.
     */
    public function test_the_screen_saves_an_unmodified_repost(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['bio' => 'before']);

        $response = $this->save($user->id, $this->renderedEditPayload($user->id));

        $response->assertStatus(302);
        $this->assertSame('before', $this->column($user->id, 'bio'),
            'an untouched repost must leave the row as it found it');
    }

    /**
     * The point of keeping the screen: an operator can still edit through it.
     *
     * A fix that pins the runtime columns and turns the balances into deltas
     * has to leave the ordinary fields working, or it has only traded a broken
     * screen for a useless one.
     */
    public function test_a_legitimate_edit_is_saved(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['bio' => 'before', 'whatsapp' => '100']);

        $payload = $this->livePayload($user->id);
        $payload['bio'] = 'after';
        $payload['whatsapp'] = '200';

        $this->save($user->id, $payload);

        $this->assertSame('after', $this->column($user->id, 'bio'));
        $this->assertSame('200', $this->column($user->id, 'whatsapp'));
    }

    // ---- family 2: seventeen-shaped absolute balance writes ----------------

    /**
     * The money press, on the column a real redemption pays into.
     *
     * `coin_balance` is the coin wallet ExchangeService::settle() credits, and it is an
     * editable absolute field on this form. The page renders coin_balance=0; the user
     * redeems while it sits open and is paid 400; the admin presses save
     * without touching anything and the payout is gone.
     *
     * No lock could have caught this. The stale number arrives already written
     * into the POST body, minutes old - the read happened in a different
     * request, so there is no read-to-write window to close.
     */
    public function test_an_admin_save_does_not_reverse_the_coins_a_redemption_paid_out(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['exchange_diamonds' => 1000]);

        // The admin opens the page. It renders coin_balance = 0.
        $payload = $this->livePayload($user->id);

        // While the page sits open, 400 coins are paid into the user's wallet.
        $this->payOut($user, 400);
        $this->assertSame(400, (int) $this->column($user->id, 'coin_balance'));

        // The admin presses save without touching anything.
        $this->save($user->id, $payload);

        $this->assertSame(400, (int) $this->column($user->id, 'coin_balance'),
            'the save rolled the payout back to the balance the page had rendered');
    }

    /**
     * An absolute balance is discarded even when nothing on the page offers to
     * send one.
     *
     * display() renders no input, but it is still a declared field, and
     * Form::prepareUpdate() writes any declared field whose column appears in
     * the request. Dropping the input alone would leave the press one
     * hand-edited POST away.
     */
    public function test_an_absolute_balance_posted_by_hand_is_discarded(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['coin_balance' => 500, 'diamond_balance' => 700]);

        $payload = $this->livePayload($user->id);
        $payload['coin_balance'] = '999999';
        $payload['diamond_balance'] = '0';

        $this->save($user->id, $payload);

        $this->assertSame(500, (int) $this->column($user->id, 'coin_balance'));
        $this->assertSame(700, (int) $this->column($user->id, 'diamond_balance'));
    }

    /**
     * The correction channel the screen exists for, in its new shape: the
     * operator says how much to move, and the database does the arithmetic
     * against the row as it finds it. The coin field is a deduction typed as a
     * positive number (Wallet 1.22.8), the others a signed amount.
     */
    public static function signedColumns(): array
    {
        return [['coin_balance', '150'], ['monthly_diamond_send', '-150'], ['total_diamond_send', '-150'], ['total_diamond_received', '-150']];
    }

    /**
     * SIGNED columns have no database stop: only the controller's `result < 0` check keeps a deduction from taking the balance
     * below zero (coins are UNSIGNED, where the database itself refuses, so they cannot prove the check).
     *
     * @dataProvider signedColumns
     */
    public function test_a_deduction_below_zero_on_a_signed_column_is_refused_and_moves_nothing(string $column, string $typed): void
    {
        $this->loginAsReportOperator();
        $user = $this->makeUser([$column => 100]);

        $payload = $this->livePayload($user->id);
        $payload[$column . '_adjustment'] = $typed;
        $payload['coin_balance_adjustment_reason'] = 'a valid correction reason';
        $this->save($user->id, $payload);

        $this->assertEquals(100, $this->column($user->id, $column), "$column went below zero");
        $this->assertSame(0, DB::table('charges')->where('user_id', $user->id)->where('charger_type', 'adjustment')->count());
    }

    /** W10/K28: a correction needs a reason; without one nothing moves and no ledger line or charges row is written. */
    public function test_an_adjustment_without_a_reason_is_refused_and_moves_nothing(): void
    {
        $this->loginAsReportOperator();
        $user = $this->makeUser(['coin_balance' => 500, 'diamond_balance' => 700]);

        foreach ([null, '', '   ', 'short'] as $reason) {
            $payload = $this->livePayload($user->id);
            $payload['coin_balance_adjustment'] = '300';
            $payload['diamond_balance_adjustment'] = '250';
            if ($reason !== null) {
                $payload['coin_balance_adjustment_reason'] = $reason;
            }
            $this->save($user->id, $payload);
        }

        $this->assertSame(500, (int) $this->column($user->id, 'coin_balance'));
        $this->assertSame(700, (int) $this->column($user->id, 'diamond_balance'));
        $this->assertSame(0, DB::table('charges')->where('user_id', $user->id)->where('charger_type', 'adjustment')->count());
    }

    public function test_an_adjustment_moves_the_balance_by_the_delta(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['coin_balance' => 500, 'diamond_balance' => 700]);

        $payload = $this->livePayload($user->id);
        $payload['coin_balance_adjustment'] = '300';
        $payload['diamond_balance_adjustment'] = '-250';   // an admin adds coins only (owner 11-13): a diamond column is only ever deducted
        $payload['coin_balance_adjustment_reason'] = 'a valid correction reason';

        $this->save($user->id, $payload);

        $this->assertSame(200, (int) $this->column($user->id, 'coin_balance'));
        $this->assertSame(450, (int) $this->column($user->id, 'diamond_balance'));
    }

    /**
     * A delta is correct across the gap an absolute value is not.
     *
     * Same interleaving as the money-press test, but with an intentional
     * correction in flight: the admin deducts 100 on a page that rendered
     * coin_balance=0, a 400-coin payout lands first, and the result is 300 - the payout
     * kept, the correction applied - rather than either one erasing the other.
     */
    public function test_an_adjustment_survives_a_payout_that_lands_while_the_page_is_open(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['exchange_diamonds' => 1000]);

        $payload = $this->livePayload($user->id);
        $payload['coin_balance_adjustment'] = '100';
        $payload['coin_balance_adjustment_reason'] = 'a valid correction reason';

        $this->payOut($user, 400);

        $this->save($user->id, $payload);

        $this->assertSame(300, (int) $this->column($user->id, 'coin_balance'));
    }

    /**
     * The balance the refusal judged is the balance the write would have
     * landed on, because both sit inside one transaction behind FOR UPDATE.
     *
     * It matters beyond tidiness on this form: `coins`
     * is BIGINT UNSIGNED, so an unguarded negative delta is a MySQL
     * error rather than a wrong number.
     */
    public function test_a_deduction_below_zero_is_refused_and_moves_nothing(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['coin_balance' => 100, 'diamond_balance' => 100]);

        $payload = $this->livePayload($user->id);
        $payload['coin_balance_adjustment'] = '50';
        $payload['diamond_balance_adjustment'] = '-4000';
        $payload['coin_balance_adjustment_reason'] = 'a valid correction reason';

        $this->save($user->id, $payload);

        $this->assertSame(100, (int) $this->column($user->id, 'diamond_balance'),
            'the impossible deduction was refused');
        $this->assertSame(100, (int) $this->column($user->id, 'coin_balance'),
            'and the deduction beside it did not land on its own');
    }

    /**
     * Whole-unit columns stay whole. `coin_balance`, `coins` and the diamond
     * counters are integers in MySQL; the old decimal() field accepted
     * fractions and silently truncated them.
     */
    public function test_a_fractional_adjustment_to_a_whole_unit_column_is_refused(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['coin_balance' => 100]);

        $payload = $this->livePayload($user->id);
        $payload['coin_balance_adjustment'] = '10.5';
        $payload['coin_balance_adjustment_reason'] = 'a valid correction reason';

        $this->save($user->id, $payload);

        $this->assertSame(100, (int) $this->column($user->id, 'coin_balance'));
    }

    /** The genuinely fractional columns still take fractions (old_usd: DECIMAL, the agencies' own column). */
    public function test_a_fractional_adjustment_is_accepted_on_a_fractional_column(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['old_usd' => 10.0]);

        $payload = $this->livePayload($user->id);
        $payload['old_usd_adjustment'] = '-2.5';   // a dollar figure is only ever deducted (owner 11-14)
        $payload['coin_balance_adjustment_reason'] = 'a valid correction reason';

        $this->save($user->id, $payload);

        $this->assertSame(7.5, (float) $this->column($user->id, 'old_usd'));
    }

    // ---- family 1: the three runtime-owned columns -------------------------

    /**
     * remember_token survives a save.
     *
     * Not a race - unconditional. The column is in User::$hidden, so
     * laravel-admin never receives a value for it and renders an EMPTY input
     * no matter what the row holds. Every save by every admin wrote NULL over
     * an authentication column.
     */
    public function test_a_save_does_not_wipe_remember_token(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['remember_token' => 'keep-me']);

        $this->save($user->id, $this->livePayload($user->id));

        $this->assertSame('keep-me', $this->column($user->id, 'remember_token'));
    }

    /** The same hole pointing the other way: a hand-edited POST plants a token. */
    public function test_remember_token_cannot_be_planted_by_hand(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['remember_token' => 'keep-me']);

        $payload = $this->livePayload($user->id);
        $payload['remember_token'] = 'planted-by-an-operator';

        $this->save($user->id, $payload);

        $this->assertSame('keep-me', $this->column($user->id, 'remember_token'));
    }

    /**
     * The detail screen stops printing the credential.
     *
     * Show::field() reads the property directly, so $hidden does not apply and
     * this screen had been showing remember_token to every operator who can
     * open it - the opposite of what $hidden is there for.
     */
    public function test_the_detail_screen_does_not_print_remember_token(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser();
        DB::table('users')->where('id', $user->id)->update(['remember_token' => 'a-real-credential']);

        $response = $this->get('/admin/report_user/' . $user->id);

        $response->assertOk();
        $response->assertDontSee('a-real-credential');
    }

    /**
     * family_id mirrors the family_users pivot and is not the record. Every
     * legitimate change writes both sides in one place; a bare number here
     * moves the mirror alone, leaving a user displaying a family they have no
     * row in.
     */
    public function test_a_save_does_not_restore_a_family_the_user_left(): void
    {
        $this->loginAsReportOperator();

        $user = $this->makeUser(['family_id' => 77]);

        $payload = $this->livePayload($user->id);

        DB::table('users')->where('id', $user->id)->update(['family_id' => 0]);

        $this->save($user->id, $payload);

        $this->assertSame(0, (int) $this->column($user->id, 'family_id'));
    }
}
