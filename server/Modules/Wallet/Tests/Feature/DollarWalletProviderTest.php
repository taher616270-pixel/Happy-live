<?php

namespace Modules\Wallet\Tests\Feature;

use App\Models\User;
use App\Support\FailedJobs\FailedJobRules;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Entities\UserWallet;
use Modules\Wallet\Jobs\UpdateUserWalletBalances;
use Tests\TestCase;

/**
 * What the dollar half of the wallet's provider wires, with no other feature installed: the user's wallet relation, the available dollars the
 * other features ask for, the failed-job rule of the credit job under both of its names, and a credit job queued while the dollar wallet was the
 * add-on wallet_dollars running once (the payload a worker of that era wrote, the old class name).
 */
final class DollarWalletProviderTest extends TestCase
{
    use DatabaseTransactions;

    private const OLD = 'Modules\\WalletDollars\\Jobs\\UpdateUserWalletBalances';

    private function user(string $tag): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'wd-prov-' . $tag, 'uid' => 'WDV' . random_int(1000000, 9999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function balance(int $userId): ?float
    {
        $row = DB::table('users_wallets')->where('user_id', $userId)->first();

        return $row === null ? null : (float) $row->balance;
    }

    public function test_the_user_has_one_wallet_through_the_relation_named_user_wallet(): void
    {
        $user = $this->user('rel');
        $walletId = DB::table('users_wallets')->insertGetId(['user_id' => $user->id, 'balance' => 12.5, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertInstanceOf(HasOne::class, $user->userWallet());
        $this->assertSame(UserWallet::class, get_class($user->userWallet()->getRelated()));
        $this->assertSame($walletId, (int) $user->userWallet->id);
        $this->assertSame(12.5, (float) $user->userWallet->balance);
    }

    public function test_the_available_dollars_other_features_ask_for_are_the_balance_minus_the_holds(): void
    {
        $user = $this->user('avail');
        DB::table('users_wallets')->insert(['user_id' => $user->id, 'balance' => 100, 'cut_amount' => 5, 'pending_amount' => 20, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(75.0, (float) \App\Support\UserPayload::value(null, 'payable_balance', (int) $user->id, 0));
    }

    public function test_the_credit_job_is_kept_by_the_prune_under_its_new_and_its_old_name_with_the_same_words(): void
    {
        $kept = FailedJobRules::kept();

        $this->assertArrayHasKey(UpdateUserWalletBalances::class, $kept);
        $this->assertArrayHasKey(self::OLD, $kept, 'a credit that failed while the dollar wallet was an add-on is still the only record of a payout');
        $this->assertSame($kept[UpdateUserWalletBalances::class], $kept[self::OLD]);
        $this->assertStringContainsString('queue:retry', $kept[self::OLD]);
        $this->assertSame([], array_keys(FailedJobRules::denied(), self::OLD, true), 'it is replayed, never refused');
    }

    /** the payload a worker of the add-on era wrote: the same object, the old class name */
    private function oldPayload(UpdateUserWalletBalances $job): string
    {
        $new = serialize($job);
        $newPrefix = 'O:' . strlen(UpdateUserWalletBalances::class) . ':"' . UpdateUserWalletBalances::class . '"';
        $this->assertStringStartsWith($newPrefix, $new);

        return json_encode([
            'uuid' => 'wd-prov-' . bin2hex(random_bytes(4)),
            'displayName' => self::OLD,
            'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'maxTries' => null, 'maxExceptions' => null, 'failOnTimeout' => false, 'backoff' => null, 'timeout' => null, 'retryUntil' => null,
            'data' => ['commandName' => self::OLD, 'command' => 'O:' . strlen(self::OLD) . ':"' . self::OLD . '"' . substr($new, strlen($newPrefix))],
        ], JSON_THROW_ON_ERROR);
    }

    public function test_a_job_queued_under_the_old_name_credits_once_even_when_the_worker_runs_it_twice(): void
    {
        $user = $this->user('job');
        $other = $this->user('other');
        $payload = $this->oldPayload(new UpdateUserWalletBalances($user->id, ['user_target_earning' => 40], [], null, 'system', null, 'wd-prov:' . $user->id));

        (new SyncJob($this->app, $payload, 'sync', 'default'))->fire();
        $this->assertSame(40.0, $this->balance($user->id), 'the old-name job credits the dollars it carries');

        (new SyncJob($this->app, $payload, 'sync', 'default'))->fire();   // queue:retry / a redelivery of the same payload
        $this->assertSame(40.0, $this->balance($user->id), 'a second run of the same payload is not a second credit');
        $this->assertSame(1, DB::table('wallet_logs')->where('user_id', $user->id)->count());
        $this->assertNull($this->balance($other->id), 'nobody else got a wallet or a credit');
    }
}
