<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use App\Admin\Controllers\ToastsItsMessage;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Http\Controllers\MomentUserGiftsController;
use Tests\TestCase;

/**
 * The gift controller of the moments reads a refusal through the base's ToastsItsMessage, not through the wallet's or the gifts' own classes:
 * a refusal that carries a shortfall answers 407 with it, any other marked refusal answers its message, and an unmarked failure is not echoed.
 * The two feed_gifts calls are faked for the test, so it runs with or without the gifts feature.
 */
final class MomentGiftRefusalNamesNoOtherFeatureTest extends TestCase
{
    private array $savedCalls;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('requires the real MySQL test DB');
        }
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $this->savedCalls = $property->getValue();
        $property->setValue(null, []);
        FeatureCalls::register('feed_gifts.find', 'moments', fn () => (object) ['id' => 5, 'type' => 2, 'price' => 10]);
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        DB::rollBack();
        (new \ReflectionProperty(FeatureCalls::class, 'calls'))->setValue(null, $this->savedCalls);
        parent::tearDown();
    }

    private function sendRefusedBy(\Throwable $refusal): \Illuminate\Http\JsonResponse
    {
        FeatureCalls::register('feed_gifts.send', 'moments', function () use ($refusal) {
            throw $refusal;
        });
        $sender = User::factory()->create();
        $momentId = DB::table('moment')->insertGetId(['user_id' => User::factory()->create()->id, 'description' => 'QA', 'created_at' => now(), 'updated_at' => now()]);
        $request = Request::create('/', 'POST', ['gift_id' => 5, 'num' => 2]);
        $request->setUserResolver(fn () => $sender);

        return (new MomentUserGiftsController())->store($request, $momentId);
    }

    public function test_a_refusal_with_a_shortfall_answers_407_with_the_numbers(): void
    {
        $refusal = new class ('Not enough coins') extends \Exception implements ToastsItsMessage {
            public readonly ?int $required;
            public readonly ?int $available;

            public function __construct(string $message)
            {
                parent::__construct($message);
                $this->required = 100;
                $this->available = 30;
            }
        };

        $response = $this->sendRefusedBy($refusal);

        $this->assertSame(407, $response->getStatusCode());
        $this->assertSame(['success' => false, 'message' => 'Not enough coins', 'data' => null, 'required' => 100, 'available' => 30, 'paginates' => null], $response->getData(true));
    }

    public function test_any_other_marked_refusal_answers_its_message(): void
    {
        $refusal = new class ('This gift needs a higher level') extends \Exception implements ToastsItsMessage {
        };

        $response = $this->sendRefusedBy($refusal);

        $this->assertGreaterThanOrEqual(400, $response->getStatusCode());
        $this->assertSame('This gift needs a higher level', $response->getData(true)['message']);
        $this->assertFalse($response->getData(true)['success']);
    }

    public function test_an_unmarked_failure_is_not_turned_into_an_answer_that_echoes_it(): void
    {
        $this->expectException(\RuntimeException::class);

        $this->sendRefusedBy(new \RuntimeException('SQLSTATE[42S02]: table secret_table'));
    }

    public function test_the_controller_names_no_wallet_or_gifts_class(): void
    {
        $source = (string) file_get_contents(base_path('Modules/Moment/Http/Controllers/MomentUserGiftsController.php'));

        $this->assertDoesNotMatchRegularExpression('~Modules.(Wallet|Gifts).~', $source);
    }
}
