<?php

declare(strict_types=1);

namespace Modules\Moment\Tests\Feature;

use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftLog;
use App\Models\User;
use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\MomentCommint;
use Modules\Moment\Entities\MomentLikes;
use Tests\TestCase;

/**
 * What the base asks the moments, and the three gift-side relations the base models used to declare: the base reads no moment
 * table, the feature answers through FeatureCalls (moments.user_statistic / moments.user_views) and gives Gift / GiftLog their
 * relations from its provider. Real rows.
 */
final class MomentBaseAnswersTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Moment\Tests\Support\RequiresFeatures;

    public function test_the_statistic_counts_what_the_user_made_for_today_a_period_and_ever(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        $today = Moment::query()->create(['user_id' => $me->id, 'description' => 'today']);
        $old = Moment::query()->create(['user_id' => $me->id, 'description' => 'old']);
        DB::table('moment')->where('id', $old->id)->update(['created_at' => Carbon::now()->subMonths(3)]);
        Moment::query()->create(['user_id' => $other->id, 'description' => 'not mine']);
        MomentLikes::query()->create(['user_id' => $me->id, 'moment_id' => $today->id]);
        MomentLikes::query()->create(['user_id' => $other->id, 'moment_id' => $today->id]);
        $c = MomentCommint::query()->create(['user_id' => $me->id, 'moment_id' => $today->id, 'comment' => 'a']);
        DB::table('moment_user_comments')->where('id', $c->id)->update(['created_at' => Carbon::now()->subMonths(3)]);
        MomentCommint::query()->create(['user_id' => $me->id, 'moment_id' => $today->id, 'comment' => 'b']);

        $start = Carbon::now()->startOfMonth();
        $end = Carbon::now()->endOfMonth();
        $call = fn (int $type) => FeatureCalls::call('moments.user_statistic', null, $me->id, $type, $start, $end);

        $this->assertSame(['upload' => 1, 'likes' => 1, 'comments' => 1], $call(0), 'today');
        $this->assertSame(['upload' => 1, 'likes' => 1, 'comments' => 1], $call(1), 'this month');
        $this->assertSame(['upload' => 2, 'likes' => 1, 'comments' => 2], $call(2), 'ever');
    }

    public function test_the_views_are_the_sum_of_the_users_own_moments_only(): void
    {
        $me = User::factory()->create();
        $other = User::factory()->create();
        Moment::query()->forceCreate(['user_id' => $me->id, 'description' => 'a', 'views_count' => 5]);
        Moment::query()->forceCreate(['user_id' => $me->id, 'description' => 'b', 'views_count' => 7]);
        Moment::query()->forceCreate(['user_id' => $other->id, 'description' => 'c', 'views_count' => 100]);

        $this->assertSame(12, \App\Support\UserPayload::shares('total_views', $me->id), 'this user has no reels, so the total is the moments share');
        $this->assertSame(0, \App\Support\UserPayload::shares('total_views', User::factory()->create()->id));
    }

    public function test_the_feature_owns_its_call_and_without_it_the_callers_default_comes_back(): void
    {
        $this->assertSame('moment', FeatureCalls::registered()['moments.user_statistic']);

        // take ONLY the moment entry out of the registry for a moment, then put it back exactly
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $property->setAccessible(true);
        $all = $property->getValue();
        $property->setValue(null, array_diff_key($all, array_flip(['moments.user_statistic'])));
        try {
            $this->assertSame('none', FeatureCalls::call('moments.user_statistic', 'none', 1, 0, Carbon::now(), Carbon::now()));
        } finally {
            $property->setValue(null, $all);
        }
        $this->assertTrue(FeatureCalls::has('moments.user_statistic'));
    }

    public function test_a_gift_log_gets_its_moment_relation_from_the_feature_not_from_a_method_and_the_gift_gets_none(): void
    {
        $this->requireFeatures('Gifts');
        $this->assertFalse(method_exists(GiftLog::class, 'moment'));
        $onTheGift = (new Gift())->isRelation('moments') ? (new Gift())->moments() : null;
        $this->assertNotInstanceOf(\Illuminate\Database\Eloquent\Relations\BelongsToMany::class, $onTheGift, 'the moments put no real relation on the gift model');

        $author = User::factory()->create();
        $moment = Moment::query()->create(['user_id' => $author->id, 'description' => 'p']);
        $log = new GiftLog(['moent_id' => $moment->id]);
        $this->assertSame($moment->id, $log->moment()->getResults()?->id);
        $this->assertSame('moent_id', $log->moment()->getForeignKeyName());
    }
}
