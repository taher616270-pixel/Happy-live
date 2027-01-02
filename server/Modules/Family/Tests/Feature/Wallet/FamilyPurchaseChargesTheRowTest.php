<?php

namespace Modules\Family\Tests\Feature\Wallet;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Family\Services\FamilyService;
use Modules\Wallet\Exceptions\NotInfMoneyException;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Buying a family is one conditional UPDATE whose affected-row count is the balance check. The competing debit commits on a second PDO handle, where another PHP-FPM worker would land, so no
 * transaction trait: a wrapped test hides its rows from the other connection.
 */
class FamilyPurchaseChargesTheRowTest extends TestCase
{
    use AppliesPanelBans;

    /** @var list<int> */
    private array $users = [];

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake();
        Cache::flush();
        config(['database.connections.race' => config('database.connections.mysql')]);
    }

    protected function tearDown(): void
    {
        DB::setDefaultConnection('mysql');
        DB::purge('race');
        if ($this->users) {
            $families = DB::table('families')->whereIn('user_id', $this->users)->pluck('id')->all();
            DB::table('family_user')->whereIn('user_id', $this->users)->delete();
            DB::table('families')->whereIn('id', $families)->delete();
            DB::table('user_coin_logs')->whereIn('user_id', $this->users)->delete();
            DB::table('users')->whereIn('id', $this->users)->delete();
        }

        parent::tearDown();
    }

    private function holder(int $balance): User
    {
        $user = $this->appUser(['coin_balance' => $balance, 'family_id' => null]);
        $this->users[] = $user->id;

        return $user->refresh();
    }

    private function balance(int $userId): ?int
    {
        $value = DB::table('users')->where('id', $userId)->value('coin_balance');

        return $value === null ? null : (int) $value;
    }

    private function concurrentDebit(int $userId, int $amount): void
    {
        DB::setDefaultConnection('race');

        try {
            DB::table('users')->where('id', $userId)->where('coin_balance', '>=', $amount)
                ->update(['coin_balance' => DB::raw('coin_balance - ' . $amount)]);
        } finally {
            DB::setDefaultConnection('mysql');
        }
    }

    private function createFamily(User $user, int $price)
    {
        $request = Request::create('/', 'POST', ['name' => 'QA-family', 'introduce' => 'x', 'notice' => 'y']);
        $request->setUserResolver(fn () => $user);

        return app(FamilyService::class)->create($user, $request, $price);
    }

    public function test_a_family_the_row_cannot_pay_for_is_not_created(): void
    {
        $founder = $this->holder(1000);

        $inFlight = User::find($founder->id);
        $this->concurrentDebit($founder->id, 700);

        $thrown = null;
        try {
            $this->createFamily($inFlight, 500);
        } catch (\Throwable $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(NotInfMoneyException::class, $thrown);
        $this->assertSame(300, $this->balance($founder->id));
        $this->assertSame(0, (int) DB::table('families')->where('user_id', $founder->id)->count());
        $this->assertSame(0, (int) DB::table('family_user')->where('user_id', $founder->id)->count());
        $this->assertSame(0, (int) DB::table('user_coin_logs')->where('user_id', $founder->id)->count());
    }

    public function test_a_paid_family_is_created_and_the_founder_is_in_it(): void
    {
        $founder = $this->holder(1000);

        $family = $this->createFamily($founder, 500);

        $this->assertSame(500, $this->balance($founder->id));
        $this->assertSame(1, (int) DB::table('families')->where('user_id', $founder->id)->count());
        $this->assertSame(1, (int) DB::table('family_user')->where('user_id', $founder->id)->where('family_id', $family->id)->count());

        $log = DB::table('user_coin_logs')->where('user_id', $founder->id)->latest('id')->first();
        $this->assertSame(-500.0, (float) $log->amount);
        $this->assertSame(1000.0, (float) $log->amount_before);
    }
}
