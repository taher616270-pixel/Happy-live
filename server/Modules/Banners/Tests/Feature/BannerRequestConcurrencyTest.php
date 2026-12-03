<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Real contention, in separate PHP processes on the real database (a transaction around one connection proves nothing about locks).
 *
 *  - 6 admins reject the same pending request at the same moment: exactly one decision is taken and no coin moves (a rejection gives nothing back, owner 2026-11-12).
 *    The row lock in BannerRequestDecisions::reject is the only guard of the single decision, and it is the line this test exists for.
 *
 * The rows are committed (the workers must see them) and removed at the end.
 */
final class BannerRequestConcurrencyTest extends TestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    private const WORKERS = 6;

    /** @var array{c:int, mgr:int, adm:int, b:int, r:int} */
    private array $f;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();

        if (! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped('the paid banner requests of the country accounts need the country features (admin_positions)');
        }
        $c = DB::table('countries')->insertGetId(['name' => 'CC' . uniqid(), 'e_name' => 'CC', 'coins' => 0, 'phone_code' => '000', 'language' => 'en', 'iso' => 'C-' . uniqid(), 'iso3' => 'C3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0']);
        $mgr = DB::table('admin_users')->insertGetId(['email' => 'cc-m-' . uniqid(), 'password' => 'x', 'name' => 'CCM', 'type' => 'country', 'country_id' => $c, 'di' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $adm = DB::table('admin_users')->insertGetId(['email' => 'cc-a-' . uniqid(), 'password' => 'x', 'name' => 'CCA', 'created_at' => now(), 'updated_at' => now()]);
        if (! DB::table('users')->where('id', $mgr)->exists()) {
            DB::table('users')->insert(['id' => $mgr, 'name' => 'CCFK', 'email' => 'cc' . uniqid() . '@e.test', 'password' => 'x', 'uid' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        }
        $b = DB::table('home_carousels')->insertGetId(['created_at' => now(), 'updated_at' => now(), 'enable' => 0, 'img' => '', 'type' => 'normal', 'input' => 0]);
        $r = DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $mgr, 'home_carousel_id' => $b, 'coins_deducted' => 500, 'status' => 'pending', 'notes' => 'display_qa_strip_a', 'hours' => 2,
            'created_at' => now(), 'updated_at' => now(), 'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => $c,
        ]);
        $this->f = compact('c', 'mgr', 'adm', 'b', 'r');
    }

    protected function tearDown(): void
    {
        $f = $this->f;
        DB::table('superadmin_banner_requests')->where('id', $f['r'])->delete();
        DB::table('charges')->where('user_id', $f['c'])->where('user_type', 'country')->delete();
        DB::table('home_carousel_displays')->where('home_carousel_id', $f['b'])->delete();
        DB::table('home_carousels')->where('id', $f['b'])->delete();
        DB::table('countries')->where('id', $f['c'])->delete();
        DB::table('admin_users')->whereIn('id', [$f['mgr'], $f['adm']])->delete();
        DB::table('users')->where('id', $f['mgr'])->where('name', 'CCFK')->delete();
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    /** @return list<string> what each worker printed */
    private function race(string $mode): array
    {
        $f = $this->f;
        $start = microtime(true) + 8;
        $procs = [];
        for ($i = 0; $i < self::WORKERS; $i++) {
            $p = new Process([PHP_BINARY, dirname(__DIR__, 4) . '/Modules/Banners/Tests/Feature/Banners/Support/concurrency_worker.php', $mode, (string) $f['r'], (string) $start, (string) $f['adm'], (string) $f['mgr'], '1', '500', (string) $f['c']], base_path(), [
                'APP_ENV' => 'testing', 'DB_DATABASE' => (string) DB::connection()->getDatabaseName(), 'QUEUE_CONNECTION' => 'sync',
                'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'TELESCOPE_ENABLED' => 'false',
            ], null, 120);
            $p->start();
            $procs[] = $p;
        }
        $out = [];
        foreach ($procs as $p) {
            $p->wait();
            $out[] = trim($p->getOutput());
        }

        return $out;
    }

    public function test_six_simultaneous_rejections_take_one_decision_and_move_no_coin(): void
    {
        $out = $this->race('reject');

        $this->assertSame(1, count(array_filter($out, fn ($o) => $o === 'REJECTED')), implode(' | ', $out));
        $this->assertSame(self::WORKERS - 1, count(array_filter($out, fn ($o) => $o === 'TURNED_AWAY')), implode(' | ', $out));
        $this->assertSame(0, (int) DB::table('countries')->where('id', $this->f['c'])->value('coins'), 'the 500 that were paid do not come back, however many rejections');
        $this->assertSame(0, DB::table('charges')->where('user_id', $this->f['c'])->where('user_type', 'country')->count(), 'and no ledger line is written');
        $this->assertSame('rejected', DB::table('superadmin_banner_requests')->where('id', $this->f['r'])->value('status'));
    }
}
