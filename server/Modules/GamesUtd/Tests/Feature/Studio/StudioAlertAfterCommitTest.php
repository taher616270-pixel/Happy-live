<?php

namespace Modules\GamesUtd\Tests\Feature\Studio;

use App\Models\AdminNotification;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The staff's notice of a held win is written after the win's transaction is committed. The notice writes a row; a
 * failed query inside the transaction would abort it on PostgreSQL even though the notifier catches the error, and the
 * win would be taken back. So: a notice that cannot be written leaves the held win, the balance and the answer as they
 * are, and the notice is never written inside the transaction (on any database).
 */
class StudioAlertAfterCommitTest extends TestCase
{
    use PlaysInAStudio;

    public function test_a_held_win_stays_and_is_answered_when_its_notice_cannot_be_written(): void
    {
        $base = DB::transactionLevel();
        $levels = [];
        AdminNotification::creating(function () use (&$levels): void {
            $levels[] = DB::transactionLevel();
            // a notice that cannot be written, as a broken notifications table would
            DB::select('select * from f_games_utd__no_such_table_for_this_test');
        });
        $u = $this->player(1000);
        $s = $this->newSession();
        $caps = ['max_single_win' => 500];
        $this->submit($u, $s, 100, 1, $caps);
        $r = $this->submit($u, $s, 501, 2, $caps);

        $this->assertSame([$base], $levels, 'the notice is written once, outside the win\'s transaction');
        $this->assertTrue($r->ok);
        $this->assertSame(['held', 900], [$r->reason, $r->balance]);
        $this->assertSame(900, $this->balance($u));
        $f = $this->flows($u)->last();
        $this->assertSame(['held', 'single_cap', 0, 501, 501], [$f->status, $f->reason, (int) $f->credited, (int) $f->held, (int) $f->amount]);
        $this->assertSame(0, $this->bells($u), 'the notice that failed is not there');
    }
}
