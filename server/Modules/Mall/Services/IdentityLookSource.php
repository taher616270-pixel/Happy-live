<?php

declare(strict_types=1);

namespace Modules\Mall\Services;

use App\Contracts\IdentityAttributeSource;
use App\Models\User;
use App\Support\UserPayload;
use Modules\Mall\Support\IdentityLook;
use Modules\Mall\Support\UserPackHelper;

/**
 * One key of the look the bag gives a user: `fr` (the worn frame's file), `frt` (its type), `ncolor` (the colour of the name). The value is what the user
 * answers say now (UserPackHelper::getFrameImage / getFrameType / getColorName, the same code), read for many users at once; "0" when the user has none.
 * A file longer than 128 bytes is not cut here: the base leaves the key out (and logs it), and whoever reads the identity falls back to asking for the user.
 */
final class IdentityLookSource implements IdentityAttributeSource
{
    public const FRAME_FILE = 'fr';
    public const FRAME_TYPE = 'frt';
    public const NAME_COLOR = 'ncolor';

    public const KEYS = [self::FRAME_FILE, self::FRAME_TYPE, self::NAME_COLOR];

    public function __construct(private readonly string $key)
    {
        if (! in_array($key, self::KEYS, true)) {
            throw new \InvalidArgumentException("the bag has no identity key '{$key}'");
        }
    }

    public function key(): string
    {
        return $this->key;
    }

    public function valuesFor(array $userIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $userIds), static fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        // the privilege switches of all of them in a fixed number of reads, so none of the questions below is a query
        UserPayload::value(null, 'privileges_preload', $ids, null);

        $query = User::query()->whereIn('id', $ids);
        if ($this->key !== self::NAME_COLOR) {
            $query->with(['packs' => fn ($q) => $q->where('type', IdentityLook::FRAME)->where('is_used', 1), 'packs.ware']);
        }

        $out = [];
        foreach ($query->get() as $user) {
            $value = match ($this->key) {
                self::FRAME_FILE => UserPackHelper::getFrameImage($user),
                self::FRAME_TYPE => UserPackHelper::getFrameType($user),
                self::NAME_COLOR => UserPackHelper::getColorName($user),
            };
            $out[(int) $user->id] = (string) $value === '' ? '0' : (string) $value;
        }

        return $out;
    }
}
