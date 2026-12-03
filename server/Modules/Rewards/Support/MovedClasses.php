<?php

namespace Modules\Rewards\Support;

/**
 * The classes of this feature that moved to the base (the reward engine, App\Rewards), by their old name. The old name is made an alias of the
 * moved class from the first line of the boot (the base asks every module that ships this file, whether the module is switched on or not), and
 * NOT when it is first asked for: a closure that type-hints the old name (`fn (RewardKinds $kinds) => ...` in another feature's provider) is
 * checked by PHP without an autoload, so the alias has to exist before that closure is called. They are removed when the last caller has moved.
 */
final class MovedClasses
{
    private const MAP = [
        'Modules\\Rewards\\Contracts\\RewardKind' => 'App\\Rewards\\Contracts\\RewardKind',
        'Modules\\Rewards\\Contracts\\LocalizedRewardKind' => 'App\\Rewards\\Contracts\\LocalizedRewardKind',
        'Modules\\Rewards\\Support\\Rewards' => 'App\\Rewards\\Rewards',
        'Modules\\Rewards\\Support\\RewardKinds' => 'App\\Rewards\\RewardKinds',
        'Modules\\Rewards\\Support\\RewardUsage' => 'App\\Rewards\\RewardUsage',
        'Modules\\Rewards\\Support\\KeyedOrigin' => 'App\\Rewards\\KeyedOrigin',
        'Modules\\Rewards\\Support\\LegacyKind' => 'App\\Rewards\\LegacyKind',
        'Modules\\Rewards\\Support\\UnservedKind' => 'App\\Rewards\\NullRewardKind',
    ];

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        foreach (self::MAP as $old => $new) {
            if (! class_exists($old, false) && ! interface_exists($old, false)) {
                class_alias($new, $old);
            }
        }
    }

    /** @return array<string,string> old name => the class it became */
    public static function map(): array
    {
        return self::MAP;
    }
}
