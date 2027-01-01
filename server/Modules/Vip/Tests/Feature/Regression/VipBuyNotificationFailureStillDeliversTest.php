<?php

namespace Modules\Vip\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Vip\Http\Controllers\Api\VipController;

/**
 * A paid, already-committed VIP must not turn into a 400 because the
 * congratulations push timed out.
 *
 * VipCommon::createUserVip() grants the VIP inside DB::transaction(), then
 * registers a DB::afterCommit() callback that writes an official message and
 * calls Common::send_firebase_notification(). That callback used to have no
 * try/catch of its own. afterCommit() callbacks run from inside the
 * framework's commit() - outside createUserVip()'s own try/catch - so a throw
 * from the FCM call (a timeout, here reproduced with Http::fake throwing
 * ConnectionException) escaped all the way to VipController::buyVip()'s
 * HandlesApiExceptions::wrap(), which answered 400 with the raw cURL message.
 * The coins were gone and the users_vips row existed; the buyer read failure
 * and never got the aristocracy exp or the mybag notification that
 * VipController::buyVip() hands out right after the service call returns,
 * because that call had already thrown.
 *
 * RemainingAbsoluteWritesTest::test_a_paid_vip_is_granted_and_its_ledger_line_is_the_row_it_left
 * proves the same mechanism one layer down (VipService::buyVip() called
 * directly, no Http::fake at all - preventStrayRequests() throws in its
 * place). This test proves the layer above it: the controller must still
 * answer success, and the things the buyer paid for beyond the VIP row -
 * the exp the levels feature is asked for - must still land.
 */
class VipBuyNotificationFailureStillDeliversTest extends RegressionTestCase
{
    use \Modules\Vip\Tests\Support\NeedsTables;

    /** @var list<array> */
    private static array $awards = [];

    /** @var array{owner:string,fn:\Closure}|null the answer the levels feature gave at boot (nothing where levels is not installed) */
    private ?array $expAnswerBefore = null;

    protected function tearDown(): void
    {
        $calls = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        unset($all['levels.award_exp']);
        if ($this->expAnswerBefore !== null) {
            $all['levels.award_exp'] = $this->expAnswerBefore;   // FeatureCalls is process-wide: the real answer goes back for the next test
        }
        $calls->setValue(null, $all);

        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();

        // where the levels feature is installed it already answers this name (a second owner is a LogicException): take its answer out
        // for the test, before anything can skip it, so tearDown always puts it back
        $calls = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $all = $calls->getValue();
        $this->expAnswerBefore = $all['levels.award_exp'] ?? null;
        unset($all['levels.award_exp']);
        $calls->setValue(null, $all);

        $this->needsTheWallet();

        self::$awards = [];
        \App\Support\FeatureCalls::register('levels.award_exp', 'vip', function (...$args) {
            self::$awards[] = $args;

            return 0;
        });

        foreach (['o_vips', 'users_vips'] as $table) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }
    }

    private function oVip(int $price): int
    {
        return (int) DB::table('o_vips')->insertGetId([
            'name'       => 'QA-notif-fail-vip',
            'level'      => random_int(100000, 999999),
            'price'      => $price,
            'expire'     => 30,
            'img'        => 'qa/vip.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function request(array $payload, User $actor): Request
    {
        $request = Request::create('/', 'POST', $payload);
        $request->setUserResolver(fn () => $actor);

        return $request;
    }

    public function test_an_exception_from_the_exp_call_does_not_undo_the_paid_purchase(): void
    {
        \App\Support\FeatureCalls::register('levels.award_exp', 'vip', function (...$args) {
            throw new \RuntimeException('exp store down');
        });
        Http::fake();

        $buyer = $this->makeUser(['coin_balance' => 100000, 'notification_id' => 'qa-fcm-token']);
        $vipId = $this->oVip(price: 5000);

        $response = (new VipController(app(\Modules\Vip\Services\Api\VipService::class)))
            ->buyVip($this->request(['vip_id' => $vipId, 'qty' => 1, 'type' => 0], $buyer));

        $this->assertTrue(json_decode($response->getContent(), true)['success'] ?? false, $response->getContent());
        $this->assertSame(95000, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
        $this->assertSame(1, (int) DB::table('users_vips')->where('user_id', $buyer->id)->count());
        $this->assertSame(1, (int) DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
    }

    public function test_a_notification_timeout_does_not_undo_a_committed_purchase(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: Operation timed out');
        });

        $buyer = $this->makeUser(['coin_balance' => 100000, 'notification_id' => 'qa-fcm-token']);
        $vipId = $this->oVip(price: 5000);

        $response = (new VipController(app(\Modules\Vip\Services\Api\VipService::class)))
            ->buyVip($this->request(['vip_id' => $vipId, 'qty' => 1, 'type' => 0], $buyer));

        $body = json_decode($response->getContent(), true);

        $this->assertTrue(
            $body['success'] ?? false,
            'A committed, paid-for VIP must answer success even though the push timed out. Got: '
            . $response->getContent()
        );

        $this->assertSame(
            95000,
            (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'),
            'The charge must be taken exactly once.'
        );

        $this->assertSame(
            1,
            (int) DB::table('user_coin_logs')->where('user_id', $buyer->id)->count(),
            'Exactly one coin log for the one charge.'
        );

        $this->assertSame(
            1,
            (int) DB::table('users_vips')->where('user_id', $buyer->id)->count(),
            'The VIP the buyer paid for must exist.'
        );

        $row = (int) DB::table('users_vips')->where('user_id', $buyer->id)->value('id');
        $this->assertSame(
            [[$buyer->id, 'wealth', 'vip.purchase', 5000, 'vip:' . $row]],
            self::$awards,
            'The exp for this purchase is asked of levels.award_exp once, for what was paid, keyed by the row the purchase wrote.'
        );
    }
}
