<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature\Users;

use Modules\Levels\Events\UserLevelChanged;
use App\Events\Users\UserRegistered;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Levels\Entities\LevelTier;
use Tests\TestCase;

/**
 * PORT-EV1: base.user_registered and base.user_level_changed. Both reach their listeners only after the commit of the
 * transaction that wrote the row, with no transaction of the base open, once per write.
 */
#[\PHPUnit\Framework\Attributes\Group('needs:PaymentGateways')]
#[\PHPUnit\Framework\Attributes\Group('needs:LevelsCharge')]
final class UserRegisteredAndLevelChangedEventTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Levels\Tests\Support\RequiresFeatures;

    private int $baseLevel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('PaymentGateways', 'LevelsCharge');
        $this->baseLevel = DB::transactionLevel(); // the test's own wrapper
    }

    private function user(array $attrs = []): User
    {
        return User::factory()->create($attrs + ['uid' => (string) random_int(10000000, 99999999)]);
    }

    /** @return array<int, array> */
    private function listenLevels(): \ArrayObject
    {
        $seen = new \ArrayObject();
        Event::listen(UserLevelChanged::class, function (UserLevelChanged $e) use ($seen) {
            $seen[] = [$e->userId, $e->kind, $e->oldLevel, $e->newLevel, DB::transactionLevel()];
        });

        return $seen;
    }

    public function test_registered_fires_once_after_the_commit_with_no_transaction_open_and_a_source(): void
    {
        $seen = new \ArrayObject();
        Event::listen(UserRegistered::class, function (UserRegistered $e) use ($seen) {
            $seen[] = [$e->userId, $e->source, DB::transactionLevel()];
        });

        $user = null;
        DB::transaction(function () use (&$user, $seen) {
            $user = $this->user(['google_id' => 'g-' . random_int(1, 999999999), 'phone' => null]);
            $this->assertCount(0, $seen, 'nothing is told while the signup transaction is still open');
        });

        $this->assertSame([[$user->id, 'google', $this->baseLevel]], $seen->getArrayCopy());
    }

    public function test_registered_never_fires_for_a_signup_that_rolled_back(): void
    {
        $seen = new \ArrayObject();
        Event::listen(UserRegistered::class, function (UserRegistered $e) use ($seen) {
            $seen[] = $e->userId;
        });

        try {
            DB::transaction(function () {
                $this->user();
                throw new \RuntimeException('signup failed later');
            });
        } catch (\RuntimeException) {
        }

        $this->assertCount(0, $seen);
    }

    public function test_a_save_that_moves_a_level_tells_once_after_the_commit_and_one_that_does_not_tells_nothing(): void
    {
        $user = $this->user(['sender_level' => 3]);
        $seen = $this->listenLevels();

        DB::transaction(function () use ($user, $seen) {
            $user->sender_level = 5;
            $user->save();
            $this->assertCount(0, $seen, 'not before the commit');
        });
        $this->assertSame([[$user->id, UserLevelChanged::KIND_SENDER, 3, 5, $this->baseLevel]], $seen->getArrayCopy());

        $user->name = 'renamed';
        $user->save();
        $user->sender_level = 5;
        $user->save();
        $this->assertCount(1, $seen, 'a save that leaves every level alone says nothing');
    }

    public function test_a_level_write_that_rolls_back_tells_nobody(): void
    {
        $user = $this->user(['received_level' => 1]);
        $seen = $this->listenLevels();

        try {
            DB::transaction(function () use ($user) {
                $user->received_level = 9;
                $user->save();
                throw new \RuntimeException('gift failed later');
            });
        } catch (\RuntimeException) {
        }

        $this->assertCount(0, $seen);
    }

    public function test_two_moves_in_one_transaction_tell_twice_in_write_order(): void
    {
        $user = $this->user(['sender_level' => 1]);
        $seen = $this->listenLevels();

        DB::transaction(function () use ($user) {
            $user->sender_level = 2;
            $user->save();
            $user->sender_level = 4;
            $user->save();
        });

        $this->assertSame([[1, 2], [2, 4]], array_map(fn ($r) => [$r[2], $r[3]], $seen->getArrayCopy()));
    }

    public function test_a_charge_moves_the_charge_level_and_tells(): void
    {
        LevelTier::query()->where('type', 5)->delete();
        foreach ([[1, 1000], [2, 10000]] as [$level, $exp]) {
            LevelTier::query()->create(['type' => 5, 'level' => $level, 'exp' => $exp, 'img' => 'x', 'di' => 0, 'co' => 0]);
        }
        LevelTier::flushLevelCaches();
        $user = $this->user(['charge_level' => 0, 'total_charge_coins' => 0, 'sub_charger_coins' => 0]);
        $tier = LevelTier::query()->where('type', 5)->where('exp', '>', 0)->orderBy('exp')->firstOrFail();
        $expected = (int) LevelTier::query()->where('type', 5)->where('exp', '<=', $tier->exp)->orderByDesc('exp')->value('level');
        $this->assertGreaterThan(0, $expected);
        $seen = $this->listenLevels();

        $this->charge($user->id, (int) $tier->exp);

        $this->assertSame([[$user->id, UserLevelChanged::KIND_CHARGE, 0, $expected, $this->baseLevel]], $seen->getArrayCopy());
    }

    public function test_a_listener_that_throws_cannot_fail_the_write(): void
    {
        $user = $this->user(['sender_level' => 1]);
        Event::listen(UserLevelChanged::class, function () {
            throw new \RuntimeException('listener bug');
        });
        $user->sender_level = 2;
        $user->save();

        $this->assertSame(2, (int) User::find($user->id)->sender_level);
    }

    /** a charge as the charge feature books it: the total moves, then the named event tells */
    private function charge($userId, int $amount): void
    {
        \Illuminate\Support\Facades\DB::table('users')->where('id', $userId)->update([
            'total_charge_coins' => \Illuminate\Support\Facades\DB::raw('GREATEST(0, COALESCE(total_charge_coins, 0) + (' . $amount . '))'),
        ]);
        event('user.charge_added', [(int) $userId]);
    }
}