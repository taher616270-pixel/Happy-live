<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Helpers\UserCommon;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Services\EloquentVipGrant;
use Tests\TestCase;

/**
 * #656 (money): a VIP grant that fails INSIDE createUserVip must roll back the transaction it opened and answer false, never leave
 * its level open. Left open, the caller's own commit closed OUR level and the caller's transaction never ended: half-written
 * money rows. Nobody caught it when DB::rollBack() went missing, because no test made createUserVip throw.
 *
 * The failure is real: a DB-level listener throws on the first write into users_vips, inside the grant's transaction.
 */
final class EloquentVipGrantRollsBackAFailedGrantTest extends TestCase
{
    use DatabaseTransactions;

    private function vip(): OVip
    {
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $level = array_values(array_diff(range(40, 120), array_map('intval', $taken)))[0];
        $id = DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'rb-vip', 'price' => 1, 'expire' => 30, 'img' => 'ovip/rb.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return OVip::findOrFail($id);
    }

    public function test_a_grant_that_throws_inside_create_user_vip_rolls_back_to_where_it_began_and_answers_false(): void
    {
        $user = User::factory()->create();
        $vip = $this->vip();
        $before = DB::transactionLevel();

        $armed = true;
        DB::listen(function ($query) use (&$armed) {
            if ($armed && stripos($query->sql, 'insert into `users_vips`') !== false) {
                throw new \RuntimeException('users_vips write failed (test)');
            }
        });
        Log::spy();

        $granted = app(\Modules\Vip\Support\VipGrant::class)->addVipToUser($user, $vip, 7, null, 'rb-test', 1);
        $armed = false;

        $this->assertFalse($granted, 'not granted, as the return type promises');
        $this->assertSame($before, DB::transactionLevel(), 'the level the grant opened is closed again (rollBack ran)');
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $user->id)->count(), 'nothing half-written stays');
        Log::shouldHaveReceived('error')->withArgs(fn ($message) => str_contains((string) $message, 'addVipToUser: grant not written'))->once();
    }

    public function test_the_same_grant_without_the_failure_commits_and_leaves_the_level_where_it_was(): void
    {
        $user = User::factory()->create();
        $vip = $this->vip();
        $before = DB::transactionLevel();

        $granted = app(EloquentVipGrant::class)->addVipToUser($user, $vip, 7, null, 'rb-test', 1);

        $this->assertTrue($granted);
        $this->assertSame($before, DB::transactionLevel());
        $this->assertSame(1, DB::table('users_vips')->where('user_id', $user->id)->count());
    }

    /** @return array<string, array{int, string}> */
    public static function concurrencyErrors(): array
    {
        return ["deadlock 1213" => [1213, 'query'], "lock wait timeout 1205" => [1205, 'query'], "DeadlockException" => [1213, 'laravel']];
    }

    /** a concurrency error inside a caller's transaction ended that whole transaction: it goes out to the caller (level above 0) */
    #[\PHPUnit\Framework\Attributes\DataProvider("concurrencyErrors")]
    public function test_a_deadlock_or_lock_timeout_inside_a_callers_transaction_goes_out_to_the_caller(int $code, string $kind): void
    {
        $user = User::factory()->create();
        $vip = $this->vip();
        $this->assertGreaterThan(0, DB::transactionLevel(), "this test must run inside a caller transaction");
        $pdo = new \PDOException("simulated " . $code);
        $pdo->errorInfo = ["HY000", $code, "simulated"];
        Event::listen("eloquent.created: " . \Modules\Vip\Entities\UserVip::class, function () use ($kind, $pdo) {
            throw $kind === "laravel"
                ? new \Illuminate\Database\DeadlockException("Deadlock found when trying to get lock", 1213, $pdo)
                : new \Illuminate\Database\QueryException("mysql", "insert into users_vips", [], $pdo);
        });

        $thrown = null;
        try {
            app(EloquentVipGrant::class)->addVipToUser($user, $vip, 7, null, "rb-test", 1);
        } catch (\Illuminate\Database\QueryException|\Illuminate\Database\DeadlockException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, "the concurrency error was swallowed and answered false");
    }

    /** any other database error inside a caller's transaction still answers false, as the callers were promised */
    public function test_another_database_error_inside_a_callers_transaction_still_answers_false(): void
    {
        $user = User::factory()->create();
        $vip = $this->vip();
        $pdo = new \PDOException("dup");
        $pdo->errorInfo = ["23000", 1062, "dup"];
        Event::listen("eloquent.created: " . \Modules\Vip\Entities\UserVip::class, function () use ($pdo) {
            throw new \Illuminate\Database\QueryException("mysql", "insert into users_vips", [], $pdo);
        });
        Log::spy();

        $this->assertFalse(app(EloquentVipGrant::class)->addVipToUser($user, $vip, 7, null, "rb-test", 1));
        Log::shouldHaveReceived("error")->withArgs(fn ($m) => str_contains((string) $m, "addVipToUser: grant not written"))->once();
    }

}
