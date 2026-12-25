<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Tests\Feature\Boot;

use App\Events\Users\UserActivity;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Tests\Support\RequiresFeatures;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * The mic session raises `up_mic` with its SECONDS and a session key, but nobody said the kind is timed: the daily tasks counted the
 * seconds as times (a task "take the mic 3 times" was done after 3 seconds) and the API said `times`. The rooms now declare it.
 */
#[Group('needs:Tasks')]
#[Group('needs:DailyPrize')]
final class UpMicIsTimedForTheDailyTasksTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Tasks', 'DailyPrize');
        // the call is the rooms' while their switch is on; the daily tasks count while theirs (and the prize's) is on (the rows roll back)
        foreach (['voice_rooms', 'daily_prize', 'daily_tasks'] as $slug) {
            DB::table('app_features')->updateOrInsert(['slug' => $slug], ['name' => $slug, 'name_ar' => $slug, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
            \App\Services\AppFeatureService::forgetStatus($slug);
            Cache::forget('app_feature_status_' . $slug);
        }
        \App\Support\FeatureSwitch::flush();
    }

    public function test_the_rooms_declare_the_mic_as_minutes_and_a_mic_session_counts_in_minutes(): void
    {
        $this->assertTrue(FeatureCalls::has('daily_tasks.timed.up_mic'), 'the rooms say the mic task is counted in minutes');
        $this->assertSame('minutes', \Modules\Tasks\Support\TaskUnits::of('up_mic'));

        $user = DB::table('users')->insertGetId(['name' => 'um-' . uniqid(), 'email' => 'um-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'created_at' => now(), 'updated_at' => now()]);
        $day = DB::table('days')->insertGetId(['day_number' => -7101, 'title' => 'um', 'created_at' => now(), 'updated_at' => now()]);
        $task = DB::table('daily_tasks')->insertGetId(['day_id' => $day, 'type' => 'up_mic', 'count' => 3, 'total_points' => 10, 'title' => 'um', 'created_at' => now(), 'updated_at' => now()]);

        event(new UserActivity($user, 'up_mic', null, 90, null, 'live_time:um-1'));

        $this->assertSame(1, (int) DB::table('user_days_tasks_progress')->where(['user_id' => $user, 'task_id' => $task])->value('count'), '90 seconds on the mic is one minute, not 90 times');
    }
}
