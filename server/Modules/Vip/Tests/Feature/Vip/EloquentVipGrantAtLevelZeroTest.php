<?php

declare(strict_types=1);

namespace Modules\Vip\Tests\Feature\Vip;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Entities\UserVip;
use Modules\Vip\Services\EloquentVipGrant;
use Tests\TestCase;

/**
 * The grant port with NO transaction around it (level 0), the case of the callers in the middle of a loop (HostLevelService, RoleRewards,
 * CoupleRewards): a deadlock there ends only the grant's own transaction, so the port keeps its promise - logged, answered false, the
 * loop goes on. No DatabaseTransactions on purpose (the level has to be 0); what the test creates it deletes.
 */
final class EloquentVipGrantAtLevelZeroTest extends TestCase
{
    /** the class deletes what it creates in tearDown (the base class would otherwise snapshot the whole database) */
    public static function cleansItsOwnCommittedRows(): bool
    {
        return true;
    }

    private ?int $userId = null;

    private ?int $vipId = null;

    protected function tearDown(): void
    {
        if ($this->userId !== null) {
            DB::table('users_vips')->where('user_id', $this->userId)->delete();
            DB::table('users')->where('id', $this->userId)->delete();
        }
        if ($this->vipId !== null) {
            DB::table('o_vips')->where('id', $this->vipId)->delete();
        }
        parent::tearDown();
    }

    /** @return array<string, array{int, string}> */
    public static function concurrencyErrors(): array
    {
        return ['deadlock 1213' => [1213, 'query'], 'lock wait timeout 1205' => [1205, 'query'], 'DeadlockException' => [1213, 'laravel']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('concurrencyErrors')]
    public function test_with_no_transaction_around_a_concurrency_error_is_logged_and_answered_false(int $code, string $kind): void
    {
        $this->assertSame(0, DB::transactionLevel(), 'this test must run with no transaction around');
        $user = User::factory()->create();
        $this->userId = (int) $user->id;
        $taken = array_merge(DB::table('wares')->pluck('level')->all(), DB::table('o_vips')->pluck('level')->all());
        $level = array_values(array_diff(range(40, 120), array_map('intval', $taken)))[0];
        $this->vipId = (int) DB::table('o_vips')->insertGetId([
            'level' => $level, 'name' => 'l0-vip', 'price' => 1, 'expire' => 30, 'img' => 'ovip/l0.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $vip = OVip::findOrFail($this->vipId);

        $pdo = new \PDOException('simulated ' . $code);
        $pdo->errorInfo = ['HY000', $code, 'simulated'];
        Event::listen('eloquent.created: ' . UserVip::class, function () use ($kind, $pdo) {
            throw $kind === 'laravel'
                ? new \Illuminate\Database\DeadlockException('Deadlock found when trying to get lock', 1213, $pdo)
                : new \Illuminate\Database\QueryException('mysql', 'insert into users_vips', [], $pdo);
        });
        Log::spy();

        $granted = app(EloquentVipGrant::class)->addVipToUser($user, $vip, 7, null, 'l0-test', 1);

        $this->assertFalse($granted, 'the promise to the loop callers: false, not an exception');
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, DB::table('users_vips')->where('user_id', $this->userId)->count());
        Log::shouldHaveReceived('error')->withArgs(fn ($m) => str_contains((string) $m, 'addVipToUser: grant not written'))->once();
    }
}
