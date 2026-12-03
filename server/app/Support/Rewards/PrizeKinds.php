<?php

declare(strict_types=1);

namespace App\Support\Rewards;

use App\Contracts\PrizeKind;
use Closure;

/**
 * The prize kinds the reward screens can offer beside the ones every server has, and the feature that serves each (next to
 * {@see RewardPickers}). The owner registers its kind from its provider (`PrizeKinds::register('some_kind', 'owner_slug', fn () => app(OwnerPrizeKind::class))`);
 * a reward feature asks `PrizeKinds::of('some_kind')` by the name its own rows store. A kind nobody registered is a {@see NullPrizeKind}, so a
 * feature that only OPTIONALLY pays this kind needs no `requires` on the owner and never names it.
 *
 * The entries live in the class (static) so every instance sees the same ones; one kind belongs to one owner (another owner taking it is
 * a LogicException at boot, the same owner again replaces quietly).
 */
final class PrizeKinds
{
    /** @var array<string, array{owner: string, make: Closure}> */
    private static array $kinds = [];

    /** @param Closure(): PrizeKind $make built on demand: the owner's services need the container */
    public static function register(string $kind, string $owner, Closure $make): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $kind)) {
            throw new \InvalidArgumentException("not a prize kind: {$kind}");
        }
        if (isset(self::$kinds[$kind]) && self::$kinds[$kind]['owner'] !== $owner) {
            throw new \LogicException("prize kind '{$kind}' is already served by '" . self::$kinds[$kind]['owner'] . "' (second registration by '{$owner}')");
        }
        self::$kinds[$kind] = ['owner' => $owner, 'make' => $make];
    }

    public static function of(string $kind): PrizeKind
    {
        $entry = self::$kinds[$kind] ?? null;

        return $entry === null ? new NullPrizeKind($kind) : ($entry['make'])();
    }

    public static function has(string $kind): bool
    {
        return isset(self::$kinds[$kind]);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$kinds = [];
    }
}
