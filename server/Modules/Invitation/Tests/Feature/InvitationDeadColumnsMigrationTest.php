<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\TestCase;

/**
 * 2026_10_21_100000 drops user_code_invitations.code and user_earn_invitations.meta (no code reads or writes either). A value that sits in
 * one of them is copied to `<table>_<column>_backup_20261021` first, and down() puts the columns and the values back.
 * Committed rows and DDL (no transaction wrapper); the class puts the database back.
 */
final class InvitationDeadColumnsMigrationTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    private const FILE = 'Modules/Invitation/Database/Migrations/2026_10_21_100000_drop_the_two_invitation_columns_nothing_uses.php';

    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL/MariaDB DDL.');
        }
        $this->rememberTheDatabase();
        $this->dropBackups();
        $this->putTheColumnsBack();
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('user_earn_invitations')->whereIn('parent_id', $this->userIds)->delete();
            DB::table('user_code_invitations')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        $this->dropBackups();
        $this->migration()->up();
        parent::tearDown();
    }

    private function migration(): Migration
    {
        return require base_path(self::FILE);
    }

    private function dropBackups(): void
    {
        DB::statement('DROP TABLE IF EXISTS `user_code_invitations_code_backup_20261021`');
        DB::statement('DROP TABLE IF EXISTS `user_earn_invitations_meta_backup_20261021`');
    }

    private function putTheColumnsBack(): void
    {
        if (! Schema::hasColumn('user_code_invitations', 'code')) {
            DB::statement('ALTER TABLE `user_code_invitations` ADD `code` VARCHAR(255) NULL');
        }
        if (! Schema::hasColumn('user_earn_invitations', 'meta')) {
            DB::statement('ALTER TABLE `user_earn_invitations` ADD `meta` JSON NULL');
        }
    }

    private function user(): User
    {
        $u = User::factory()->create(['notification_id' => null]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function link(User $inviter, User $invitee, ?string $code): int
    {
        return (int) DB::table('user_code_invitations')->insertGetId([
            'user_id' => $inviter->id, 'invited_id' => $invitee->id, 'code' => $code, 'invited_charge' => 0, 'user_percentage' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function earning(User $inviter, User $invitee, ?string $meta): int
    {
        return (int) DB::table('user_earn_invitations')->insertGetId([
            'parent_id' => $inviter->id, 'user_id' => $invitee->id, 'source_type' => 'first_join_reward_host', 'amount' => '5.00',
            'is_claimed' => 0, 'meta' => $meta, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_both_columns_go_and_nothing_is_backed_up_when_every_value_is_null(): void
    {
        [$a, $b] = [$this->user(), $this->user()];
        $this->link($a, $b, null);
        $this->earning($a, $b, null);

        $this->migration()->up();

        $this->assertFalse(Schema::hasColumn('user_code_invitations', 'code'));
        $this->assertFalse(Schema::hasColumn('user_earn_invitations', 'meta'));
        $this->assertFalse(Schema::hasTable('user_code_invitations_code_backup_20261021'));
        $this->assertFalse(Schema::hasTable('user_earn_invitations_meta_backup_20261021'));
        $this->assertSame(1, DB::table('user_code_invitations')->where('user_id', $a->id)->count(), 'the row itself stays');
        $this->assertSame(1, DB::table('user_earn_invitations')->where('parent_id', $a->id)->count());
    }

    public function test_a_value_in_either_column_is_copied_first_and_down_gives_it_back(): void
    {
        [$a, $b, $c] = [$this->user(), $this->user(), $this->user()];
        $withCode = $this->link($a, $b, '4811234');
        $this->link($a, $c, null);
        $withMeta = $this->earning($a, $b, '{"note":"kept"}');
        $m = $this->migration();

        $m->up();

        $this->assertSame([$withCode], DB::table('user_code_invitations_code_backup_20261021')->pluck('id')->map(fn ($i) => (int) $i)->all(), 'only the row that held a value');
        $this->assertSame('4811234', DB::table('user_code_invitations_code_backup_20261021')->value('code'));
        $this->assertSame([$withMeta], DB::table('user_earn_invitations_meta_backup_20261021')->pluck('id')->map(fn ($i) => (int) $i)->all());
        $this->assertFalse(Schema::hasColumn('user_code_invitations', 'code'));

        $m->down();

        $this->assertSame('4811234', DB::table('user_code_invitations')->where('id', $withCode)->value('code'));
        $this->assertNull(DB::table('user_code_invitations')->where('user_id', $a->id)->where('invited_id', $c->id)->value('code'));
        $this->assertSame('kept', json_decode((string) DB::table('user_earn_invitations')->where('id', $withMeta)->value('meta'), true)['note']);
    }

    public function test_it_is_safe_to_run_twice(): void
    {
        $m = $this->migration();
        $m->up();
        $m->up();

        $this->assertFalse(Schema::hasColumn('user_code_invitations', 'code'));
        $this->assertFalse(Schema::hasColumn('user_earn_invitations', 'meta'));
    }
}
