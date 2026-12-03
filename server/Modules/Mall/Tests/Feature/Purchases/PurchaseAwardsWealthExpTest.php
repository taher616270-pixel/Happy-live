<?php

namespace Modules\Mall\Tests\Feature\Purchases;

use App\Admin\Support\PanelSlots;
use App\Facades\CustomNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Mall\Models\Pack;
use Modules\Mall\Models\Ware;
use Modules\Mall\Services\MallService;
use Tests\Feature\Regression\RegressionTestCase;

/** A purchase raises the buyer's wealth exp through the levels call, once per purchase; a gift, a refusal, or no levels feature raises nothing and breaks nothing. */
class PurchaseAwardsWealthExpTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\OpensTheWallet;

    /** @var list<array> */
    private array $awards = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWallet();
        Queue::fake();
        Http::fake();
        CustomNotification::spy();
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        $this->awards = [];
        // the real levels call (when that feature is installed) is set aside for the test and put back after it
        $this->savedCalls = $this->calls();
        $this->setCalls(array_diff_key($this->savedCalls, ['levels.award_exp' => 1]));
    }

    protected function tearDown(): void
    {
        $this->setCalls($this->savedCalls);
        parent::tearDown();
    }

    private array $savedCalls = [];

    private function calls(): array
    {
        $property = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');

        return $property->getValue();
    }

    private function setCalls(array $calls): void
    {
        (new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls'))->setValue(null, $calls);
    }

    private function levelsListening(): void
    {
        \App\Support\FeatureCalls::register('levels.award_exp', 'mall', function (int $user, string $ladder, string $source, int $amount, string $key): int {
            $this->awards[] = compact('user', 'ladder', 'source', 'amount', 'key');

            return $amount;
        });
    }

    private function ware(int $price = 100): Ware
    {
        return Ware::query()->create([
            'name' => 'QA-exp-' . uniqid(), 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => 4, 'get_type' => 4,
            'price' => $price, 'expire' => 7, 'num' => 1,
        ]);
    }

    public function test_a_purchase_awards_the_total_price_as_wealth_exp_keyed_by_its_ledger_line(): void
    {
        $this->levelsListening();
        $buyer = $this->makeUser(['coin_balance' => 1000]);

        $response = app(MallService::class)->buyWares($buyer, $this->ware(100)->id, 2);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertCount(1, $this->awards);
        $ledgerId = DB::table('user_coin_logs')->where('user_id', $buyer->id)->value('id');
        $this->assertSame(
            ['user' => $buyer->id, 'ladder' => 'wealth', 'source' => 'mall.purchase', 'amount' => 200, 'key' => 'mall:' . $ledgerId],
            $this->awards[0]
        );
    }

    public function test_two_purchases_get_two_different_keys(): void
    {
        $this->levelsListening();
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(100);

        app(MallService::class)->buyWares($buyer, $ware->id, 1);
        app(MallService::class)->buyWares($buyer, $ware->id, 1);

        $this->assertCount(2, $this->awards);
        $this->assertNotSame($this->awards[0]['key'], $this->awards[1]['key']);
    }

    public function test_a_gift_and_a_refused_purchase_award_nothing(): void
    {
        $this->levelsListening();
        $sender = $this->makeUser(['coin_balance' => 1000]);
        $receiver = $this->makeUser(['coin_balance' => 0]);
        $poor = $this->makeUser(['coin_balance' => 1]);

        app(MallService::class)->sendWare($sender, $this->ware(100)->id, $receiver->id, 1);
        app(MallService::class)->buyWares($poor, $this->ware(100)->id, 1);

        $this->assertSame([], $this->awards);
    }

    public function test_a_levels_call_that_throws_does_not_undo_the_paid_purchase(): void
    {
        \App\Support\FeatureCalls::register('levels.award_exp', 'mall', function (): int {
            throw new \RuntimeException('levels is down');
        });
        $buyer = $this->makeUser(['coin_balance' => 1000]);
        $ware = $this->ware(100);

        $response = app(MallService::class)->buyWares($buyer, $ware->id, 1);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(900, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
        $this->assertSame(1, DB::table('user_coin_logs')->where('user_id', $buyer->id)->count());
        $this->assertSame(1, Pack::query()->where('user_id', $buyer->id)->where('target_id', $ware->id)->count());
    }

    public function test_without_the_levels_feature_the_purchase_still_succeeds(): void
    {
        $this->assertFalse(\App\Support\FeatureCalls::has('levels.award_exp'));
        $buyer = $this->makeUser(['coin_balance' => 1000]);

        $response = app(MallService::class)->buyWares($buyer, $this->ware(100)->id, 1);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(900, (int) DB::table('users')->where('id', $buyer->id)->value('coin_balance'));
    }

    public function test_the_store_registers_its_exp_source_for_the_levels_work_settings(): void
    {
        $slot = PanelSlots::get('levels.exp_sources', 'mall.purchase');

        $this->assertSame('wealth', $slot['ladder']);
        $this->assertSame('mall::exp.purchase', $slot['name']);
        $this->assertSame('Store purchase', __('mall::exp.purchase', [], 'en'));
    }
}
