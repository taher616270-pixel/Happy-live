<?php

declare(strict_types=1);

namespace App\Features;

use Closure;

/**
 * Extra `slots.<name>` keys of a `feature.json`, declared by the feature that owns the concept. The base knows its
 * own official slots (FeatureValidator::SLOTS) and nothing about a feature's vocabulary: a feature that wants a slot
 * of its own registers it here from its provider and brings the rules that check the shape of its value.
 *
 * A manifest that carries a slot nobody registered is an `unknown_slot` violation, exactly like a typo.
 */
final class ManifestSlots
{
    /** @var array<string, array{owner:string, shape:string, rules:?Closure}> */
    private static array $slots = [];

    /**
     * @param 'list'|'object' $shape
     * @param Closure(array $value, array $manifest): list<array{code:string,path:string,message:string}>|null $rules
     */
    public static function register(string $owner, string $name, string $shape = 'list', ?Closure $rules = null): void
    {
        if (isset(self::$slots[$name]) && self::$slots[$name]['owner'] !== $owner) {
            throw new \LogicException("manifest slot '{$name}' is already registered by '" . self::$slots[$name]['owner'] . "'");
        }
        self::$slots[$name] = ['owner' => $owner, 'shape' => $shape === 'object' ? 'object' : 'list', 'rules' => $rules];
    }

    public static function has(string $name): bool
    {
        return isset(self::$slots[$name]);
    }

    public static function isObject(string $name): bool
    {
        return (self::$slots[$name]['shape'] ?? 'list') === 'object';
    }

    /** @return list<array{code:string,path:string,message:string}> */
    public static function problems(string $name, array $value, array $manifest): array
    {
        $rules = self::$slots[$name]['rules'] ?? null;

        return $rules === null ? [] : $rules($value, $manifest);
    }

    /** @return string[] */
    public static function names(): array
    {
        return array_keys(self::$slots);
    }

    public static function flush(): void
    {
        self::$slots = [];
    }
}
