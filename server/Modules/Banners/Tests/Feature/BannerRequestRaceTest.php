<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Real multi-process contention on MariaDB for the banner request decisions (rows committed, removed in tearDown). */
final class BannerRequestRaceTest extends TestCase
{
    use \Modules\Banners\Tests\OpensTheHomeTabs;

    private array $f = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheHomeTabs();

        if (! \Illuminate\Support\Facades\Schema::hasColumn('admin_users', 'country_id')) {
            $this->markTestSkipped('the paid banner requests of the country accounts need the country features (admin_positions)');
        }
        $c = DB::table('countries')->insertGetId(['name' => 'YC' . uniqid(), 'e_name' => 'YC', 'coins' => 1000, 'phone_code' => '000', 'language' => 'en', 'iso' => 'Y-' . uniqid(), 'iso3' => 'Y3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0']);
        $mgr = DB::table('admin_users')->insertGetId(['email' => 'yc-m-' . uniqid(), 'password' => 'x', 'name' => 'YCM', 'type' => 'country', 'country_id' => $c, 'di' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $adm = DB::table('admin_users')->insertGetId(['email' => 'yc-a-' . uniqid(), 'password' => 'x', 'name' => 'YCA', 'created_at' => now(), 'updated_at' => now()]);
        if (! DB::table('users')->where('id', $mgr)->exists()) {
            DB::table('users')->insert(['id' => $mgr, 'name' => 'YCFK', 'email' => 'yc' . uniqid() . '@e.test', 'password' => 'x', 'uid' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        }
        $b = DB::table('home_carousels')->insertGetId(['created_at' => now(), 'updated_at' => now(), 'enable' => 1, 'img' => '', 'type' => 'normal', 'input' => 0]);
        DB::table('banner_country')->insert(['home_carousel_id' => $b, 'country_id' => $c, 'created_at' => now(), 'updated_at' => now()]);
        $this->f = compact('c', 'mgr', 'adm', 'b');
    }

    protected function tearDown(): void
    {
        $f = $this->f;
        DB::table('superadmin_banner_requests')->where('home_carousel_id', $f['b'])->delete();
        DB::table('charges')->where('user_id', $f['c'])->where('user_type', 'country')->delete();
        DB::table('home_carousel_displays')->where('home_carousel_id', $f['b'])->delete();
        DB::table('banner_country')->where('home_carousel_id', $f['b'])->delete();
        DB::table('home_carousels')->where('id', $f['b'])->delete();
        DB::table('countries')->where('id', $f['c'])->delete();
        DB::table('admin_users')->whereIn('id', [$f['mgr'], $f['adm']])->delete();
        DB::table('users')->where('id', $f['mgr'])->where('name', 'YCFK')->delete();
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    /** @return list<string> */
    private function race(array $modes, array $extra = []): array
    {
        $args = json_encode(array_merge(['c' => $this->f['c'], 'mgr' => $this->f['mgr'], 'adm' => $this->f['adm'], 'b' => $this->f['b']], $extra));
        $start = microtime(true) + 9;
        $procs = [];
        foreach ($modes as $mode) {
            $p = new Process([PHP_BINARY, dirname(__DIR__, 4) . '/Modules/Banners/Tests/Feature/Banners/Support/request_race_worker.php', $mode, (string) $start, $args], base_path(), [
                'APP_ENV' => 'testing', 'DB_DATABASE' => (string) DB::connection()->getDatabaseName(), 'QUEUE_CONNECTION' => 'sync',
                'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'TELESCOPE_ENABLED' => 'false',
            ], null, 150);
            $p->start();
            $procs[] = [$mode, $p];
        }
        $out = [];
        foreach ($procs as [$mode, $p]) {
            $p->wait();
            $out[] = $mode . ':' . trim($p->getOutput()) . (trim($p->getErrorOutput()) !== '' ? ' ERR ' . substr(trim($p->getErrorOutput()), 0, 150) : '');
        }

        return $out;
    }

    private function coins(): int
    {
        return (int) DB::table('countries')->where('id', $this->f['c'])->value('coins');
    }

    private function filed(): int
    {
        return (int) DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $this->f['mgr'], 'home_carousel_id' => $this->f['b'], 'coins_deducted' => 10, 'status' => 'pending', 'notes' => 'display_qa_strip_a', 'hours' => 1,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => $this->f['c'], 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_approve_and_reject_race_gives_one_decision_one_outcome_and_no_coin_moves_either_way(): void
    {
        $r = $this->filed();
        DB::table('countries')->where('id', $this->f['c'])->update(['coins' => 990]); // it was paid
        $out = $this->race(['approve', 'reject', 'approve', 'reject', 'approve', 'reject'], ['r' => $r]);
        $row = DB::table('superadmin_banner_requests')->where('id', $r)->first();
        $this->assertSame(1, count(array_filter($out, fn ($o) => str_contains($o, ':APPROVED') || str_contains($o, ':REJECTED'))), implode(' | ', $out));
        if ($row->status === 'approved') {
            $this->assertSame(990, $this->coins());
            $this->assertSame(1, DB::table('home_carousel_displays')->where('home_carousel_id', $this->f['b'])->count());
        } else {
            $this->assertSame('rejected', $row->status);
            $this->assertSame(990, $this->coins(), 'a rejection gives nothing back');
            $this->assertSame(0, DB::table('charges')->where('user_id', $this->f['c'])->where('user_type', 'country')->count());
            $this->assertSame(0, DB::table('home_carousel_displays')->where('home_carousel_id', $this->f['b'])->count());
        }
    }
}
