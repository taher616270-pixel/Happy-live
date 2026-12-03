<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Modules\Ranking\Tests\Support\CallsTheRankingApi;
use Tests\Feature\Regression\RegressionTestCase;

/** GET /api/ranking/top_user_ranking: the pictures of the home cards. It carries the three keys the app reads, and no couples strip the app never reads. */
final class RankingHomePicturesTest extends RegressionTestCase
{
    use CallsTheRankingApi;

    public function test_the_home_pictures_carry_what_the_app_reads_and_nothing_it_never_reads(): void
    {
        $this->signIn();
        $this->boardOf([]);
        Cache::forget('top_user_ranking');
        Cache::forget('top_user_ranking:fresh');

        $response = $this->getJson($this->rankingUrl('/top_user_ranking'));

        $response->assertOk();
        $data = (array) $response->json('data');
        $this->assertSame(['sender', 'receiver', 'top_gamer'], array_keys($data));
        $this->assertIsArray($data['sender']);
        $this->assertIsArray($data['receiver']);
    }
}
