<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * What the four admin user forms are allowed to do to `users.coin_balance`.
 *
 * 94a3b5df ranked these screens as the largest remaining absolute writer of the
 * column and described them as an eraser: an admin opens a user page, saves half
 * an hour later, and the save puts the balance the page had rendered back over
 * everything that happened in between. Driven against the real routes with the
 * real rendered payload, that is not what they do, and the difference matters
 * because it changes the fix:
 *
 *   * admin/users declares no `coin_balance` field at all. Form::prepareUpdate() only
 *     writes DECLARED fields, so the column never reached the UPDATE - not from
 *     a normal save and not from a hand-built one. The
 *     `if ($form->oldCoinBalance != $oldCoinBalance) { $form->coin_balance = $oldCoinBalance; }` line
 *     the brief pointed at was dead code for `coin_balance`.
 *
 *   * admin/free-users, admin/family-users and the country/region agency
 *     portals do declare it - and render it disable()d, so no browser posts it
 *     and a routine save leaves the balance alone. Measured: 1000, a 100-coin
 *     spend while the page sat open, one untouched save -> 900. The spend
 *     survived.
 *
 * The hole they actually had is the other half of that sentence. `disabled` is
 * markup; it stops the browser, not the request. A PUT carrying coin_balance=999999 on a
 * page whose rendered balance was still current set the balance to 999999 -
 * no ledger row, no lock, no arithmetic, an absolute assignment from the
 * request body. And because User::boot() raises new_gift whenever coin_balance rises, the
 * victim's client also lit up the gift badge.
 *
 * The staleness check is what stopped the crafted value on a page that had gone
 * out of date: it replaced the posted figure with the one form() had just read.
 * That looks like a second absolute write with a window of its own, and it was
 * measured for one - there is none. It writes back the number the request had
 * already loaded into the model, so Eloquent finds the attribute clean and the
 * column never reaches the UPDATE; a credit committing mid-save survives it.
 * Saying so matters, because it is the reason the check could be removed rather
 * than replaced.
 *
 * The fix is Form::ignore('coin_balance'), not a delta and not an optimistic WHERE.
 * Neither of those applies here: the field is disabled on every one of these
 * screens, so there is no admin intent to preserve or to refuse. Coins are
 * corrected from the Users Setting screen, which carries the delta field.
 *
 * The concurrency is real - a second PDO handle that commits before the save
 * writes, the same shape as tests/Feature/Wallet/DiAtomicWritesTest.php - so no
 * transaction trait here: a wrapped test would hide its own rows from the other
 * connection.
 */
class AdminFormDiWriteTest extends TestCase
{
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    private static ?string $passwordHash = null;

    private static ?string $email = null;

    /**
     * The four screens, by the route prefix each one is mounted at.
     *
     * The agency portal appears once: Region and Country are the same form()
     * out of Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyUserPortalTrait, and
     * RegionCountryDedupTraitGuardTest is what keeps them that way.
     */
    private const SCREENS = [
        'admin/users'        => 'platform users',
        'admin/free-users'   => 'free users',
        'country/ag/users'   => 'country agency users',
    ];

    /**
     * The screens of SCREENS, each one there (the control: a missing route would measure nothing). admin/family-users is not one of them: the
     * family feature's list is read-only, its edit answers 404 on purpose.
     *
     * @return array<string, string>
     */
    private function screens(): array
    {
        foreach (['admin.users.edit', 'admin.free-users.edit', 'country.agency.users.edit'] as $route) {
            $this->assertTrue(\Illuminate\Support\Facades\Route::has($route), "the control: {$route} is there");
        }

        return self::SCREENS;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->rememberTheDatabase();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('The admin forms need the MySQL schema.');
        }

        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');

