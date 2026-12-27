<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use App\Contracts\CoinRate as CoinRatePort;
use Modules\Invitation\Jobs\ApplyChargeInvitationCommissionJob;
use Modules\Wallet\Support\ConvertRates;
use App\Models\User;
use Modules\AgencyApp\Services\AgencyWalletHelper;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/**
 * voice-room/meow-live-backend#144 - a committed charge answers success, and its
 * invitation commission is never lost and never paid twice.
 *
 * sendMoneyFoeHost (POST agencies/charge_co_for_users) and
 * ChargeDollarForOwner_to_users (POST agencies/charge_dollar_for_owner) ran
 * UserCommon::UserEarnedInvitation AFTER the charge transaction had committed,
 * inside a try whose catch answered apiResponse(0, $e->getMessage()). A deadlock
 * or any other throw in the commission told the user "failed" for coins that
 * had already moved - so they sent them again - and showed them the raw error.
 *
 * The failure seam is a query listener that throws right after a chosen INSERT:
 * the statement ran, the enclosing transaction rolls it back, exactly like a
 * deadlock on that statement.
 */
class ChargeInvitationCommissionNeverFailsTheChargeTest extends AgencyRegressionTestCase
{
    private const RATE = 50;
    private const PERCENT = 10;
    private const SECRET = 'SQLSTATE[40001]: Deadlock found - qa-internal-detail-144';

