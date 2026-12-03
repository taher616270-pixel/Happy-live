<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\RewardDuration;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use App\Support\FeatureSwitch;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Support\GiftRewardKind;
use Tests\TestCase;

/**
 * The gift is a reward kind of the Rewards feature (key `gift`): picked from the catalogue, one unit into the bag for the days the reward
 * says. A switched-off gift is still given; a deleted one and a target like "12abc" are skipped; a closed gifts feature gives nothing.
 */
class GiftIsARewardKindTest extends TestCase
{
    use DatabaseTransactions;

    private function switchGifts(bool $open): void
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'gifts'], ['name' => 'Gifts', 'status' => $open ? 1 : 0]);
        FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('gifts');
    }

    protected function tearDown(): void
    {
        \App\Services\AppFeatureService::forgetStatus('gifts');
        parent::tearDown();
    }

    private function spec(int|string $target, ?int $days = null): RewardSpec
    {
        return new RewardSpec('gift', $target, $days === null ? RewardDuration::productDefault() : RewardDuration::days($days));
    }

    private function origin(): GrantOrigin
    {
        return new class implements GrantOrigin {
            public function value(): string
            {
                return 'test';
            }
        };
    }

    private function gift(int $enable = 1): Gift
    {
        return Gift::factory()->create(['name' => 'RK-' . uniqid(), 'price' => 10, 'type' => 1, 'enable' => $enable]);
    }

    public function test_an_existing_gift_is_given_as_one_bag_row_for_the_days_it_says(): void
    {
        $this->switchGifts(true);
        $gift = $this->gift();
        $user = User::factory()->create();

        $out = (new GiftRewardKind())->grant($user->id, $this->spec($gift->id, 5), $this->origin());

        $this->assertTrue($out->isGranted());
        $rows = DB::table('user_gifts')->where('user_id', $user->id)->where('gift_id', $gift->id)->get();
        $this->assertCount(1, $rows);
        $this->assertSame(1, (int) $rows[0]->quantity);
        $this->assertSame(5, (int) $rows[0]->expire);
    }

    public function test_no_days_means_for_good(): void
    {
        $this->switchGifts(true);
        $gift = $this->gift();
        $user = User::factory()->create();

        (new GiftRewardKind())->grant($user->id, $this->spec($gift->id), $this->origin());

        $this->assertSame(0, (int) DB::table('user_gifts')->where('user_id', $user->id)->value('expire'));
    }

    public function test_a_missing_gift_is_skipped_and_writes_nothing(): void
    {
        $this->switchGifts(true);
        $user = User::factory()->create();

        $out = (new GiftRewardKind())->grant($user->id, $this->spec(2000000000), $this->origin());

        $this->assertFalse($out->isGranted());
        $this->assertSame(SkipReason::TargetMissing, $out->reason());
        $this->assertSame(0, DB::table('user_gifts')->where('user_id', $user->id)->count());
    }

    public function test_a_target_that_is_not_a_whole_number_is_skipped(): void
    {
        $this->switchGifts(true);
        $gift = $this->gift();
        $user = User::factory()->create();

        foreach ([$gift->id . 'abc', '1e3', '0', '-1', ''] as $bad) {
            $this->assertSame(SkipReason::TargetMissing, (new GiftRewardKind())->check($this->spec($bad)), "target '{$bad}'");
        }
        $this->assertSame(0, DB::table('user_gifts')->where('user_id', $user->id)->count());
    }

    public function test_a_switched_off_gift_is_still_given(): void
    {
        $this->switchGifts(true);
        $gift = $this->gift(enable: 0);
        $user = User::factory()->create();

        $this->assertTrue((new GiftRewardKind())->grant($user->id, $this->spec($gift->id), $this->origin())->isGranted());
    }

    public function test_a_closed_gifts_feature_gives_nothing(): void
    {
        $this->switchGifts(false);
        $gift = $this->gift();
        $user = User::factory()->create();

        $out = (new GiftRewardKind())->grant($user->id, $this->spec($gift->id), $this->origin());

        $this->assertSame(SkipReason::FeatureClosed, $out->reason());
        $this->assertSame(0, DB::table('user_gifts')->where('user_id', $user->id)->count());
    }

    public function test_the_picker_and_labels(): void
    {
        $this->switchGifts(true);
        $gift = $this->gift();
        $kind = new GiftRewardKind();

        $this->assertSame('gift', $kind->key());
        $this->assertFalse($kind->isAmount());
        $this->assertSame('target_gift', $kind->selectable()['field']);
        $this->assertTrue($kind->selectable()['days']);
        $this->assertSame($gift->name, $kind->labels([(string) $gift->id, 'x'])[$gift->id]['name']);
    }

    public function test_the_provider_names_the_kind_only_behind_a_resolve_of_rewards(): void
    {
        $provider = file_get_contents(base_path('Modules/Gifts/Providers/GiftsServiceProvider.php'));
        $this->assertStringContainsString('callAfterResolving(' . chr(92) . 'Modules' . chr(92) . 'Rewards' . chr(92) . 'Support' . chr(92) . 'RewardKinds::class', $provider);
        $this->assertStringContainsString('GiftRewardKind()', $provider);
        $this->assertStringNotContainsString('use Modules' . chr(92) . 'Rewards', $provider);
    }
}
