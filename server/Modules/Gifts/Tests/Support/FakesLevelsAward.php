<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Support;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;

/**
 * The gifts give exp through ONE call, `levels.award_exp`, and the levels feature answers it. A test that wants to see what a gift
 * earned installs this answer: it does what the levels do (the same (source, key) is given once, the wealth exp lands on
 * users.total_diamond_send and the charm exp on users.total_diamond_received) and writes down every call, so the test reads both the
 * call and its effect. The answer that was there is put back after the test (FeatureCalls is process-wide).
 *
 * Laravel calls the two hooks by the trait's name.
 */
trait FakesLevelsAward
{
    /** @var list<array{user:int,ladder:string,source:string,amount:int,key:string}> */
    protected array $expAwards = [];

    /** @var array{owner:string,fn:\Closure}|null */
    private ?array $expAnswerBefore = null;

    protected function setUpFakesLevelsAward(): void
    {
        $calls = (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
        $this->expAnswerBefore = $calls['levels.award_exp'] ?? null;
        $this->expAwards = [];
        $this->installLevelsAward();
    }

    protected function tearDownFakesLevelsAward(): void
    {
        $this->removeLevelsAward();
        if ($this->expAnswerBefore !== null) {
            $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
            $calls = $property->getValue();
            $calls['levels.award_exp'] = $this->expAnswerBefore;
            $property->setValue(null, $calls);
        }
    }

    protected function installLevelsAward(): void
    {
        $seen = [];
        $this->removeLevelsAward();
        FeatureCalls::register('levels.award_exp', 'levels', function (int $userId, string $ladder, string $source, int $amount, string $key) use (&$seen): int {
            if ($amount <= 0 || isset($seen[$source . '|' . $key])) {
                return 0;
            }
            $seen[$source . '|' . $key] = true;
            $this->expAwards[] = ['user' => $userId, 'ladder' => $ladder, 'source' => $source, 'amount' => $amount, 'key' => $key];
            DB::table('users')->where('id', $userId)->increment($ladder === 'wealth' ? 'total_diamond_send' : 'total_diamond_received', $amount);

            return $amount;
        });
    }

    /** the levels feature is not installed: nobody answers the call */
    protected function removeLevelsAward(): void
    {
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $calls = $property->getValue();
        unset($calls['levels.award_exp']);
        $property->setValue(null, $calls);
    }

    /** @return list<array{user:int,ladder:string,source:string,amount:int,key:string}> */
    protected function expAwardsOf(int $userId, string $ladder): array
    {
        return array_values(array_filter($this->expAwards, fn (array $a) => $a['user'] === $userId && $a['ladder'] === $ladder));
    }
}
