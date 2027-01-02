<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\LeavesTheDatabaseAsItFoundIt;
use Tests\TestCase;

/**
 * 2026_11_16_100000 removes the two fixed join-reward settings (invitation_host_reward, invitation_invitee_reward) from `configs`: both rows are copied
 * whole to configs_invitation_rewards_backup_20261116 first, then deleted; down() puts them back. The commission settings and the rows of
 * user_earn_invitations (the history, an unclaimed reward row included) are not touched. Committed rows and DDL; the class puts the database back.
 */
final class InvitationRewardRemovalMigrationTest extends TestCase
{
    use LeavesTheDatabaseAsItFoundIt;

    private const FILE = 'Modules/Invitation/Database/Migrations/2026_11_16_100000_remove_the_two_fixed_invitation_reward_settings.php';

    private const BACKUP = 'configs_invitation_rewards_backup_20261116';

    private const NAMES = ['invitation_host_reward', 'invitation_invitee_reward'];

    /** @var list<int> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs MySQL/MariaDB DDL.');
        }
        $this->rememberTheDatabase();
        DB::statement('DROP TABLE IF EXISTS `' . self::BACKUP . '`');
        DB::table('configs')->whereIn('name', self::NAMES)->delete();
    }

    protected function tearDown(): void
    {
        if ($this->userIds) {
            DB::table('user_earn_invitations')->whereIn('parent_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        DB::statement('DROP TABLE IF EXISTS `' . self::BACKUP . '`');
        Cache::forget('all_configs');
        parent::tearDown();
    }

    private function migration(): Migration
    {
        return require base_path(self::FILE);
    }

    private function plant(): void
    {
        DB::table('configs')->insert([['name' => 'invitation_host_reward', 'value' => '200'], ['name' => 'invitation_invitee_reward', 'value' => '150']]);
        foreach (['earn_from_invitation' => '7', 'invitation_withdrawal_limit' => '4321', 'invitation_code_date' => '9'] as $name => $value) {
            DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        }
        Cache::forget('all_configs');
    }

    private function config(string $name): ?string
    {
        $v = DB::table('configs')->where('name', $name)->value('value');

        return $v === null ? null : (string) $v;
    }

    public function test_the_two_rows_are_saved_whole_then_deleted_and_the_commission_settings_stay(): void
    {
        $this->plant();
        $before = DB::table('configs')->whereIn('name', self::NAMES)->orderBy('name')->get()->map(fn ($r) => (array) $r)->all();

        $this->migration()->up();

        $this->assertSame(0, DB::table('configs')->whereIn('name', self::NAMES)->count(), 'a reward setting is still stored');
        $this->assertTrue(Schema::hasTable(self::BACKUP), 'no backup was made');
        $saved = DB::table(self::BACKUP)->orderBy('name')->get()->map(fn ($r) => (array) $r)->all();
        $this->assertSame($before, $saved, 'the backup holds the two rows exactly as they were (every column)');
        $this->assertSame(['200', '150'], array_column($saved, 'value'));
        $this->assertSame(['7', '4321', '9'], [$this->config('earn_from_invitation'), $this->config('invitation_withdrawal_limit'), $this->config('invitation_code_date')], 'a commission setting was touched');
    }

    public function test_it_runs_again_without_a_second_backup_or_an_error_and_down_puts_the_rows_back(): void
    {
        $this->plant();
        $migration = $this->migration();

        $migration->up();
        $migration->up();

        $this->assertSame(2, DB::table(self::BACKUP)->count());
        $migration->down();
        $this->assertSame(['200', '150'], [$this->config('invitation_host_reward'), $this->config('invitation_invitee_reward')]);
        $this->assertSame('7', $this->config('earn_from_invitation'));
    }

    public function test_a_server_that_never_had_the_rows_gets_no_backup_table(): void
    {
        $this->migration()->up();

        $this->assertFalse(Schema::hasTable(self::BACKUP));
    }

    public function test_the_history_rows_of_what_was_paid_or_left_unclaimed_are_not_touched(): void
    {
        $this->plant();
        $inviter = User::factory()->create(['is_logout' => 1, 'notification_id' => null]);
        $invitee = User::factory()->create(['is_logout' => 1, 'notification_id' => null]);
        $this->userIds = [$inviter->id, $invitee->id];
        foreach ([['first_join_reward_host', 1], ['first_join_reward_invitee', 0], ['charge_percentage', 0]] as [$type, $claimed]) {
            DB::table('user_earn_invitations')->insert([
                'parent_id' => $inviter->id, 'user_id' => $invitee->id, 'source_type' => $type, 'amount' => '200.00',
                'is_claimed' => $claimed, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->migration()->up();

        $this->assertSame(3, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->count());
        $this->assertSame(1, DB::table('user_earn_invitations')->where('parent_id', $inviter->id)->where('is_claimed', 1)->count());
    }
}
