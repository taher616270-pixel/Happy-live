<?php

namespace Tests\Feature\Bans;

use App\Models\Ban;
use App\Services\BanGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * A ban belongs to the account by its small id (bans.user_id), never by a public number that can change. The rows from before the
 * column was filled (user_id NULL, uid = the uid they were written with) are still read until the one-off script fills them, and the
 * device / network rows that name no user keep banning the phone they name.
 */
class BansAreKeptByTheSmallIdTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    private function row(array $attributes): Ban
    {
        return Ban::query()->create($attributes + ['user_type' => 0, 'duration' => 10000, 'type' => 'normal', 'description_en' => 'x', 'description_ar' => 'x']);
    }

    private function banned($who): bool
    {
        return app(BanGuard::class)->loginBanMessage($who, Request::create('/')) !== null;
    }

    public function test_a_ban_found_by_user_id_holds_after_the_public_number_changes(): void
    {
        $user = $this->appUser();
        $this->row(['user_id' => $user->id, 'uid' => (string) $user->uid]);
        $this->assertTrue($this->banned($user));

        DB::table('users')->where('id', $user->id)->update(['uid' => '777' . random_int(10000, 99999)]);
        Cache::flush();

        $this->assertTrue($this->banned($user->fresh()), 'the ban follows the id, not the number the person shows');
    }
}
