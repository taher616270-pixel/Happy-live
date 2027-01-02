<?php

namespace Modules\Family\Tests\Feature;

use Modules\Family\Tests\Support\BaseFactoryColumns;
use Modules\Family\Jobs\SendFamilyLevelUpNotification;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Family\Entities\Family;
use Modules\Family\Entities\FamilyLevel;
use Modules\Family\Entities\FamilyRank;
use Modules\Family\Entities\FamilyUser;
use Modules\Family\Jobs\UpdateFamilyLevelJob;
use Modules\Family\Providers\FamilyServiceProvider;
use Modules\Family\Services\FamilyGiftLevels;
use Modules\Family\Services\FamilyService;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * What the families tell other features, and are told:
 * - a gift to a member tells the families through 'family.gifts_received'; the job adds the coins to the family total
 *   and to today's rank row (atomically, one row per day) and asks for the level-up message only when the level
 *   changed;
 * - the "family-owner" milestone is given and taken back through 'milestones.grant' / 'milestones.revoke'.
 * Real rows throughout.
 */
class FamilyGiftsAndMilestonesTest extends TestCase
{
    use BaseFactoryColumns;
    use AppliesPanelBans;
    use DatabaseTransactions;

    private User $owner;

    private User $member;

    private Family $family;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('needs the MySQL schema');
        }

        $this->owner = $this->appUser();
        $this->member = $this->appUser();
        $this->family = Family::query()->create([
            'name' => 'gifts-' . uniqid(), 'introduce' => 'x', 'notice' => 'y', 'user_id' => $this->owner->id,
            'num' => 20, 'image' => 'families/x.png', 'status' => 1, 'total_diamond' => 0, 'current_level_id' => 0,
        ]);
        foreach ([[$this->owner, 2], [$this->member, 0]] as [$user, $type]) {
            FamilyUser::query()->create(['user_id' => $user->id, 'family_id' => $this->family->id, 'user_type' => $type, 'status' => 1]);
            DB::table('users')->where('id', $user->id)->update(['family_id' => $this->family->id]);
        }
    }

    protected function tearDown(): void
    {
        FamilyServiceProvider::registerFeatureCalls();
        parent::tearDown();
    }

    public function test_a_gift_to_a_member_pushes_the_family_job_on_the_heavy_queue(): void
    {
        Bus::fake();

        FeatureCalls::call('family.gifts_received', null, collect([$this->member]), 500);

        Bus::assertDispatched(UpdateFamilyLevelJob::class, fn ($job) => $job->totalCoinsPerUser === 500 && $job->receivedUsers->first()->is($this->member));
    }

    public function test_the_job_adds_the_coins_to_the_family_and_to_todays_rank_row_once_per_day(): void
    {
        Bus::fake([SendFamilyLevelUpNotification::class]);
        $users = User::query()->with('family')->whereIn('id', [$this->owner->id, $this->member->id])->get();

        (new UpdateFamilyLevelJob($users, 100))->handle(app(FamilyGiftLevels::class));
        (new UpdateFamilyLevelJob($users->where('id', $this->member->id), 40))->handle(app(FamilyGiftLevels::class));

        $this->assertSame(200 + 40, (int) Family::query()->findOrFail($this->family->id)->total_diamond, 'two members of one family count twice');
        $today = FamilyRank::query()->where('family_id', $this->family->id)->where('day', now()->day)->where('month', now()->month)->where('year', now()->year);
        $this->assertSame(1, $today->count(), 'one rank row per family per day');
        $this->assertSame(240, (int) $today->value('coins'));
    }

    public function test_the_level_up_message_is_asked_for_only_when_the_level_changed(): void
    {
        Bus::fake([SendFamilyLevelUpNotification::class]);
        $level = FamilyLevel::query()->create(['name' => 'qa', 'img' => 'x', 'exp' => 1, 'members' => 20, 'admins' => 2]);
        $users = User::query()->with('family')->where('id', $this->member->id)->get();

        (new UpdateFamilyLevelJob($users, 10))->handle(app(FamilyGiftLevels::class));
        Bus::assertDispatched(SendFamilyLevelUpNotification::class);

        Bus::fake([SendFamilyLevelUpNotification::class]);
        Family::query()->where('id', $this->family->id)->update(['current_level_id' => $level->id]);
        $users = User::query()->with('family')->where('id', $this->member->id)->get();
        (new UpdateFamilyLevelJob($users, 10))->handle(app(FamilyGiftLevels::class));
        Bus::assertNotDispatched(SendFamilyLevelUpNotification::class);
    }

    public function test_two_gifts_in_the_same_level_send_one_message_and_a_new_level_sends_another(): void
    {
        Bus::fake([SendFamilyLevelUpNotification::class]);
        $one = FamilyLevel::query()->create(['name' => 'l1', 'img' => 'x', 'exp' => 1, 'members' => 20, 'admins' => 2]);
        $two = FamilyLevel::query()->create(['name' => 'l2', 'img' => 'x', 'exp' => 1000, 'members' => 20, 'admins' => 2]);
        $send = function (int $coins): void {
            $users = User::query()->with('family')->where('id', $this->member->id)->get();
            (new UpdateFamilyLevelJob($users, $coins))->handle(app(FamilyGiftLevels::class));
        };

        $send(10);
        $send(10);
        Bus::assertDispatchedTimes(SendFamilyLevelUpNotification::class, 1);
        $this->assertSame($one->id, (int) Family::query()->findOrFail($this->family->id)->current_level_id, 'the level is written');

        $send(2000);
        Bus::assertDispatchedTimes(SendFamilyLevelUpNotification::class, 2);
        $this->assertSame($two->id, (int) Family::query()->findOrFail($this->family->id)->current_level_id);

        $send(5);
        Bus::assertDispatchedTimes(SendFamilyLevelUpNotification::class, 2);
    }

    public function test_creating_a_family_gives_the_owner_milestone_and_deleting_it_takes_it_back(): void
    {
        $calls = [];
        FeatureCalls::register('milestones.grant', 'test', function ($user, $slug) use (&$calls) {
            $calls[] = ['grant', $user->id, $slug];
        });
        FeatureCalls::register('milestones.revoke', 'test', function ($user, $slug) use (&$calls) {
            $calls[] = ['revoke', $user->id, $slug];
        });

        $this->family->delete();
        $this->assertSame([['revoke', $this->owner->id, 'family-owner']], $calls);

        $calls = [];
        DB::table('configs')->updateOrInsert(['name' => 'family_price'], ['value' => '10']);
        DB::table('users')->where('id', $this->member->id)->update(['coin_balance' => 1000, 'family_id' => null]);
        $creator = User::query()->findOrFail($this->member->id);
        $created = app(FamilyService::class)->create($creator, new Request(['name' => 'qa-' . uniqid(), 'introduce' => 'i', 'notice' => 'n']), 10);
        $this->assertSame([['grant', $this->member->id, 'family-owner']], $calls);
        $this->assertSame($created->id, (int) DB::table('users')->where('id', $this->member->id)->value('family_id'), 'the users column that mirrors the membership is written by the feature');
    }

    public function test_the_old_job_name_is_still_a_class_for_jobs_already_in_the_queue(): void
    {
        $this->assertTrue(class_exists('App\Jobs\UpdateFamilyLevelJob'));
        $this->assertSame(UpdateFamilyLevelJob::class, (new \ReflectionClass('App\Jobs\UpdateFamilyLevelJob'))->getName());
    }


}

