<?php

namespace Modules\Gifts\Tests\Feature;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Services\UpdateUserWhenSendGift;
use Tests\TestCase;

/**
 * What a sender spent is told to the gift medals (gift_medals.add_sent) once the send has committed: a send that rolls back tells nothing,
 * a zero tells nothing, and a medal that fails never fails the paid gift. The answer that was registered is put back after the test.
 */
class RecordSentMedalTest extends TestCase
{
    /** @var list<array{int,int}> */
    private array $told = [];

    private ?array $before = null;

    protected function setUp(): void
    {
        parent::setUp();
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls = $property->getValue();
        $this->before = $calls['gift_medals.add_sent'] ?? null;
        $calls['gift_medals.add_sent'] = ['owner' => 'gift_medals', 'fn' => function (int $user, $coins, $gift) {
            $this->told[] = [$user, (int) $coins, (int) $gift];
        }];
        $property->setValue(null, $calls);
        $this->told = [];
    }

    protected function tearDown(): void
    {
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls = $property->getValue();
        if ($this->before === null) {
            unset($calls['gift_medals.add_sent']);
        } else {
            $calls['gift_medals.add_sent'] = $this->before;
        }
        $property->setValue(null, $calls);
        parent::tearDown();
    }

    private function medalDown(): void
    {
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls = $property->getValue();
        $calls['gift_medals.add_sent'] = ['owner' => 'gift_medals', 'fn' => function () {
            throw new \RuntimeException('medal down');
        }];
        $property->setValue(null, $calls);
    }

    public function test_it_tells_the_medals_after_the_commit_and_not_before(): void
    {
        DB::beginTransaction();
        (new UpdateUserWhenSendGift())->recordSentMedal(7, 300, 41);
        $this->assertSame([], $this->told, 'told before the commit');
        DB::commit();
        $this->assertSame([[7, 300, 41]], $this->told);
    }

    public function test_a_rolled_back_send_tells_nothing(): void
    {
        DB::beginTransaction();
        (new UpdateUserWhenSendGift())->recordSentMedal(7, 300, 41);
        DB::rollBack();
        $this->assertSame([], $this->told);
    }

    public function test_zero_tells_nothing(): void
    {
        (new UpdateUserWhenSendGift())->recordSentMedal(7, 0, 41);
        $this->assertSame([], $this->told);
    }

    public function test_a_send_with_no_gift_tells_nothing(): void
    {
        (new UpdateUserWhenSendGift())->recordSentMedal(7, 300, 0);
        $this->assertSame([], $this->told);
    }

    public function test_a_failing_medal_does_not_fail_the_gift(): void
    {
        $this->medalDown();
        DB::beginTransaction();
        (new UpdateUserWhenSendGift())->recordSentMedal(7, 300, 41);
        DB::commit();
        $this->assertTrue(true);
    }
}
