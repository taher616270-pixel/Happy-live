<?php

declare(strict_types=1);

namespace Tests\Feature\Users;

use App\Support\Account\AccountForfeiters;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\Concerns\HasAFeatureMap;
use Tests\TestCase;

/**
 * While the settlers of a user run, the user's row is locked: a second delete (the app and the panel at once) or a payout waits for the first and
 * reads the balance it left, so one balance is never given up twice. Committed rows (a second connection has to see the row), removed in tearDown.
 */
final class AccountForfeitersLockTest extends TestCase
{
    use AppliesPanelBans;
    use HasAFeatureMap;

    private ?int $userId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useAStandInFeatureMapWhenTheRealOneIsEmpty();
        $this->declareNoSettlersOfTheInstalledFeatures();
    }

    protected function tearDown(): void
    {
        if ($this->userId !== null) {
            DB::table('users')->where('id', $this->userId)->delete();
        }
        parent::tearDown();
    }

    public function test_the_user_row_is_locked_while_the_settlers_run(): void
    {
        $forfeiters = new AccountForfeiters();
        $this->app->instance(AccountForfeiters::class, $forfeiters);
        $user = $this->appUser(['name' => 'lock-probe']);
        $this->userId = $user->id;
        $probe = null;
        $forfeiters->register('lk_one', 'user', function (int $id) use (&$probe): array {
            $c = config('database.connections.' . config('database.default'));
            $pdo = new \PDO(sprintf('mysql:host=%s;port=%s;dbname=%s', $c['host'], $c['port'], $c['database']), $c['username'], $c['password']);
            $pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
            try {
                $pdo->query('SELECT id FROM users WHERE id = ' . (int) $id . ' FOR UPDATE')->fetchAll();
                $probe = 'second connection got the row';
            } catch (\PDOException) {
                $probe = 'blocked';
            }

            return [];
        });

        $user->delete();

        $this->assertSame('blocked', $probe, 'a second connection must wait while the settlers of the user run');
    }
}
