<?php

namespace Modules\AgencyApp\Tests\Feature\Admin;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * What the Hosts screen of the agency section (admin/ag/users) is allowed to do
 * to `users.coin_balance`.
 *
 * 1b2d155e closed this hole on the four screens it owned and named this one as
 * still open, by file and line:
 * AgencyControllers/UserController.php:533 declares the coin field and renders
 * it `disable($form->isEditing())`, and :572 carries the same staleness
 * write-back. `disabled` is markup - it stops the browser, not the request.
 * Form::prepareUpdate() writes every DECLARED field whose column turns up in
 * the body, so a PUT carrying coin_balance=999999 against a page whose rendered balance
 * was still current set the balance to 999999: no lock, no delta, no row in
 * `user_coin_logs`, and User::boot() raised `new_gift` on the way past, so the
 * victim's client lit a gift badge for a gift that never existed. Measured on
 * this screen before the fix, exactly as on the other four.
 *
 * The staleness write-back at :572 is not a second window. It puts back the
 * value THIS request loaded into the model seconds earlier, so getDirty() finds
 * the attribute clean and the column never enters the UPDATE; a credit
 * committing mid-save survives it. That is why it could be deleted rather than
 * replaced, and test_a_credit_landing_during_the_save_survives_a_stale_page is
 * green on both sides of the change to say so.
 *
 * The fix is Form::ignore('coin_balance'), the same one 1b2d155e applied: the name is
 * stripped in Form::prepare(), ahead of every saving() hook, so no crafted body
 * can reach the UPDATE. Not a delta and not an optimistic WHERE - the input is
 * disabled on this screen, so there is no admin intent to preserve or to
 * refuse, and coin corrections are made from the Users Setting screen.
 *
 * This is a live agency-portal screen, so the reverse risk is tested as hard as
 * the hole: an ordinary edit must still save, and the balance must still be
 * readable on the page (ignore() also suppresses the fill, which is why the
 * value is placed on the field directly).
 *
 * A second PDO handle commits inside the save's own transaction, so no
 * transaction trait here: a wrapped test hides its rows from the other
 * connection.
 */
class AgencyUserDiWriteTest extends TestCase
{
    use \Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
    use ProvisionsAdminRbac;

    private const SCREEN = 'admin/ag/users';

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

