<?php

declare(strict_types=1);

namespace Modules\Profile\Listeners;

use App\Events\Users\UserCreated;
use Modules\Profile\Entities\Profile;

/** base.user_created: every new user gets his profile row (empty), exactly as the base's observer wrote it before. */
final class CreateProfileRowOfNewUser
{
    public function handle(UserCreated $event): void
    {
        Profile::query()->create([
            'user_id' => $event->userId,
        ]);
    }
}
