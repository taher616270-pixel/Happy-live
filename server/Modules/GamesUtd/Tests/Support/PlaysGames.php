<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Tests\Support;

use App\Models\Admin;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\AllGame;
use Tests\Concerns\ProvisionsAdminRbac;

/** Rounds in each of the three play tables, and a panel employee with the permissions a page asks. */
trait PlaysGames
{
    use ProvisionsAdminRbac;

    private const LOST = 0;

    private const WON = 1;

    private function game(string $name = 'Wheel'): int
    {
        return (int) AllGame::create(['name' => $name, 'name_en' => $name, 'custom_id' => 'c' . uniqid(), 'type' => AllGame::TYPE_UTD_GAMES, 'is_enable' => 1])->id;
    }

    private function round(int $user, int $game, int $type, int $coins, CarbonInterface $at): void
    {
        DB::table('coin_game_users')->insert(['user_id' => $user, 'game_id' => $game, 'type' => $type, 'coins' => $coins, 'created_at' => $at, 'updated_at' => $at]);
    }

    private function archivedRound(int $user, int $game, int $type, int $coins, CarbonInterface $at, ?int $order = null): void
    {
        DB::table('coin_game_users_archive')->insert([
            'id' => (int) DB::table('coin_game_users_archive')->max('id') + 1, 'user_id' => $user, 'game_id' => $game, 'type' => $type, 'coins' => $coins,
            'order_id' => $order, 'created_ym' => $at->format('Ymd'), 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    private function aggregatedDay(int $user, int $game, int $lost, int $won, CarbonInterface $day): void
    {
        DB::table('coin_game_users_daily_aggregated')->insert([
            'user_id' => $user, 'game_id' => $game, 'date' => $day->toDateString(), 'total_played' => $lost + $won, 'total_loss' => $lost, 'total_win' => $won,
            'app_profit' => $lost - $won, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** The bare admin routes (the duplicate orders report) answer a platform admin only. */
    private function platformAdmin(): Admin
    {
        $admin = $this->employee();
        DB::table('admin_role_users')->insert(['role_id' => $this->adminRoleId('administrator'), 'user_id' => $admin->id, 'created_at' => now(), 'updated_at' => now()]);
        Admin::flushAllCachedPermissions();

        return Admin::find($admin->id);
    }

    /** @param list<string> $permissions */
    private function employee(array $permissions = []): Admin
    {
        $mark = 'games-' . uniqid();
        $admin = DB::table('admin_users')->insertGetId(['email' => $mark, 'password' => bcrypt('x'), 'name' => 'panel', 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $role = $this->adminRoleId($mark, ['name' => $mark]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $admin, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($permissions as $slug) {
            $permission = DB::table('admin_permissions')->where('slug', $slug)->value('id');
            $this->assertNotNull($permission, "admin_permissions has no row for {$slug}");
            DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => (int) $permission, 'created_at' => now(), 'updated_at' => now()]);
        }
        Admin::flushAllCachedPermissions();

        return Admin::find($admin);
    }

    /** Every statement that holds $text fails before it reaches the database. */
    private function refuseStatementsWith(string $text): void
    {
        DB::connection()->beforeExecuting(function (string $sql) use ($text): void {
            if (str_contains($sql, $text)) {
                throw new \RuntimeException('refused by the test');
            }
        });
    }
}