    /**
     * The form gates the coin field on `Admin::user()->id` being 1 or 2, so an
     * actor with any other id renders a page with no `coin_balance` on it and every
     * assertion below would pass against a form that was never under test.
     */
    private function signIn(): void
    {
        DB::table('admin_users')->where('id', 1)->delete();

        DB::table('admin_users')->insert([
            'id'         => 1,
            'email'   => 'qa-agencyuser-' . uniqid(),
            'password'   => bcrypt('x'),
            'name'       => 'QA-AgencyUser',
            'type'       => 'employee',
            'country_id' => 0,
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
     * Sign in and return a host this screen will open.
     *
     * The whole `ag` group sits behind WebAgencyFeatureEnable, which reads the
     * `host_agency` cache key and 403s when it is off.
     */
    private function openScreen(int $balance): User
    {
        $this->signIn();

        Cache::put('host_agency', 1);

        $countryId = (int) (DB::table('countries')->value('id') ?: DB::table('countries')->insertGetId([
            'name' => 'QA', 'e_name' => 'QA', 'created_at' => now(), 'updated_at' => now(),
        ]));

        $user = User::factory()->create([
            'uid'       => (string) random_int(10000000, 99999999),
            'type_user'  => 1,
            'agency_id'  => 0,
            'country_id' => $countryId,
            'coin_balance'         => $balance,
            'new_gift'   => 0,
        ]);

        // type_user=1 does not set is_host, and this is the hosts roster.
        DB::table('users')->where('id', $user->id)->update([
            'is_host'  => 1,
            'new_gift' => 0,
        ]);
        // a server with the phone login draws a required Phone field: the account has one, as a real one does (the CI database has every feature)
        if (\App\Support\UserColumns::has('phone')) {
            DB::table('users')->where('id', $user->id)->update(['phone' => '+2010' . random_int(10000000, 99999999)]);
        }

        return $user;
    }

    /**
     * The payload the admin's browser would actually send: every enabled input
     * the edit page rendered, at the value it rendered. Scraped, not
     * hand-built - a hand-built body tests a request no admin ever sends.
     */
    private function payload(int $userId): array
    {
        $response = $this->get('/' . self::SCREEN . '/' . $userId . '/edit');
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

    private function save(int $userId, array $payload): \Illuminate\Testing\TestResponse
    {
        return $this->put('/' . self::SCREEN . '/' . $userId, $payload + [
            '_token'  => csrf_token(),
            '_method' => 'PUT',
        ]);
    }

    private function balance(int $userId): int
    {
        return (int) DB::table('users')->where('id', $userId)->value('coin_balance');
    }

    // ------------------------------------------------------------------
    // 1. The hole: an absolute balance in the request body.
    // ------------------------------------------------------------------

    /** Measured on the original code: 999999, and the gift badge lit with it. */
    public function test_an_absolute_balance_in_the_request_body_is_discarded(): void
    {
        $user = $this->openScreen(1000);

        $payload = $this->payload($user->id);
        $payload['coin_balance'] = '999999';

        $this->save($user->id, $payload);

        $this->assertSame(1000, $this->balance($user->id),
            'a posted absolute balance set the wallet');
        $this->assertSame(0, (int) DB::table('users')->where('id', $user->id)->value('new_gift'),
            'the write raised the gift badge on the way past');
    }

    /**
     * And the column never appears in the statement at all.
     *
     * The balance assertion above is satisfied by a write that happens to land
     * on the same number; this one is not. It is also what fails if someone
     * re-enables the input or swaps disable() for something else.
     */
    public function test_the_balance_column_is_never_in_the_update_statement(): void
    {
        $user = $this->openScreen(1000);

        $payload = $this->payload($user->id);
        $payload['coin_balance']   = '4242';
        $payload['name'] = 'karim-sql-probe';

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->save($user->id, $payload);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        foreach ($queries as $query) {
            if (stripos($query['query'], 'update `users`') === false) {
                continue;
            }

            $this->assertStringNotContainsString('`coin_balance`', $query['query'],
                'the save wrote the balance column - ' . $query['query']);
        }
    }

    // ------------------------------------------------------------------
    // 2. What the deleted staleness write-back was and was not doing.
    // ------------------------------------------------------------------

    /**
     * Green before this change as well as after, and that is the finding.
     *
     * :571-573 read the balance at the top of the PUT and wrote it back at the
     * bottom whenever the rendered figure had gone stale, with no lock - which
     * looks like a window of its own. It is not: the value is the one this
     * request already loaded into the model, so Eloquent leaves the column out
     * of the UPDATE and a concurrent credit is untouched.
     *
     * The credit is injected on `updating`, which fires inside Form::update()'s
     * transaction immediately before the UPDATE is issued - the last instant of
     * the window, on a second connection, committed.
     */
    public function test_a_credit_landing_during_the_save_survives_a_stale_page(): void
    {
        $user = $this->openScreen(1000);

        $payload = $this->payload($user->id);
        // Something has to be dirty or Eloquent issues no UPDATE at all and the
        // injection point never comes round.
        $payload['name'] = 'karim-racing-' . $user->id;

        // The rendered balance is now out of date, which is what used to arm
        // the compensating write.
        DB::table('users')->where('id', $user->id)->update(['coin_balance' => DB::raw('coin_balance - 100')]);

        $fired = false;

        Event::listen('eloquent.updating: ' . User::class, function (User $saving) use ($user, &$fired) {
            if ($fired || (int) $saving->getKey() !== (int) $user->id) {
                return;
            }

            $fired = true;
            DB::connection('race')->table('users')->where('id', $user->id)
                ->update(['coin_balance' => DB::raw('coin_balance + 500')]);
        });

        $this->save($user->id, $payload)->assertSessionHasNoErrors();

        $this->assertTrue($fired, 'the save never reached the UPDATE, so nothing was measured');
        $this->assertSame(1400, $this->balance($user->id),
            '1000 - 100 spent + 500 credited; the save ate the credit');
    }

    // ------------------------------------------------------------------
    // 3. The reverse risk. A fix that stops the screen working is an outage.
    // ------------------------------------------------------------------

    /** The agency portal uses this screen. Every other field still saves. */
    public function test_an_ordinary_edit_still_saves(): void
    {
        $user = $this->openScreen(1000);

        $payload = $this->payload($user->id);
        $payload['name'] = 'karim-renamed-' . $user->id;

        $response = $this->save($user->id, $payload);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertSame('karim-renamed-' . $user->id,
            DB::table('users')->where('id', $user->id)->value('name'),
            'the screen stopped saving');
        $this->assertSame(1000, $this->balance($user->id),
            'an ordinary edit moved the balance');
    }

    /**
     * The landmine 1b2d155e left flagged, disarmed.
     *
     * UserObserver::saving() used to unset BOTH phantom attributes under
     * `if (isset($user->oldCoinBalance))`, so `oldDiamoundValue` was only cleaned
     * up when its unrelated sibling happened to be present. Any body carrying
     * one without the other reached the UPDATE with a column that does not
     * exist: SQLSTATE[42S22] Unknown column 'oldDiamoundValue', a 500 - which
     * is what made the hidden `oldCoinBalance` input un-removable on all five
     * screens. Both are cleaned independently now; nothing reads either one
     * after the form's saving() hook, so this is the whole coupling.
     *
     * Every screen still posts both, so this body is the one an admin would
     * send the day somebody drops the input - the failure mode, not a new one.
     */
    public function test_the_phantom_diamond_attribute_is_cleaned_up_on_its_own(): void
    {
        $user = $this->openScreen(1000);

        $payload = $this->payload($user->id);
        unset($payload['oldCoinBalance']);
        $payload['name'] = 'karim-phantom-' . $user->id;

        $response = $this->save($user->id, $payload);

        $response->assertRedirect();
        $response->assertSessionHasNoErrors();
        $this->assertSame('karim-phantom-' . $user->id,
            DB::table('users')->where('id', $user->id)->value('name'),
            'the save died on the phantom column');
    }

    /**
     * agencies 1.7.9 (A4): the hosts form draws no coin field at all - coins enter a balance only through the charging path, with their
     * ledger line. The balance is read on the user's profile, not here.
     */
    public function test_the_hosts_form_draws_no_coin_field(): void
    {
        $user = $this->openScreen(1234);

        $html = $this->get('/' . self::SCREEN . '/' . $user->id . '/edit')->assertOk()->getContent();

        $this->assertSame(0, preg_match_all('/<input[^>]*name="(?:coin_balance|oldCoinBalance)"[^>]*>/', $html), 'a coin input is on the hosts form');
        $this->assertStringContainsString((string) $user->name, $html, 'the control: the form of the host opened');
    }
}
