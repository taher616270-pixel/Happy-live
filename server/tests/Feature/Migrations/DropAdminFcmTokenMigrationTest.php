<?php

namespace Tests\Feature\Migrations;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 2026_11_07_000100_drop_fcm_token_from_admin_users: the column goes, and every token it still holds moves to admin_web_push_tokens first
 * (one row per distinct token, the lowest account id keeps a token two accounts share, a blank or missing one moves nothing, a token that
 * already has its row keeps that row). The column is put back for the test, on this run's own database, and is gone again afterwards.
 */
class DropAdminFcmTokenMigrationTest extends TestCase
{
    use DatabaseTransactions;

    private const FILE = 'database/migrations/2026_11_07_000100_drop_fcm_token_from_admin_users.php';

    private function migration(): object
    {
        return require base_path(self::FILE);
    }

    /** @var list<int> the accounts this test made: the ALTER commits the test's transaction, so they are removed by hand */
    private array $made = [];

    private function account(): int
    {
        return $this->made[] = (int) DB::table('admin_users')->insertGetId([
            'email' => 'qa-drop-' . uniqid(), 'password' => bcrypt('x'), 'name' => 'QA drop', 'type' => 'employee',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('admin_web_push_tokens')->whereIn('admin_id', $this->made)->delete();
        DB::table('admin_users')->whereIn('id', $this->made)->delete();
        if (Schema::hasColumn('admin_users', 'fcm_token')) {
            Schema::table('admin_users', fn ($table) => $table->dropColumn('fcm_token'));
        }
        parent::tearDown();
    }

    public function test_the_tokens_it_holds_are_moved_once_each_and_the_column_goes(): void
    {
        if (! Schema::hasColumn('admin_users', 'fcm_token')) {
            Schema::table('admin_users', fn ($table) => $table->text('fcm_token')->nullable());
        }
        $first = $this->account();
        $second = $this->account();
        $blank = $this->account();
        $none = $this->account();
        $taken = $this->account();
        $holder = $this->account();
        foreach ([$first => 'tok-shared', $second => 'tok-shared', $blank => '', $taken => 'tok-already-moved'] as $id => $token) {
            DB::table('admin_users')->where('id', $id)->update(['fcm_token' => $token]);
        }
        DB::table('admin_web_push_tokens')->insert(['admin_id' => $holder, 'token_hash' => hash('sha256', 'tok-already-moved'), 'token' => 'tok-already-moved', 'created_at' => now(), 'updated_at' => now()]);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('admin_users', 'fcm_token'));
        $rows = DB::table('admin_web_push_tokens')->whereIn('admin_id', [$first, $second, $blank, $none, $taken, $holder])->orderBy('id')->get(['admin_id', 'token']);
        $this->assertSame(
            [[$holder, 'tok-already-moved'], [$first, 'tok-shared']],
            $rows->map(fn ($row) => [(int) $row->admin_id, $row->token])->sortBy(fn ($r) => $r[1])->values()->all(),
            'a shared token is one row under the lowest id, a blank and a missing one move nothing, an existing row is kept as it was',
        );
    }

    public function test_running_it_again_is_a_no_op_and_down_puts_the_column_back(): void
    {
        $migration = $this->migration();
        $this->assertFalse(Schema::hasColumn('admin_users', 'fcm_token'), 'the migration already ran on this database');
        $before = DB::table('admin_web_push_tokens')->count();

        $migration->up();
        $this->assertSame($before, DB::table('admin_web_push_tokens')->count());

        $migration->down();
        $this->assertTrue(Schema::hasColumn('admin_users', 'fcm_token'));
    }
}