    /** Table whose INSERT throws; null = nothing fails. */
    private ?string $failInsertInto = null;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['charges', 'user_code_invitations', 'user_earn_invitations', 'user_settings', 'configs', 'failed_jobs', 'personal_access_tokens', 'agency_wallets'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->markTestSkipped("required table `{$t}` missing in the test DB.");
            }
        }

        Http::fake();
        Cache::put('host_agency', 1);
        Cache::forget('app_feature_status_agencies');

        $this->putSetting('stop_charge', '0');
        $this->putSetting('stop_invite_code', '0');
        // a dollar sent to another user is priced at a percent of the coin price (Wallet 1.19.0): 100% of a price pinned to RATE coins per dollar
        $this->app->instance(CoinRatePort::class, new class (self::RATE) implements CoinRatePort {
            public function __construct(private int $n) {}
            public function current(): int { return $this->n; }
        });
        ConvertRates::set(ConvertRates::USER, ConvertRates::MAX_BP);
        $this->putSetting('withdraw_from_day', '1');
        $this->putSetting('withdraw_to_day', '31');

        DB::table('configs')->updateOrInsert(['name' => 'earn_from_invitation'], ['value' => (string) self::PERCENT]);
        DB::table('configs')->updateOrInsert(['name' => 'invitation_code_date'], ['value' => '0']);
        Cache::forget('all_configs');

        DB::listen(function ($query) {
            if ($this->failInsertInto !== null && str_starts_with($query->sql, "insert into `{$this->failInsertInto}`")) {
                throw new \RuntimeException(self::SECRET);
            }
        });
    }

    // ---- fixtures ----------------------------------------------------------

    private function putSetting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget($key);
    }

    private function actingAsUser(User $user): self
    {
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    /** A receiver invited by an inviter who shows their code: every charge to them earns a commission. */
    private function invitedReceiver(): array
    {
        $inviter = $this->makeUser(['is_logout' => 1]);
        DB::table('user_settings')->updateOrInsert(['user_id' => $inviter->id], ['show_invite_code' => 1]);

        $receiver = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0]);
        DB::table('user_code_invitations')->insert([
            'user_id' => $inviter->id,
            'invited_id' => $receiver->id,
            'invited_charge' => 0,
            'user_percentage' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$inviter, $receiver->fresh()];
    }

    /** A shipping-agency owner whose agency holds $coinBalance coins (sendMoneyFoeHost spends the agency coins since 2026-11-21) and who holds none of his own. */
    private function shippingOwner(int $coinBalance): User
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        $this->shippingAgencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 2, 'status' => 1, 'is_frozen' => 0, 'coins' => $coinBalance, 'country_id' => $this->sharedCountryId()]);

        return $owner->fresh();
    }

    private int $shippingAgencyId = 0;

    /** A host-agency owner whose agency wallet holds $usd (ChargeDollarForOwner's sender). */
    private function hostOwner(float $usd): array
    {
        $owner = $this->makeUser(['coin_balance' => 0, 'earnings_transfer_enabled' => 0, 'is_bd' => 0]);
        $agencyId = $this->insertAgency(['app_owner_id' => $owner->id, 'type' => 1, 'status' => 1, 'is_frozen' => 0, 'country_id' => $this->sharedCountryId()]);
        DB::table('users')->where('id', $owner->id)->update(['agency_id' => $agencyId]);
        AgencyWalletHelper::addBalance($agencyId, (string) $usd, 'agency_commission');

        return [$owner->fresh(), $agencyId];
    }

    private function sendMoney(User $sender, User $receiver, int $coins)
    {
        return $this->actingAsUser($sender)->postJson('/api/agencies/charge_co_for_users', [
            'amount' => $coins, 'to_user_id' => $receiver->id,
        ]);
    }

    private function chargeDollar(User $sender, User $receiver, int $usd)
    {
        return $this->actingAsUser($sender)->postJson('/api/agencies/charge_dollar_for_owner', [
            'type' => 'user', 'id' => $receiver->id, 'amount' => $usd,
        ]);
    }

    private function earnings(User $receiver): \Illuminate\Support\Collection
    {
        return DB::table('user_earn_invitations')->where('user_id', $receiver->id)->where('source_type', 'charge_percentage')->get();
    }

    private function chargesTo(User $receiver): int
    {
        return DB::table('charges')->where('user_id', $receiver->id)->count();
    }

    private function inviterPercentage(User $receiver): float
    {
        return (float) DB::table('user_code_invitations')->where('invited_id', $receiver->id)->value('user_percentage');
    }

    private function coinBalance(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('coin_balance');
    }

    private function assertSuccessWithoutInternals($response): void
    {
        $response->assertStatus(200);
        $this->assertTrue((bool) $response->json('success'), 'A committed charge must answer success. Got: ' . $response->getContent());
        $this->assertStringNotContainsString('qa-internal-detail-144', $response->getContent());
    }

    /** A queue no shipped worker reads is a commission that never runs. */
    public function test_the_commission_queue_is_consumed_by_a_shipped_worker(): void
    {
        $conf = file_get_contents(base_path('docker/jobs-supervisor.conf'));
        foreach (glob(base_path('Modules/Wallet/deploy/supervisor/jobs/*.conf')) ?: [] as $moduleConf) {
            $conf .= "\n" . file_get_contents($moduleConf);
        }
        preg_match_all('/queue:work[^\r\n]*?--queue=([^\s]+)/', $conf, $matches);
        $consumed = array_map('trim', explode(',', implode(',', $matches[1])));

        $this->assertContains(ApplyChargeInvitationCommissionJob::QUEUE, $consumed);
    }

    // ---- sendMoneyFoeHost ----------------------------------------------------

    /**
     * Owner 11-16: a commission is paid on real money only. Since 2026-11-21 sendMoneyFoeHost spends the AGENCY's coins (a wallet spends its own
     * balance only): it is a sale of the agency, which is real money, booked once like the agency's transfer to a person (inline, not queued).
     * (The job's own retry and replay guarantees are pinned with a paying source in the invitation module: InvitationCommissionJobSurvivesFailuresTest.)
     */
    public function test_send_money_answers_success_and_books_the_commission_of_a_sale_of_the_agency(): void
    {
        Queue::fake();
        [, $receiver] = $this->invitedReceiver();
        $sender = $this->shippingOwner(1000);

        $response = $this->sendMoney($sender, $receiver, 300);

        $this->assertSuccessWithoutInternals($response);
        $this->assertSame(1, $this->chargesTo($receiver), 'The charge is persisted once.');
        $this->assertSame(700, (int) DB::table('agencies')->where('id', $this->shippingAgencyId)->value('coins'));
        $this->assertSame(0, $this->coinBalance($sender));
        $this->assertSame(300, $this->coinBalance($receiver));
        $this->assertCount(1, $this->earnings($receiver), 'one commission of the sale');
    }

    /** a port that cannot even be built (a new constructor dependency) or that throws when used */
    private function bindAThrowingPort(): void
    {
        $this->app->bind(\Modules\Wallet\Support\Recharge\RechargeCommission::class, function () {
            throw new \RuntimeException('QA: the commission port is broken');
        });
        \Illuminate\Support\Facades\Log::spy();
    }

    private function assertTheBrokenPortWasLogged(): void
    {
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($m, $c = []) => str_contains($m, 'Post-commit charge step failed') && ($c['error'] ?? null) === 'QA: the commission port is broken')->once();
    }

    public function test_send_money_answers_success_when_the_commission_port_itself_throws(): void
    {
        Queue::fake();
        [, $receiver] = $this->invitedReceiver();
        $sender = $this->shippingOwner(1000);
        $this->bindAThrowingPort();

        $response = $this->sendMoney($sender, $receiver, 300);

        $this->assertSuccessWithoutInternals($response);
        $this->assertSame(1, $this->chargesTo($receiver), 'The charge is persisted once.');
        $this->assertSame(300, $this->coinBalance($receiver));
        // the send is the agency's transfer to a person since 2026-11-21: its commission runs after the commit inside AfterCommit::guarded, which logs the broken port
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($m, $c = []) => str_contains($m, 'charge side effects failed after a committed transfer') && ($c['exception'] ?? null) instanceof \RuntimeException && $c['exception']->getMessage() === 'QA: the commission port is broken')->once();
    }

    public function test_charge_dollar_answers_success_when_the_commission_port_itself_throws(): void
    {
        Queue::fake();
        [, $receiver] = $this->invitedReceiver();
        [$owner] = $this->hostOwner(40);
        $this->bindAThrowingPort();

        $response = $this->chargeDollar($owner, $receiver, 10);

        $this->assertSuccessWithoutInternals($response);
        $this->assertSame(1, $this->chargesTo($receiver), 'The charge is persisted once.');
        $this->assertSame(10 * self::RATE, $this->coinBalance($receiver));
        $this->assertTheBrokenPortWasLogged();
    }

    public function test_send_money_with_the_queue_down_still_answers_success_and_leaves_nothing_to_replay(): void
    {
        [, $receiver] = $this->invitedReceiver();
        $sender = $this->shippingOwner(1000);
        $failedBefore = DB::table('failed_jobs')->count();

        $real = app(Dispatcher::class);
        $this->app->instance(Dispatcher::class, new class ($real) implements Dispatcher {
            public function __construct(private Dispatcher $inner) {}
            public function dispatch($command) { if ($command instanceof ApplyChargeInvitationCommissionJob) { throw new \RuntimeException('QA: queue unreachable'); } return $this->inner->dispatch($command); }
            public function dispatchSync($command, $handler = null) { return $this->inner->dispatchSync($command, $handler); }
            public function dispatchNow($command, $handler = null) { return $this->inner->dispatchNow($command, $handler); }
            public function dispatchAfterResponse($command, $handler = null) { return $this->inner->dispatchAfterResponse($command, $handler); }
            public function chain($jobs = null) { return $this->inner->chain($jobs); }
            public function hasCommandHandler($command) { return $this->inner->hasCommandHandler($command); }
            public function getCommandHandler($command) { return $this->inner->getCommandHandler($command); }
            public function pipeThrough(array $pipes) { return $this->inner->pipeThrough($pipes); }
            public function map(array $map) { return $this->inner->map($map); }
        });

        $response = $this->sendMoney($sender, $receiver, 300);

        $this->assertSuccessWithoutInternals($response);
        $this->assertSame(1, $this->chargesTo($receiver));
        $this->assertCount(1, $this->earnings($receiver), 'the sale of the agency is booked inline, so the queue is never asked');
        $this->assertSame($failedBefore, DB::table('failed_jobs')->count(), 'no commission job was ever made, so none is left to replay');
    }

    public function test_send_money_that_genuinely_fails_answers_failure_without_the_internal_error(): void
    {
        Queue::fake();
        [, $receiver] = $this->invitedReceiver();
        $sender = $this->shippingOwner(1000);

        $this->failInsertInto = 'charges';
        $response = $this->sendMoney($sender, $receiver, 300);
        $this->failInsertInto = null;

        $this->assertFalse((bool) $response->json('success'));
        $this->assertSame(__('api_responses.something_went_wrong'), $response->json('message'));
        $this->assertStringNotContainsString('qa-internal-detail-144', $response->getContent());
        $this->assertSame(0, $this->chargesTo($receiver));
        $this->assertSame(1000, (int) DB::table('agencies')->where('id', $this->shippingAgencyId)->value('coins'), 'A failed charge moves nothing.');
        $this->assertSame(0, $this->coinBalance($receiver));
        Queue::assertNotPushed(ApplyChargeInvitationCommissionJob::class);
    }

    public function test_send_money_business_refusal_keeps_its_readable_message(): void
    {
        Queue::fake();
        $sender = $this->shippingOwner(1000);

        $response = $this->actingAsUser($sender)->postJson('/api/agencies/charge_co_for_users', [
            'amount' => 300, 'to_user_id' => 2147483000,
        ]);

        $this->assertFalse((bool) $response->json('success'));
        $this->assertSame(__('this user not found'), $response->json('message'));
        $this->assertSame(1000, (int) DB::table('agencies')->where('id', $this->shippingAgencyId)->value('coins'));
    }

    // ---- ChargeDollarForOwner_to_users ---------------------------------------

    /** the dollars of earnings turned into coins for a user are not real money in either (owner 11-16): success, persisted once, no commission */
    public function test_charge_dollar_answers_success_and_books_no_commission(): void
    {
        Queue::fake();
        [, $receiver] = $this->invitedReceiver();
        [$owner] = $this->hostOwner(40);

        $response = $this->chargeDollar($owner, $receiver, 10);

        $this->assertSuccessWithoutInternals($response);
        $this->assertSame(1, $this->chargesTo($receiver), 'The charge is persisted once.');
        $this->assertSame(10 * self::RATE, $this->coinBalance($receiver));
        Queue::assertNotPushed(ApplyChargeInvitationCommissionJob::class);
        $this->assertCount(0, $this->earnings($receiver));
    }

    /** a spy in the commission port's place: what each transfer names as the source of its coins */
    private function spyTheCommission(): object
    {
        $spy = new class implements \Modules\Wallet\Support\Recharge\RechargeCommission {
            public array $calls = [];

            public function book(int $userId, int|float|string $amount, int $chargeId = 0, string $source = ''): void
            {
                $this->calls[] = [$userId, (int) $amount, $chargeId, $source];
            }

            public function dispatchForCharge(int $userId, int|float|string $amount, int $chargeId, string $source = ''): void
            {
                $this->book($userId, $amount, $chargeId, $source);
            }
        };
        $this->app->instance(\Modules\Wallet\Support\Recharge\RechargeCommission::class, $spy);

        return $spy;
    }

    /** coins of a shipping agency sent to a user by its owner (since 2026-11-21 the agency's coins, not his own): a sale of the agency, booked as its transfer to a person books it */
    public function test_send_money_names_the_sale_of_the_agency_as_the_source(): void
    {
        $spy = $this->spyTheCommission();
        [, $receiver] = $this->invitedReceiver();
        $sender = $this->shippingOwner(1000);

        $this->assertSuccessWithoutInternals($this->sendMoney($sender, $receiver, 300));

        $this->assertSame([[$receiver->id, 300, 0, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_AGENCY_SALE]], $spy->calls);
    }

    /** dollars of a host agency's earnings turned into a user's coins: the dollar transfer, with its charge row */
    public function test_charge_dollar_names_the_dollar_transfer_as_the_source(): void
    {
        $spy = $this->spyTheCommission();
        [, $receiver] = $this->invitedReceiver();
        [$owner] = $this->hostOwner(40);

        $this->assertSuccessWithoutInternals($this->chargeDollar($owner, $receiver, 10));

        $chargeId = (int) DB::table('charges')->where('user_id', $receiver->id)->value('id');
        $this->assertSame([[$receiver->id, 10 * self::RATE, $chargeId, \Modules\Wallet\Support\Recharge\RechargeCommission::SOURCE_DOLLAR_TRANSFER]], $spy->calls);
    }

    public function test_charge_dollar_that_genuinely_fails_answers_failure_without_the_internal_error(): void
    {
        Queue::fake();
        [, $receiver] = $this->invitedReceiver();
        [$owner, $agencyId] = $this->hostOwner(40);

        $this->failInsertInto = 'charges';
        $response = $this->chargeDollar($owner, $receiver, 10);
        $this->failInsertInto = null;

        $this->assertFalse((bool) $response->json('success'));
        $this->assertSame(__('api_responses.something_went_wrong'), $response->json('message'));
        $this->assertStringNotContainsString('qa-internal-detail-144', $response->getContent());
        $this->assertSame(0, $this->chargesTo($receiver));
        $this->assertSame(0, $this->coinBalance($receiver));
        $this->assertEqualsWithDelta(40.0, AgencyWalletHelper::available(\Modules\AgencyApp\Entities\AgencyWallet::where('agency_id', $agencyId)->first()), 0.001, 'A failed charge leaves the agency wallet intact.');
        Queue::assertNotPushed(ApplyChargeInvitationCommissionJob::class);
    }
}
