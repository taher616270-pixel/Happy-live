<?php

namespace Tests\Feature\Bans;

use App\Services\BanGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * base (owner decisions 17 Sep).
 *
 * A panel ban is either a full ban on account / device / network, or a custom
 * ban that forbids chosen actions, each for one of six preset durations
 * (1h, 1d, 3d, 1w, 1m, permanent). Lifting keeps the row and records who lifted
 * it. The old route-string mechanism (ban.user.actions / CheckUserBan) never
 * matched anyone -- it compared users.id with bans.uid and ignored the
 * duration -- and is gone.
 */
class PanelBanBaseTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        foreach (['bans', 'users', 'admin_users', 'admin_roles'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing");
            }
        }

        Cache::flush();
        Queue::fake();
    }

    public function test_a_permanent_account_ban_has_no_expiry_and_blocks_login_with_a_permanent_message(): void
    {
        $user = $this->appUser();

        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);

        $row = DB::table('bans')->where('user_id', $user->id)->where('type', 'normal')->first();
        $this->assertNotNull($row);
        $this->assertNull($row->expires_at);

        app()->setLocale('en');
        $message = app(BanGuard::class)->loginBanMessage($user, Request::create('/'));
        $this->assertNotNull($message);
        $this->assertStringContainsString(__('api.ban_permanent'), $message);
    }

    public function test_lifting_keeps_the_rows_records_who_lifted_and_ends_every_ban(): void
    {
        $user = $this->appUser();
        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => ['normal']]);

        $this->liftPanelBans($user);

        $rows = DB::table('bans')->where('user_id', $user->id)->get();
        $this->assertCount(1, $rows);
        foreach ($rows as $row) {
            $this->assertNotNull($row->lifted_at);
            $this->assertSame($this->banOperator()->id, (int) $row->lifted_by);
        }

        $this->assertNull(app(BanGuard::class)->loginBanMessage($user, Request::create('/')));

        // Readers that still compute created_at + duration must agree it is over.
        $this->assertSame(0, DB::table('bans')->where('user_id', $user->id)
            ->whereRaw('DATE_ADD(created_at, INTERVAL duration HOUR) > ?', [now()])->count());
    }
}
