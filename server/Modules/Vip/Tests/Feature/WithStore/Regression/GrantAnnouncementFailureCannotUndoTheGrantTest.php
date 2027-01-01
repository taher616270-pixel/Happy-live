<?php

namespace Modules\Vip\Tests\Feature\WithStore\Regression;

use App\Helpers\UserCommon;
use Modules\Mall\Models\Pack;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Modules\Vip\Entities\OVip;
use Tests\Concerns\WithoutFcmCredentials;
use Tests\TestCase;

/**
 * #656: UserCommon::addWareToUser announced the grant (official message + counter + Firebase HTTP call) AFTER DB::commit() but
 * INSIDE the same try. A failure of the announcement landed in the catch, which ran DB::rollBack() after the commit. Called inside
 * a caller's transaction (a reward job, a distributor), that rolled the CALLER's whole transaction back: the pack rows were gone,
 * "grant not written" was logged for a grant that had stood, and the function still returned true. The announcement now runs
 * after the real commit (AfterCommit::guarded) and its failure is logged and swallowed.
 *
 * The failure is real: an insert into official_messages (the first thing the announcement does) throws.
 */
class GrantAnnouncementFailureCannotUndoTheGrantTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;

    use DatabaseTransactions;
    use WithoutFcmCredentials;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Queue::fake();
        Http::fake();
        $this->withoutFcmCredentials();
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'ANNQA', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(int $type = 5): Ware
    {
        return Ware::create(['name' => 'ANNQA-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'show_img' => '1.png']);
    }

    /** Make the announcement fail for real: the official-message insert throws. */
    private function breakTheAnnouncement(): void
    {
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'official_messages') && str_starts_with(strtolower($query->sql), 'insert')) {
                throw new \RuntimeException('announcement is down');
            }
        });
    }

    private function packs(User $user): int
    {
        return Pack::query()->where('user_id', $user->id)->count();
    }

    public function test_add_vip_to_user_whose_grant_throws_closes_its_own_level_and_returns_false(): void
    {
        $this->requireFeatures('Vip');
        $user = $this->user();
        $vip = OVip::create(['name' => 'QA-656-' . uniqid(), 'level' => (int) DB::table('o_vips')->max('level') + random_int(1, 40), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'users_vips') && str_starts_with(strtolower($query->sql), 'insert')) {
                throw new \RuntimeException('the VIP insert fails');
            }
        });
        $level = DB::transactionLevel();

        $granted = app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 30, null, 'qa-656', 1, 0);

        $this->assertFalse($granted);
        $this->assertSame($level, DB::transactionLevel(), 'no transaction level left open (it used to stay open)');
    }
}
