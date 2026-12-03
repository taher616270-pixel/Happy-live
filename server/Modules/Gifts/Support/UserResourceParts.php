<?php

namespace Modules\Gifts\Support;

use App\Models\User;
use Modules\Gifts\Support\GiftLedger\GiftLedger;
use App\Support\UserPayload;

/** The "you have a new gift" flag of the me answer and the three biggest senders of the v2 user card (moved as it was from the base UserHandling): the base resource read it off the user; same value, no key without the gifts. */
final class UserResourceParts
{
    public static function register(): void
    {
        UserPayload::extend('my_data', 'gifts', fn (User $user): array => ['new_gift' => (bool) $user->new_gift]);
        UserPayload::extend('user_v1', 'gifts', fn (User $user): array => ['top_three_support' => []]);
        UserPayload::extend('user_v2', 'gifts', fn (User $user): array => ['top_three_support' => self::topThreeSupport($user->id)]);
    }
    public static function topThreeSupport($userId)
    {
        $senderIds = array_column(app(GiftLedger::class)->topSenders((int) $userId, 3), 'sender_id');
        $senders = User::query()->tap(fn ($q) => UserPayload::preload($q, 'avatar'))->whereIn('id', $senderIds)->get()->keyBy('id');

        return array_map(fn ($id) => [
            'id' => $id,
            'image' => \App\Support\Avatar::of($senders->get($id)) ?? '',
        ], $senderIds);
    }
}
