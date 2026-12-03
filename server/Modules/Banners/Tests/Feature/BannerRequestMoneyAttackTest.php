<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use App\Models\Admin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Banners\Events\BannerRequestRejected;
use Modules\Banners\Services\BannerRequestDecisions;
use Tests\Feature\Regression\RegressionTestCase;

/** The money and permission attacks on banner placement requests (adversarial review): every write door, every replay, and the owner's rule that a rejection gives no coin back. Local DB only. */
final class BannerRequestMoneyAttackTest extends RegressionTestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    use \Modules\AdminPositions\Tests\Support\OpensEntityStopSwitches;

    private int $country;
    private int $acct;
    private int $banner;

    protected function tearDown(): void
    {
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();

        if (! \Nwidart\Modules\Facades\Module::isEnabled('AdminPositions')) {
            $this->markTestSkipped('the paid banner requests are the country feature (admin_positions): it is not installed');
        }
        if (! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped('the paid banner requests of the country accounts need the country features (admin_positions)');
        }
        $this->openEntityStopSwitches();
        $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);

        $this->country = $this->mkCountry(100000);
        $this->acct = max(((int) DB::table('users')->max('id')) + 1000, ((int) DB::table('admin_users')->max('id')) + 1000);
        DB::table('users')->insert(['id' => $this->acct, 'name' => 'Y-user', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_users')->insert(['id' => $this->acct, 'email' => 'y-c-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Y-country', 'type' => 'country', 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);
        $this->banner = DB::table('home_carousels')->insertGetId(['img' => 'q.png', 'type' => 'normal', 'input' => 0, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()]);

        DB::table('banner_country')->insert(['home_carousel_id' => $this->banner, 'country_id' => $this->country, 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs(Admin::findOrFail($this->acct), 'admin');
        Cache::flush();
    }

    private function mkCountry(int $coins): int
    {
        $row = ['name' => 'Y-C-' . uniqid(), 'e_name' => 'Y-C', 'coins' => $coins, 'created_at' => now(), 'updated_at' => now()];
        foreach (['phone_code' => '000', 'language' => 'en', 'iso' => 'Y-' . uniqid(), 'iso3' => 'Y3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0'] as $c => $v) {
            if (Schema::hasColumn('countries', $c)) {
                $row[$c] = $v;
            }
        }

        return DB::table('countries')->insertGetId($row);
    }

    private function platformAdmin(): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'y-adm-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Y-admin', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::findOrFail($id);
    }

    private function employee(string ...$slugs): Admin
    {
        $id = DB::table('admin_users')->insertGetId(['email' => 'y-emp-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Y-emp', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        foreach ($slugs as $slug) {
            $pid = DB::table('admin_permissions')->where('slug', $slug)->value('id')
                ?? DB::table('admin_permissions')->insertGetId(['name' => $slug, 'slug' => $slug, 'created_at' => now(), 'updated_at' => now()]);
            DB::table('admin_user_permissions')->insert(['user_id' => $id, 'permission_id' => $pid, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::findOrFail($id);
    }

    private function coins(?int $country = null): int
    {
        return (int) DB::table('countries')->where('id', $country ?? $this->country)->value('coins');
    }

    private function req(int $id): object
    {
        return DB::table('superadmin_banner_requests')->where('id', $id)->first();
    }

    private function refunds(int $request): array
    {
        // the table of the old refunds stays (nothing writes to it any more): a rejection must leave it as it was
        return Schema::hasTable('country_banner_refunds') ? DB::table('country_banner_refunds')->where('request_id', $request)->orderBy('paid_round')->pluck('coins', 'paid_round')->all() : [];
    }

    private function decider(): int
    {
        return (int) DB::table('admin_users')->insertGetId(['email' => 'y-dec-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'Y-D', 'created_at' => now(), 'updated_at' => now()]);
    }

    /** a paid request as the ones that are still on a server: the payer took the coins (10 an hour), then filed through the port */
    private function file(string $field = 'display_qa_strip_a', int $hours = 1): int
    {
        $price = 10 * $hours;
        DB::table('countries')->where('id', $this->country)->decrement('coins', $price);

        return app(\Modules\Banners\Contracts\BannerMarketplace::class)->file($this->banner, $this->acct, 'Y-country', $field, $hours, $price, 'country', $this->country);
    }

    private function reject(int $r): ?object
    {
        return app(BannerRequestDecisions::class)->reject($r, $this->decider(), 'Y-D');
    }

    // ---------------------------------------------------------------- point 1: form display only, reopen = new round

    public function test_every_write_door_of_the_requests_screen_is_closed_and_changes_nothing(): void
    {
        $r = $this->file();
        $this->reject($r);
        $before = (array) $this->req($r);
        $rowsBefore = DB::table('superadmin_banner_requests')->count();
        $coinsBefore = $this->coins();

        foreach ([$this->employee('create-country-banners', 'edit-country-banners', 'delete-country-banners', 'country-banners'), $this->platformAdmin()] as $actor) {
            $this->app['auth']->forgetGuards();
            $h = ['X-Requested-With' => 'XMLHttpRequest'];
            $codes = [
                'store' => $this->actingAs($actor, 'admin')->withHeaders($h)->post('/admin/country-banner-requests', ['user_id' => $this->acct, 'home_carousel_id' => $this->banner, 'coins_deducted' => 1000000, 'status' => 'pending', 'notes' => 'display_qa_strip_a'])->getStatusCode(),
                'update' => $this->actingAs($actor, 'admin')->withHeaders($h)->put('/admin/country-banner-requests/' . $r, ['status' => 'pending', 'coins_deducted' => 99999, 'paid_round' => 9])->getStatusCode(),
                'patch' => $this->actingAs($actor, 'admin')->withHeaders($h)->patch('/admin/country-banner-requests/' . $r, ['status' => 'pending'])->getStatusCode(),
                'update_post_spoof' => $this->actingAs($actor, 'admin')->withHeaders($h)->post('/admin/country-banner-requests/' . $r, ['_method' => 'PUT', 'status' => 'pending'])->getStatusCode(),
                'delete' => $this->actingAs($actor, 'admin')->withHeaders($h)->delete('/admin/country-banner-requests/' . $r)->getStatusCode(),
                'create' => $this->actingAs($actor, 'admin')->get('/admin/country-banner-requests/create')->getStatusCode(),
                'edit' => $this->actingAs($actor, 'admin')->get('/admin/country-banner-requests/' . $r . '/edit')->getStatusCode(),
            ];
            foreach ($codes as $name => $code) {
                $this->assertContains($code, [404, 403, 405], "$name answered $code");
            }
        }

        $this->assertEquals($before, (array) $this->req($r), 'the rejected request was edited');
        $this->assertSame($rowsBefore, DB::table('superadmin_banner_requests')->count());
        $this->assertSame($coinsBefore, $this->coins());
    }

    // ---------------------------------------------------------------- no refund at all (owner 2026-11-12)

    private function ledgerLines(): int
    {
        $n = DB::table('charges')->where('user_id', $this->country)->where('user_type', 'country')->count();
        foreach (['coin_ledger', 'country_banner_refunds'] as $table) {
            if (Schema::hasTable($table)) {
                $n += DB::table($table)->count();
            }
        }

        return $n;
    }

    public function test_a_rejection_gives_nothing_back_and_every_replay_is_inert(): void
    {
        $start = $this->coins();
        $lines = $this->ledgerLines();
        $r = $this->file('display_qa_strip_a', 3); // 30
        $this->assertSame($start - 30, $this->coins());
        $this->reject($r);
        $this->assertSame($start - 30, $this->coins(), 'the 30 paid coins stay paid: a rejection refunds nothing');
        $this->assertSame([], $this->refunds($r));
        $this->assertSame($lines, $this->ledgerLines(), 'and writes no ledger line');
        $this->assertSame(0, DB::table('jobs')->count(), 'and queues no job');

        // the same event again (a duplicate delivery): still nothing
        $x = $this->req($r);
        event(new BannerRequestRejected($r, $this->banner, $this->acct, 30, 3, 'display_qa_strip_a', 1, 'D', (string) $x->decided_at, 1, 'country', $this->country));
        $this->assertSame($start - 30, $this->coins());
        $this->assertSame($lines, $this->ledgerLines());
    }

    public function test_whatever_a_rejected_rows_say_nothing_is_ever_paid_to_anybody(): void
    {
        $start = $this->coins();
        $other = $this->mkCountry(0);
        $lines = $this->ledgerLines();
        $mk = fn (int $coins, array $more = []) => DB::table('superadmin_banner_requests')->insertGetId(array_merge(['user_id' => $this->acct, 'home_carousel_id' => $this->banner, 'coins_deducted' => $coins, 'status' => 'pending', 'notes' => 'display_qa_strip_a', 'hours' => 1, 'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => $this->country, 'created_at' => now(), 'updated_at' => now()], $more));

        // a paid one, a free one, a hand-edited negative one, one whose payer is another country, one whose payer type nobody knows
        foreach ([$mk(50), $mk(0), $mk(-500), $mk(40, ['payer_id' => $other]), $mk(40, ['payer_type' => 'region', 'payer_id' => $other]), $mk(40, ['payer_type' => 'user'])] as $r) {
            $this->reject($r);
        }

        $this->assertSame($start, $this->coins());
        $this->assertSame(0, $this->coins($other));
        $this->assertSame($lines, $this->ledgerLines());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_the_country_the_account_moved_to_gets_nothing_and_neither_does_the_payer(): void
    {
        $start = $this->coins();
        $r = $this->file(); // paid by $this->country, 10
        $other = $this->mkCountry(0);
        DB::table('admin_users')->where('id', $this->acct)->update(['country_id' => $other]);
        $this->reject($r);
        $this->assertSame($start - 10, $this->coins(), 'the payer is not refunded');
        $this->assertSame(0, $this->coins($other), 'the country the account moved to got nothing');
    }

    public function test_approved_or_pending_moves_no_coin_and_a_decision_is_final(): void
    {
        $start = $this->coins();
        $r = $this->file();
        $this->assertNotNull(app(BannerRequestDecisions::class)->approve($r, $this->decider(), 'Y-D'));
        $this->assertNull($this->reject($r), 'reject after approve');
        $this->assertNull(app(BannerRequestDecisions::class)->approve($r, $this->decider(), 'Y-D'));
        $this->assertSame($start - 10, $this->coins());
        $this->assertSame([], $this->refunds($r));
        $this->assertSame('approved', $this->req($r)->status);
    }

    public function test_the_controller_refuses_writes_and_its_form_is_display_only(): void
    {
        $r = $this->file();
        $ctl = app(\Modules\Banners\Admin\Controllers\BannerRequestController::class);
        foreach ([fn () => $ctl->store(), fn () => $ctl->update($r)] as $call) {
            try {
                $call();
                $this->fail('a write door of the requests controller answered');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(404, $e->getStatusCode());
            }
        }
        $form = (fn () => $this->form())->call($ctl);
        $kinds = collect($form->builder()->fields())->mapWithKeys(fn ($f) => [$f->column() => class_basename($f)])->all();
        foreach ($kinds as $col => $kind) {
            if ($col === '__required_on_create') { continue; }
            $this->assertSame('Display', $kind, "$col is typed in");
        }
    }
}
