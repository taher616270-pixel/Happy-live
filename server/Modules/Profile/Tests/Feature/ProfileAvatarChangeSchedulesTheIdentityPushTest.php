<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature;

use App\Jobs\PushIdentityAttributesJob;
use App\Models\Setting;
use App\Models\User;
use App\Support\IdentityAttributes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Modules\Profile\Entities\Profile;
use Tests\TestCase;

/** The picture of a user is part of the identity pushed to the connected: saving a profile with another picture schedules the push, nothing else does. */
final class ProfileAvatarChangeSchedulesTheIdentityPushTest extends TestCase
{
    use DatabaseTransactions;

    private User $user;
    private Profile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        Setting::query()->where('key', IdentityAttributes::SWITCH_KEY)->delete();
        Setting::query()->create(['key' => IdentityAttributes::SWITCH_KEY, 'value' => '1']);
        \App\Helpers\Common::forgetSettingCaches(IdentityAttributes::SWITCH_KEY);

        $this->user = User::factory()->create();
        $this->profile = Profile::query()->where('user_id', $this->user->id)->first()
            ?? Profile::query()->create(['user_id' => $this->user->id, 'avatar' => 'avatars/a.jpg']);
        $this->profile->update(['avatar' => 'avatars/a.jpg']);
        Cache::forget(IdentityAttributes::pendingKey($this->user->id));
        Queue::fake();
    }

    public function test_another_picture_schedules_one_push_for_its_owner(): void
    {
        $this->profile->update(['avatar' => 'avatars/b.jpg']);

        Queue::assertPushed(PushIdentityAttributesJob::class, 1);
        Queue::assertPushed(PushIdentityAttributesJob::class, fn ($j) => $j->userId === $this->user->id);
    }

    public function test_the_same_picture_or_another_column_schedules_nothing(): void
    {
        $this->profile->update(['avatar' => 'avatars/a.jpg']);
        $this->profile->update(['avatar_thumb' => 'avatars/t.jpg']);

        Queue::assertNothingPushed();
    }

    public function test_creating_a_user_schedules_nothing_even_though_it_gets_its_letter_picture(): void
    {
        Queue::fake();

        $new = User::factory()->create(['name' => 'Zed', 'is_first_login' => 0]);

        $this->assertNotEmpty(Profile::query()->where('user_id', $new->id)->value('avatar'), 'the shape of the case: the creation wrote the letter picture');
        Queue::assertNothingPushed();
    }

    public function test_a_letter_given_later_to_a_user_who_exists_is_pushed(): void
    {
        $old = User::factory()->create(['name' => 'Zed', 'is_first_login' => 0]);
        Profile::query()->where('user_id', $old->id)->update(['avatar' => null]);
        Cache::forget(IdentityAttributes::pendingKey($old->id));
        Queue::fake();

        User::query()->find($old->id)->update(['online' => 1]);

        $this->assertNotEmpty(Profile::query()->where('user_id', $old->id)->value('avatar'));
        Queue::assertPushed(PushIdentityAttributesJob::class, fn ($j) => $j->userId === $old->id);
    }
}
