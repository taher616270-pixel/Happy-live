<?php

declare(strict_types=1);

namespace Modules\FsPay\Http {
    use App\Contracts\AnswersWhenFeatureIsOff;

    /** stands for the check of the payment company's signature: it runs before the controller, as a feature writes it */
    class VerifiesTheCompany
    {
        public function handle($request, \Closure $next)
        {
            return $request->header('X-Signature') === 'right' ? $next($request) : response()->json(['message' => 'bad signature'], 401);
        }
    }

    /** one controller with both sides of a purchase; the interface is the one of a job and must open no route */
    class PayController implements \App\Contracts\RunsEvenWhenFeatureIsOff
    {
        public static int $started = 0;

        public static int $paid = 0;

        public function buy()
        {
            self::$started++;

            return response()->json(['link' => 'x']);
        }

        #[AnswersWhenFeatureIsOff]
        public function confirm()
        {
            self::$paid++;

            return response()->json(['ok' => true]);
        }

        public function refund()
        {
            return response()->json(['ok' => true]);
        }
    }

    class ConfirmOnItsOwn
    {
        #[AnswersWhenFeatureIsOff]
        public function __invoke()
        {
            return response()->json(['ok' => true]);
        }
    }
}

namespace Tests\Feature\Features {
    use App\Models\AppFeature;
    use App\Support\FeatureSwitch;
    use Illuminate\Foundation\Testing\DatabaseTransactions;
    use Illuminate\Support\Facades\Route;
    use Modules\FsPay\Http\ConfirmOnItsOwn;
    use Modules\FsPay\Http\PayController;
    use Modules\FsPay\Http\VerifiesTheCompany;
    use Tests\TestCase;

    /**
     * Closing a payment feature in the panel answered 404 to the payment company too, so a person who had already paid got nothing. A controller method
     * marked #[AnswersWhenFeatureIsOff] is served while its feature is off; a new purchase, and every other route of the feature, stays a 404, and
     * the company's signature is checked as before. Every case goes through the HTTP kernel.
     */
    final class AMarkedRouteAnswersWhenItsFeatureIsOffTest extends TestCase
    {
        use DatabaseTransactions;

        private const GATEWAY = 'fs_pay';

        private const PARENT = 'fs_pay_parent';

        protected function setUp(): void
        {
            parent::setUp();
            FeatureSwitch::useManifests(fn (): array => [
                self::PARENT => ['slug' => self::PARENT, 'module' => 'FsPayParent', 'app_switch' => self::PARENT],
                self::GATEWAY => ['slug' => self::GATEWAY, 'module' => 'FsPay', 'app_switch' => self::GATEWAY, 'kind' => 'addon', 'parent' => self::PARENT],
            ]);
            foreach ([self::PARENT, self::GATEWAY] as $slug) {
                AppFeature::updateOrCreate(['slug' => $slug], ['name' => $slug, 'status' => 1]);
            }
            Route::post('/api/fs-pay/buy', [PayController::class, 'buy']);
            // by an alias, as the gateways name their guard: the alias stays registered while the feature is off
            Route::aliasMiddleware('fs-pay.verify', VerifiesTheCompany::class);
            Route::post('/api/fs-pay/confirm', [PayController::class, 'confirm'])->middleware('fs-pay.verify');
            Route::post('/api/fs-pay/refund', [PayController::class, 'refund']);
            Route::post('/api/fs-pay/confirm-own', ConfirmOnItsOwn::class);
            PayController::$started = 0;
            PayController::$paid = 0;
        }

        protected function tearDown(): void
        {
            FeatureSwitch::useManifests(null);
            parent::tearDown();
        }

        private function close(string $slug): void
        {
            AppFeature::where('slug', $slug)->first()->update(['status' => 0]);
        }

        private function confirm(string $signature): \Illuminate\Testing\TestResponse
        {
            return $this->postJson('/api/fs-pay/confirm', [], ['X-Signature' => $signature]);
        }

        public static function switches(): array
        {
            return ['the gateway itself' => [self::GATEWAY], 'the feature it belongs to' => [self::PARENT]];
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('switches')]
        public function test_the_confirmation_of_a_payment_is_served_while_the_feature_is_off(string $closed): void
        {
            $this->close($closed);
            $this->assertFalse(FeatureSwitch::isOn(self::GATEWAY), 'the feature is closed');

            $this->confirm('right')->assertOk();
            $this->assertSame(1, PayController::$paid, 'the confirmation ran');
            $this->postJson('/api/fs-pay/confirm-own')->assertOk();
        }

        public function test_a_second_delivery_reaches_the_feature_too_and_a_feature_that_is_not_there_answers_404(): void
        {
            $this->close(self::GATEWAY);
            // a company sends the same confirmation again: the feature decides that it is the same order, the switch does not
            $this->confirm('right')->assertOk();
            $this->confirm('right')->assertOk();
            $this->assertSame(2, PayController::$paid);
            $this->postJson('/api/fs-not-installed/confirm')->assertNotFound();
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('switches')]
        public function test_a_new_purchase_and_every_unmarked_route_stay_closed(string $closed): void
        {
            $this->postJson('/api/fs-pay/buy')->assertOk();
            $this->close($closed);

            $this->postJson('/api/fs-pay/buy')->assertNotFound();
            $this->assertSame(1, PayController::$started, 'no purchase started after the switch was closed');
            // the same controller, whose class even says a job of it may run: only the method that is marked answers
            $this->postJson('/api/fs-pay/refund')->assertNotFound();
        }

        public function test_the_signature_of_the_company_is_still_checked(): void
        {
            foreach (['open', 'closed'] as $state) {
                if ($state === 'closed') {
                    $this->close(self::GATEWAY);
                }
                $this->confirm('wrong')->assertStatus(401);
                $this->assertSame(0, PayController::$paid, "{$state}: nothing is confirmed without the company's signature");
            }
        }
    }
}
