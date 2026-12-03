<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use Modules\Ranking\Tests\Support\CallsTheRankingApi;
use Tests\Feature\Regression\RegressionTestCase;

/** POST /api/ranking with a class or type nobody defined is a real 422 with no data; it was wrapped as a 200 success with an empty body. */
final class RankingBoardRefusesBadParamsTest extends RegressionTestCase
{
    use CallsTheRankingApi;

    public function test_a_class_or_type_nobody_defined_is_a_422_with_no_data(): void
    {
        $this->signIn();

        foreach ([['class' => 9, 'type' => 1], ['class' => 1, 'type' => 9], ['class' => 0, 'type' => 1], ['class' => 1, 'type' => -1]] as $bad) {
            $response = $this->postJson($this->rankingUrl(), $bad);
            $response->assertStatus(422);
            $this->assertFalse((bool) $response->json('success'), json_encode($bad));
            $this->assertNull($response->json('data'));
        }
    }

    public function test_a_caller_with_no_token_is_refused_on_both_routes(): void
    {
        $this->postJson($this->rankingUrl(), ['class' => 1, 'type' => 1])->assertUnauthorized();
        $this->getJson($this->rankingUrl('/top_user_ranking'))->assertUnauthorized();
    }
}
