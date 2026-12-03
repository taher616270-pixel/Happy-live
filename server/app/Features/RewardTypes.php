<?php

namespace App\Features;

/**
 * The reward types a reward screen offers.
 *
 * Some of them are another feature's content - the feature that owns the type
 * registered it - so when that feature is closed the screen does not
 * offer the type, does not default to it, and (FeatureScreens' parameter rules)
 * refuses a request that names it. The screens differ only in the types they
 * list; the filtering is here once, for the reward centers of the scoped
 * portals and of the platform admin.
 */
final class RewardTypes
{
    /**
     * type => the feature whose content it is (null: not a feature's), as the features registered them (register()). A type nobody registered
     * is not one: a feature's type exists only on a server that has the feature.
     *
     * @var array<string,?string>
     */
    private static array $registered = [];

    /**
     * A feature declares a reward type of its own and, when the type is its content, the feature whose switch closes it. Called from the
     * feature's provider. The type is spelled exactly: the columns compare with a unicode collation that folds 'ａｂｃ', 'ábc' and 'abc'
     * into one spelling, so a type is never folded and compared: it is one of the registered spellings, byte for byte, or it is refused.
     */
    public static function register(string $type, ?string $feature = null): void
    {
        self::$registered[$type] = $feature;
    }

    /** @return list<string> every reward type there is on this server */
    public static function known(): array
    {
        return array_values(array_keys(self::$registered));
    }

    /**
     * @param  list<string>  $types  what the screen lists, in its order
     * @return list<string>
     */
    public static function open(array $types): array
    {
        $map = [];

        foreach ($types as $type) {
            $map[$type] = self::$registered[$type] ?? null;
        }

        return app(FeatureScreens::class)->openOptions($map);
    }

    /**
     * The type a request asked for, when the screen offers it and its feature is
     * open; the default otherwise. The request value is folded the way the column
     * compares it (case-insensitive, trailing blanks ignored), so 'ABC', ' abc' and
     * 'abc' are one thing, and an array or a type the screen does not list is
     * nothing the screen serves.
     *
     * @param  list<string>  $types
     */
    public static function resolve(array $types, mixed $requested): string
    {
        if (is_string($requested)) {
            $type = mb_strtolower(trim($requested));

            if (in_array($type, self::open($types), true)) {
                return $type;
            }
        }

        return self::default($types);
    }

    /**
     * Whether a reward of this type may be granted: it is a known type, spelled
     * exactly, and its feature (if it has one) is open.
     */
    public static function isOpenType(mixed $type): bool
    {
        if (! is_string($type) || ! in_array($type, self::known(), true)) {
            return false;
        }

        $owner = self::$registered[$type] ?? null;

        return $owner === null || ! app(FeatureScreens::class)->isClosed($owner);
    }

    /**
     * @param  list<string>  $types
     */
    public static function default(array $types): string
    {
        return self::open($types)[0] ?? $types[array_key_last($types)];
    }
}
