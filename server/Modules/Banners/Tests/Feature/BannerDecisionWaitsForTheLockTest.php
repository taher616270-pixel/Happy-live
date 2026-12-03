<?php

declare(strict_types=1);

namespace Modules\Banners\Tests\Feature;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PDO;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * The row lock of a decision, taken out of the race: a second connection holds the request in the middle of the first decision (row
 * locked, status written, not committed), a real process asks for the opposite decision and has to WAIT, then find the request decided.
 * Without the lock the contender reads "pending" from its snapshot before the first commit and writes its own decision over it, and
 * the request is announced twice. The status check alone does not catch that; the lock does. Rows are committed and removed in tearDown.
 */
final class BannerDecisionWaitsForTheLockTest extends TestCase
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
        $c = DB::table('countries')->insertGetId(['name' => 'DL' . uniqid(), 'e_name' => 'DL', 'coins' => 1000, 'phone_code' => '000', 'language' => 'en', 'iso' => 'D-' . uniqid(), 'iso3' => 'D3-' . uniqid(), 'flag' => '', 'continent_name' => 'QA', 'e_continent_name' => 'QA', 'status' => '0']);
        $mgr = DB::table('admin_users')->insertGetId(['email' => 'dl-m-' . uniqid(), 'password' => 'x', 'name' => 'DLM', 'type' => 'country', 'country_id' => $c, 'di' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $adm = DB::table('admin_users')->insertGetId(['email' => 'dl-a-' . uniqid(), 'password' => 'x', 'name' => 'DLA', 'created_at' => now(), 'updated_at' => now()]);
        if (! DB::table('users')->where('id', $mgr)->exists()) {
            DB::table('users')->insert(['id' => $mgr, 'name' => 'DLFK', 'email' => 'dl' . uniqid() . '@e.test', 'password' => 'x', 'uid' => (string) random_int(1000000, 9999999), 'created_at' => now(), 'updated_at' => now()]);
        }
        $b = DB::table('home_carousels')->insertGetId(['created_at' => now(), 'updated_at' => now(), 'enable' => 1, 'img' => '', 'type' => 'normal', 'input' => 0]);
        DB::table('banner_country')->insert(['home_carousel_id' => $b, 'country_id' => $c, 'created_at' => now(), 'updated_at' => now()]);
        $r = DB::table('superadmin_banner_requests')->insertGetId([
            'user_id' => $mgr, 'home_carousel_id' => $b, 'coins_deducted' => 10, 'status' => 'pending', 'notes' => 'display_qa_strip_a', 'hours' => 1,
            'paid_round' => 1, 'payer_type' => 'country', 'payer_id' => $c, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->f = compact('c', 'mgr', 'adm', 'b', 'r');
    }

    protected function tearDown(): void
    {
        $f = $this->f;
        if ($f !== []) {
            DB::table('superadmin_banner_requests')->where('home_carousel_id', $f['b'])->delete();
            DB::table('charges')->where('user_id', $f['c'])->where('user_type', 'country')->delete();
            DB::table('home_carousel_displays')->where('home_carousel_id', $f['b'])->delete();
            DB::table('banner_country')->where('home_carousel_id', $f['b'])->delete();
            DB::table('home_carousels')->where('id', $f['b'])->delete();
            DB::table('countries')->where('id', $f['c'])->delete();
            DB::table('admin_users')->whereIn('id', [$f['mgr'], $f['adm']])->delete();
            DB::table('users')->where('id', $f['mgr'])->where('name', 'DLFK')->delete();
        }
        $this->restoreTheHomeTabs();
        parent::tearDown();
    }

    /** the connection that is in the middle of the first decision */
    private function holder(): PDO
    {
        $c = config('database.connections.' . config('database.default'));
        $pdo = new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], DB::connection()->getDatabaseName()),
            (string) $c['username'], (string) $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
        $pdo->beginTransaction();
        $pdo->prepare('SELECT status FROM superadmin_banner_requests WHERE id = ? FOR UPDATE')->execute([$this->f['r']]);

        return $pdo;
    }

    /** the contender asks while the holder is still open, and is let go only after the holder commits */
    private function contenderAfter(PDO $holder, string $mode, string $decision): string
    {
        $p = new Process([PHP_BINARY, dirname(__DIR__, 4) . '/Modules/Banners/Tests/Feature/Banners/Support/request_race_worker.php', $mode, '0', json_encode($this->f)], base_path(), [
            'APP_ENV' => 'testing', 'DB_DATABASE' => (string) DB::connection()->getDatabaseName(), 'QUEUE_CONNECTION' => 'sync',
            'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'TELESCOPE_ENABLED' => 'false',
        ], null, 120);
        $p->start();

        // long enough for the process to boot and ask, short enough to stay well inside the lock wait timeout
        sleep(8);
        $this->assertTrue($p->isRunning(), 'the contender must be waiting on the row lock, not finished: ' . $p->getOutput() . $p->getErrorOutput());

        $holder->prepare('UPDATE superadmin_banner_requests SET status = ?, decided_at = ?, decided_by_id = ? WHERE id = ?')
            ->execute([$decision, now()->format('Y-m-d H:i:s.u'), $this->f['adm'], $this->f['r']]);
        $holder->commit();
        $p->wait();

        return trim($p->getOutput()) . trim($p->getErrorOutput());
    }

    public function test_a_reject_that_arrives_during_an_approval_waits_and_is_turned_away(): void
    {
        $out = $this->contenderAfter($this->holder(), 'reject', 'approved');

        $this->assertSame('TURNED_AWAY', $out);
        $this->assertSame('approved', DB::table('superadmin_banner_requests')->where('id', $this->f['r'])->value('status'));
        $this->assertSame(1000, (int) DB::table('countries')->where('id', $this->f['c'])->value('coins'), 'an approved request moves no coin');
    }

    public function test_an_approval_that_arrives_during_a_rejection_waits_and_is_turned_away(): void
    {
        $out = $this->contenderAfter($this->holder(), 'approve', 'rejected');

        $this->assertSame('TURNED_AWAY', $out);
        $this->assertSame('rejected', DB::table('superadmin_banner_requests')->where('id', $this->f['r'])->value('status'));
        $this->assertSame(0, DB::table('home_carousel_displays')->where('home_carousel_id', $this->f['b'])->count(), 'a rejected request puts nothing on show');
    }

    /** a contender that approves while $holder is open; $inside runs on the holder after the wait, then the holder commits */
    private function approveWhile(PDO $holder, callable $inside): string
    {
        $p = new Process([PHP_BINARY, dirname(__DIR__, 4) . '/Modules/Banners/Tests/Feature/Banners/Support/request_race_worker.php', 'approve', '0', json_encode($this->f)], base_path(), [
            'APP_ENV' => 'testing', 'DB_DATABASE' => (string) DB::connection()->getDatabaseName(), 'QUEUE_CONNECTION' => 'sync',
            'CACHE_DRIVER' => 'array', 'SESSION_DRIVER' => 'array', 'MAIL_MAILER' => 'array', 'TELESCOPE_ENABLED' => 'false',
        ], null, 120);
        $p->start();
        sleep(8);
        $this->assertTrue($p->isRunning(), 'the approval must be waiting for the lock on the banner place, not finished: ' . $p->getOutput() . $p->getErrorOutput());
        $inside($holder);
        $holder->commit();
        $p->wait();

        return trim($p->getOutput()) . trim($p->getErrorOutput());
    }

    private function holderConnection(): PDO
    {
        $c = config('database.connections.' . config('database.default'));

        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], DB::connection()->getDatabaseName()),
            (string) $c['username'], (string) $c['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
        );
    }

    /** two paid approvals for one banner and one place: the second lengthens from the end the first wrote, it never overwrites it */
    public function test_an_approval_waits_for_the_display_row_another_approval_is_writing_and_adds_to_its_end(): void
    {
        $end = now()->addHours(5)->startOfSecond();
        $d = DB::table('home_carousel_displays')->insertGetId([
            'home_carousel_id' => $this->f['b'], 'display_type' => 'qa_strip_a', 'duration' => 6, 'duration_unit' => 'hours',
            'status' => 1, 'created_at' => $end->copy()->subHours(6), 'end_at' => $end,
        ]);

        $holder = $this->holderConnection();
        $holder->beginTransaction();
        $holder->prepare('SELECT id FROM home_carousel_displays WHERE id = ? FOR UPDATE')->execute([$d]);

        $out = $this->approveWhile($holder, function (PDO $h) use ($d) {
            // the first approval's own write: one more paid hour on the same row
            $h->prepare('UPDATE home_carousel_displays SET end_at = DATE_ADD(end_at, INTERVAL 1 HOUR) WHERE id = ?')->execute([$d]);
        });

        $this->assertSame('APPROVED', $out);
        $this->assertSame($end->copy()->addHours(2)->format('Y-m-d H:i:s'), Carbon::parse(DB::table('home_carousel_displays')->where('id', $d)->value('end_at'))->format('Y-m-d H:i:s'), 'both paid hours are on the banner');
    }

    /** no display row yet: the banner row is what serialises, so the second approval finds the row the first one made and does not make a twin */
    public function test_an_approval_waits_for_the_banner_row_when_the_place_has_no_row_yet(): void
    {
        $end = now()->addHours(5)->startOfSecond();
        $holder = $this->holderConnection();
        $holder->beginTransaction();
        $holder->prepare('SELECT id FROM home_carousels WHERE id = ? FOR UPDATE')->execute([$this->f['b']]);

        $out = $this->approveWhile($holder, function (PDO $h) use ($end) {
            $h->prepare('INSERT INTO home_carousel_displays (home_carousel_id, display_type, duration, duration_unit, status, created_at, end_at) VALUES (?, ?, 6, ?, 1, ?, ?)')
                ->execute([$this->f['b'], 'qa_strip_a', 'hours', $end->copy()->subHours(6)->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')]);
        });

        $this->assertSame('APPROVED', $out);
        $rows = DB::table('home_carousel_displays')->where('home_carousel_id', $this->f['b'])->where('display_type', 'qa_strip_a')->get();
        $this->assertCount(1, $rows, 'one row for the place, no twin');
        $this->assertSame($end->copy()->addHour()->format('Y-m-d H:i:s'), Carbon::parse($rows[0]->end_at)->format('Y-m-d H:i:s'));
    }

}
