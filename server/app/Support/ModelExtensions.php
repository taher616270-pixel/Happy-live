<?php

declare(strict_types=1);

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;

/**
 * The relations an ADD-ON puts on a model its parent feature owns, without the add-on naming that model's class.
 *
 *   ModelExtensions::relation('owner_model', 'thing', fn => $owner->hasOne(Thing::class));   // from the add-on's provider
 *   $this->app->booted(fn () => ModelExtensions::apply);                              // from the owner's provider, once
 *
 * The add-on only says "this relation of a space"; the owner of the model decides where it lands. Without the add-on nothing is
 * registered (NullRelations then gives the base screens "nothing related"); without the owner nothing is applied and the add-on
 * has no model to touch. The area is a label, not a class.
 */
final class ModelExtensions
{
    /** @var array<string,array<string,Closure>> */
    private static array $relations = [];

    /** @var array<string,array<string,Closure>> */
    private static array $attributes = [];

    /** @var array<string,array<string,true>> */
    private static array $appends = [];

    public static function relation(string $area, string $name, Closure $relation): void
    {
        self::$relations[$area][$name] = $relation;
    }

    /**
     * A computed attribute an add-on gives a model its owner lets it (the model uses HasModelAttributeExtensions). With $appended it is
     * also part of the array/JSON form of every instance, like an entry of the model's own $appends.
     */
    public static function attribute(string $area, string $name, Closure $read, bool $appended = false): void
    {
        self::$attributes[$area][$name] = $read;
        if ($appended) {
            self::$appends[$area][$name] = true;
        }
    }

    public static function hasAttribute(string $area, string $name): bool
    {
        return isset(self::$attributes[$area][$name]);
    }

    public static function valueOf(string $area, string $name, Model $model): mixed
    {
        return (self::$attributes[$area][$name])($model);
    }

    /** @return list<string> */
    public static function appended(string $area): array
    {
        return array_keys(self::$appends[$area] ?? []);
    }

    /** @param class-string<Model> $model */
    public static function apply(string $area, string $model): void
    {
        foreach (self::$relations[$area] ?? [] as $name => $relation) {
            $model::resolveRelationUsing($name, $relation);
        }
    }

    /** tests only */
    public static function flush(): void
    {
        self::$relations = [];
        self::$attributes = [];
        self::$appends = [];
    }
}
