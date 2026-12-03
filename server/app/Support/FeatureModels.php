<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * The model class a feature owns, asked by a key, so base code that must say "the paying entity of this charge" never names the
 * feature's class. The feature registers its class from its provider; without it the key answers an empty model (nothing is found,
 * every relation over it is empty) - the same "nothing related" the null relations give.
 *
 *   FeatureModels::register('owner_thing', OwnerThing::class);        // the feature's provider
 *   $this->hasOne(FeatureModels::of('owner_thing'), 'id', 'charger_id');   // base model
 */
final class FeatureModels
{
    /** @var array<string, class-string<Model>> */
    private static array $classes = [];

    /** @param class-string<Model> $class */
    public static function register(string $key, string $class): void
    {
        self::$classes[$key] = $class;
    }

    /** @return class-string<Model> */
    public static function of(string $key): string
    {
        return self::$classes[$key] ?? NullFeatureModel::class;
    }

    public static function has(string $key): bool
    {
        return isset(self::$classes[$key]);
    }

    /** tests only */
    public static function flush(): void
    {
        self::$classes = [];
    }
}