        parent::tearDown();
    }

    // ------------------------------------------------------------------
    // Getting onto each screen.
    // ------------------------------------------------------------------

    /**
     * All four forms gate the coin field on `Admin::user()->id` being 1 or 2,
     * so an actor built with any other id renders a page with no `coin_balance` on it and
     * every assertion here would pass against a form that was never under test.
     */
    private function signIn(string $type, ?int $countryId = null): void
    {
        DB::table('admin_users')->where('id', 1)->delete();

        DB::table('admin_users')->insert([
            'id'         => 1,
            // ONE e-mail and ONE hash for every sign-in of this class: the panel binds the session to the e-mail and to the password digest of
            // the account that opened it (PanelSessionBinding), and openScreen() signs in again for each screen with the same session
            'email'   => (self::$email ??= 'qa-adminform-' . uniqid()),
            'password'   => (self::$passwordHash ??= bcrypt('x')),
            'name'       => 'QA-AdminForm',
            'type'       => $type,
            'country_id' => $countryId ?? 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $roleId = $this->adminRoleId('administrator');

        DB::table('admin_role_users')->insertOrIgnore([
            'role_id' => $roleId, 'user_id' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $permissionId = DB::table('admin_permissions')->insertGetId([
            'name'        => 'All permission ' . uniqid(),
            'slug'        => '*-' . uniqid(),
            'http_method' => '', 'http_path' => '*',
            'created_at'  => now(), 'updated_at' => now(),
        ]);

        DB::table('admin_role_permissions')->insert([
            'role_id' => $roleId, 'permission_id' => $permissionId,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs(Admin::find(1), 'admin');
    }

    /**
     * Sign in for one screen and return a user that screen will open.
     *
     * The portal is the fussy one: its actor must hold the country portal type
     * (EnsureAdminPortalType), the agency feature must be on
     * (WebAgencyFeatureEnable), and authorizeUser() 404s anything that is not a
     * host inside the actor's own country. is_host is forced with a raw UPDATE
     * because creating the user with type_user=1 does not set it.
     */
    private function openScreen(string $screen, int $balance): User
    {
        $countryId = (int) (DB::table('countries')->value('id') ?: DB::table('countries')->insertGetId([
            'name' => 'QA', 'e_name' => 'QA', 'created_at' => now(), 'updated_at' => now(),
        ]));

        $portal = $screen === 'country/ag/users';

        $this->signIn($portal ? 'country' : 'employee', $countryId);

        if ($portal) {
            Cache::put('host_agency', 1);
        }

        $user = User::factory()->create([
            'uid'       => (string) random_int(10000000, 99999999),
            'type_user'  => $portal ? 1 : 0,
            'agency_id'  => 0,
            'country_id' => $countryId,
            'coin_balance'         => $balance,
            'new_gift'   => 0,
            // a phone of its own: where the phone sign-in is installed it is required on the shared lists' form (login_phone), and the
            // payload is what the page shows
            'phone'      => '+2011' . random_int(10000000, 99999999),
        ]);

        DB::table('users')->where('id', $user->id)->update([
            'is_host'  => $portal ? 1 : 0,
            'new_gift' => 0,
        ]);

        return $user;
    }

    /**
     * The payload the admin's browser would actually send: every enabled input
     * the edit page rendered, at the value it rendered. Scraped rather than
     * hand-built, because the set of fields differs per screen and a
     * hand-built body tests a request no admin ever sends.
     */
    private function payload(string $screen, int $userId): array
    {
        $response = $this->get('/' . $screen . '/' . $userId . '/edit');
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
            // Exactly what a browser does with the coin field.
            if ($input->hasAttribute('disabled')) {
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

    private function save(string $screen, int $userId, array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->put('/' . $screen . '/' . $userId, $payload + [
            '_token'  => csrf_token(),
            '_method' => 'PUT',
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    /**
     * A gift credit committing on a genuinely separate connection.
     *
     * The default connection is deliberately NOT switched: this runs from
     * inside Form::update()'s open transaction on the request's own handle,
     * and moving that handle out from under it would change what is being
     * measured.
     */
    private function concurrentCredit(int $userId, int $amount): void
    {
        DB::connection('race')->table('users')->where('id', $userId)
            ->update(['coin_balance' => DB::raw('coin_balance + ' . $amount)]);
    }

    // ------------------------------------------------------------------
    // 1. The hole: an absolute balance in the request body.
    // ------------------------------------------------------------------

    /**
     * Measured on the original code, per screen, with the page still current:
     * free-users 999999, family-users 999999, country/ag/users 999999,
     * admin/users 1000 (it never declared the field).
     *
     * Nothing about this needs a race or a stale page. It is one PUT.
     */
    public function test_an_absolute_balance_in_the_request_body_is_discarded(): void
    {
        foreach ($this->screens() as $screen => $label) {
            $user = $this->openScreen($screen, 1000);

            $payload = $this->payload($screen, $user->id);
            $payload['coin_balance'] = '999999';

            $this->save($screen, $user->id, $payload);

            $this->assertSame(1000, $this->balance($user->id),
                $label . ': a posted absolute balance set the wallet');
            $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('new_gift'),
                $label . ': the write raised the gift badge on the way past');
        }
    }

    /**
     * And the column never appears in the statement at all.
     *
     * The balance assertion above is satisfied by a write that happens to land
     * on the same number; this one is not. It is also what fails if someone
     * re-enables the input, swaps disable() for display(), or adds the field to
     * admin/users - none of which the balance assertion would notice on a
     * quiet row.
     */
    public function test_the_balance_column_is_never_in_the_update_statement(): void
    {
        foreach ($this->screens() as $screen => $label) {
            $user = $this->openScreen($screen, 1000);

            $payload = $this->payload($screen, $user->id);
            $payload['coin_balance'] = '4242';
            $payload['name'] = 'karim-sql-probe';

            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->save($screen, $user->id, $payload);
            $queries = DB::getQueryLog();
            DB::disableQueryLog();

            foreach ($queries as $query) {
                if (stripos($query['query'], 'update `users`') === false) {
                    continue;
                }

                $this->assertStringNotContainsString('`coin_balance`', $query['query'],
                    $label . ': the save wrote the balance column - ' . $query['query']);
            }
        }
    }

    // ------------------------------------------------------------------
    // 2. The brief's scenario, and the window inside it.
    // ------------------------------------------------------------------

    /**
     * The claim 94a3b5df carried forward: the page is a snapshot with a Save
     * button. It is not, and this pins that it stays that way.
     */
    public function test_a_routine_save_does_not_reverse_a_spend_that_landed_while_the_page_was_open(): void
    {
        foreach ($this->screens() as $screen => $label) {
            $user = $this->openScreen($screen, 1000);

            $payload = $this->payload($screen, $user->id);

            // The user spends 100 while the page sits open.
            DB::table('users')->where('id', $user->id)->update(['coin_balance' => DB::raw('coin_balance - 100')]);

            $this->save($screen, $user->id, $payload);

            $this->assertSame(900, $this->balance($user->id),
                $label . ': the save restored the balance the page had rendered');
        }
    }

    /**
     * Green before this change as well as after, and that is the finding.
     *
     * The suspicion was that `$oldCoinBalance` - read by form() at the top of the
     * PUT and written back at the bottom of it, with no lock, whenever the
     * rendered figure had gone stale - carried a window of its own: everything
     * that committed in between, and the between includes validation, image
     * uploads and relation writes, would go under it.
     *
     * It does not, for a reason worth writing down rather than re-deriving. The
     * value it writes back is the one THIS request loaded into the model a
     * moment earlier, so getDirty() finds the attribute unchanged and Eloquent
     * leaves the column out of the UPDATE entirely. A concurrent credit is
     * therefore untouched by it - 1400, on every screen, on the original code.
     *
     * The credit is injected on the `updating` event, which fires inside
     * Form::update()'s transaction immediately before the UPDATE is issued: the
     * last instant of the window, on a second connection, committed. Keeping
     * the test is the point - the old shape survived this only by accident of
     * dirty-checking, and the new one has no absolute write left to depend on
     * it.
     */
    public function test_a_credit_landing_during_the_save_survives_a_stale_page(): void
    {
        foreach ($this->screens() as $screen => $label) {
            $user = $this->openScreen($screen, 1000);

            $payload = $this->payload($screen, $user->id);
            // Something has to be dirty or Eloquent issues no UPDATE at all and
            // the injection point never comes round.
            $payload['name'] = 'karim-racing-' . $user->id;

            // The rendered balance is now out of date, which is what used to
            // arm the compensating write.
            DB::table('users')->where('id', $user->id)->update(['coin_balance' => DB::raw('coin_balance - 100')]);

            $fired = false;

            // Registered on the dispatcher rather than through User::updating()
            // so the model's own boot() hooks are left alone; the listener dies
            // with this test's application.
            Event::listen('eloquent.updating: ' . User::class, function (User $saving) use ($user, &$fired) {
                if ($fired || (int) $saving->getKey() !== (int) $user->id) {
                    return;
                }

                $fired = true;
                $this->concurrentCredit($user->id, 500);
            });

            $this->save($screen, $user->id, $payload);

            $this->assertTrue($fired, $label . ': the save never reached the UPDATE, so nothing was measured');
            $this->assertSame(1400, $this->balance($user->id),
                $label . ': 1000 - 100 spent + 500 credited; the save ate the credit');
        }
    }

    // ------------------------------------------------------------------
    // 3. The reverse risk. A fix that stops the screen working is an outage.
    // ------------------------------------------------------------------

    /** Every other field on every screen still saves. */
    public function test_an_ordinary_edit_still_saves_on_every_screen(): void
    {
        foreach ($this->screens() as $screen => $label) {
            $user = $this->openScreen($screen, 1000);

            $payload = $this->payload($screen, $user->id);
            $payload['name'] = 'karim-renamed-' . $user->id;

            $response = $this->save($screen, $user->id, $payload);

            $response->assertRedirect();
            $this->assertSame('karim-renamed-' . $user->id,
                DB::table('users')->where('id', $user->id)->value('name'),
                $label . ': the screen stopped saving');
            $this->assertSame(1000, $this->balance($user->id),
                $label . ': an ordinary edit moved the balance');
        }
    }

    /**
     * The admin can still read the balance off the three screens that showed
     * it. Taking the column out of the write path must not take it off the
     * page - that is the number the operator opened the screen for.
     */
    public function test_the_coin_balance_is_still_shown_and_still_not_editable(): void
    {
        // not country/ag/users any more: the hosts form draws no coin field since agencies 1.7.9 (A4), and a portal shows no balance at all
        // (HostScreenOfAPortalShowsNoMoneyTest)
        foreach (['admin/free-users'] as $screen) {
            $user = $this->openScreen($screen, 1234);

            $html = $this->get('/' . $screen . '/' . $user->id . '/edit')->getContent();

            $this->assertSame(1, preg_match_all('/<input[^>]*name="coin_balance"[^>]*>/', $html, $found),
                $screen . ': the coin field disappeared from the page');
            $this->assertStringContainsString('1234', $found[0][0],
                $screen . ': the coin field no longer shows the balance');
            $this->assertStringContainsString('disabled', $found[0][0],
                $screen . ': the coin field is editable again');
        }
    }
}
