<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Contracts\GrantsPrize;
use Modules\DailyPrize\Services\PrizeGranter;
use Modules\Tasks\Services\TaskService;
use Tests\TestCase;

/**
 * The daily tasks add-on does not name a controller of the daily prize any more: a finished day pays its rewards through the
 * GrantsPrize port. With the daily prize on, the port is the prize's own PrizeGranter (the same single CoinCredit statement and the
 * DAILY_GIFT ledger line the daily check-in writes). With nobody to pay, the port REFUSES: the collect call fails
 * inside its transaction, so nothing is recorded as collected and no reward is lost.
 *
 * The finished day is built as the collect call sees it: one task whose progress is complete, one coin reward on the day.
 */
final class TaskRewardsArePaidByThePrizePortTest extends TestCase
{
    use DatabaseTransactions;

    /** @return array{0:User,1:int,2:int} user, task id, reward id */
    private function aFinishedDay(int $coins): array
    {
        $uid = DB::table('users')->insertGetId([
            'name' => 'dt-' . uniqid(), 'uid' => 'DT' . random_int(100000, 999999), 'coin_balance' => 1000, 'new_gift' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $day = DB::table('days')->insertGetId(['day_number' => 1, 'title' => 'd', 'created_at' => now(), 'updated_at' => now()]);
        $task = DB::table('daily_tasks')->insertGetId(['day_id' => $day, 'type' => 'x', 'count' => 3, 'total_points' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $reward = DB::table('task_rewards')->insertGetId(['day_id' => $day, 'type' => 'coins', 'target' => (string) $coins, 'expire' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_days_tasks_progress')->insert(['user_id' => $uid, 'task_id' => $task, 'count' => 3, 'is_completed' => 0, 'is_collect' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('user_day_progress')->insert(['user_id' => $uid, 'day_id' => $day, 'points' => 0, 'is_completed' => 0, 'get_rewards' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return [User::findOrFail($uid), $task, $reward];
    }

    public function test_with_the_daily_prize_on_the_port_is_its_granter_and_the_reward_is_paid_once(): void
    {
        $this->assertInstanceOf(PrizeGranter::class, app(GrantsPrize::class));
        [$user, $task, $reward] = $this->aFinishedDay(250);

        $response = app(TaskService::class)->collectTaskPoints($task, $user->id);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $this->assertEquals(1250, DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the 250 coins reached the balance');
        $this->assertEquals(1000, DB::table('user_coin_logs')->where('user_id', $user->id)->value('amount_before'));
        $this->assertSame('daily_gift', (string) DB::table('user_coin_logs')->where('user_id', $user->id)->value('type'), 'with the DAILY_GIFT ledger line, as the check-in writes it');
        $this->assertSame(1, DB::table('user_task_rewards')->where(['user_id' => $user->id, 'task_reward_id' => $reward])->count());

        // a second collect of the same finished day pays nothing more
        app(TaskService::class)->collectTaskPoints($task, $user->id);
        $this->assertEquals(1250, DB::table('users')->where('id', $user->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('user_task_rewards')->where('user_id', $user->id)->count());
    }

    public function test_without_the_daily_prize_the_reward_is_refused_and_nothing_is_recorded_as_collected(): void
    {
        // nobody pays: the port answers with a refusal, as a server whose payer is gone would
        $this->app->bind(GrantsPrize::class, fn () => new class implements GrantsPrize {
            public function grant(mixed $type, $user, mixed $target, mixed $expire): void
            {
                throw new \RuntimeException('nobody pays this prize');
            }
        });
        [$user, $task] = $this->aFinishedDay(250);

        $response = app(TaskService::class)->collectTaskPoints($task, $user->id);

        $this->assertSame(500, $response->getStatusCode(), 'the collect fails inside its transaction');
        $this->assertEquals(1000, DB::table('users')->where('id', $user->id)->value('coin_balance'), 'no coin was paid');
        $this->assertSame(0, DB::table('user_task_rewards')->where('user_id', $user->id)->count(), 'and the reward is not recorded as collected');
        $this->assertSame(0, (int) DB::table('user_days_tasks_progress')->where(['user_id' => $user->id, 'task_id' => $task])->value('is_collect'), 'the task stays collectable');
    }

    public function test_a_reward_already_collected_is_not_paid_again_even_when_the_task_runs_again(): void
    {
        [$user, $task, $reward] = $this->aFinishedDay(250);
        app(TaskService::class)->collectTaskPoints($task, $user->id);
        $this->assertEquals(1250, DB::table('users')->where('id', $user->id)->value('coin_balance'));

        // the flag that made the first test pass is taken away: the task is collectable again, only the reward row remains
        DB::table('user_days_tasks_progress')->where(['user_id' => $user->id, 'task_id' => $task])->update(['is_completed' => 0, 'is_collect' => 0]);
        DB::table('user_day_progress')->where('user_id', $user->id)->update(['is_completed' => 0]);

        $response = app(TaskService::class)->collectTaskPoints($task, $user->id);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $this->assertEquals(1250, DB::table('users')->where('id', $user->id)->value('coin_balance'), 'the reward row is the guard: no second payment');
        $this->assertSame(1, DB::table('user_task_rewards')->where(['user_id' => $user->id, 'task_reward_id' => $reward])->count());
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $user->id)->count(), 'and no second ledger line');
    }

    public function test_the_add_on_names_no_class_of_the_daily_prize_but_the_port_and_the_prize_types(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('Modules/Tasks'), \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->getExtension() !== 'php' || str_contains($f->getPathname(), DIRECTORY_SEPARATOR . 'Tests' . DIRECTORY_SEPARATOR)) {
                continue;
            }
            preg_match_all('/Modules\\\\DailyPrize\\\\[A-Za-z\\\\]+/', (string) file_get_contents($f->getPathname()), $m);
            foreach ($m[0] as $name) {
                $this->assertContains($name, ['Modules\DailyPrize\Contracts\GrantsPrize', 'Modules\DailyPrize\Support\PrizeTypes'], $f->getPathname());
            }
        }
    }
}
