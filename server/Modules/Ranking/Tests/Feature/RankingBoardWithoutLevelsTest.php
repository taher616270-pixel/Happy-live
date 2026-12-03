<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use App\Support\UserExtensions;
use ReflectionProperty;
use Modules\Ranking\Tests\Support\CallsTheRankingApi;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The ranking requires the users of the base only. A board with rows, on a server where the level ladders are not installed (nobody
 * registered getImageReceiverOrSender on User), is answered: the own card's level image is blank. It failed with a 407.
 */
final class RankingBoardWithoutLevelsTest extends RegressionTestCase
{
    use CallsTheRankingApi;

    private const LADDER_METHOD = 'getImageReceiverOrSender';

    /** @var array<string, mixed> what the levels feature registered, taken out for this test and put back after it */
    private array $ladder = [];

    protected function setUp(): void
    {
        parent::setUp();
        $methods = new ReflectionProperty(UserExtensions::class, 'methods');
        $all = $methods->getValue();
        if (array_key_exists(self::LADDER_METHOD, $all)) {
            $this->ladder = [self::LADDER_METHOD => $all[self::LADDER_METHOD]];
            unset($all[self::LADDER_METHOD]);
            $methods->setValue(null, $all);
        }
    }

    protected function tearDown(): void
    {
        if ($this->ladder !== []) {
            $methods = new ReflectionProperty(UserExtensions::class, 'methods');
            $methods->setValue(null, $methods->getValue() + $this->ladder);
        }
        parent::tearDown();
    }

    public function test_a_board_with_rows_is_answered_where_the_level_ladders_are_not_installed(): void
    {
        $this->assertArrayNotHasKey('getImageReceiverOrSender', UserExtensions::registered()['methods'], 'this test is about a server with no ladders');
        $this->signIn();
        $a = $this->makeUser();
        $b = $this->makeUser();
        $this->boardOf([$a->id => 900, $b->id => 400]);

        foreach ([1, 2, 3, 4, 6] as $class) {
            foreach ([0, 1, 2, 3, 4] as $type) {
                $response = $this->postJson($this->rankingUrl(), ['class' => $class, 'type' => $type, 'is_home' => 0]);
                $response->assertOk();
                $this->assertTrue((bool) $response->json('success'), "class {$class} type {$type}");
            }
        }
    }
}
