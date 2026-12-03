<?php

declare(strict_types=1);

namespace App\Admin\Support;

/**
 * The reward types the super-package screen offers. A feature registers the kind of the item it owns from its provider; a type no feature
 * registered is not offered, and a stored row of it shows its raw target.
 *
 *   RewardKinds::register(new SomeRewardKind());
 *
 * One class per type: the same class again (a provider booting twice in one process) replaces quietly, another class taking a served
 * type is a LogicException at boot.
 */
final class RewardKinds
{
    /** @var array<string,RewardKind> */
    private static array $kinds = [];

    public static function register(RewardKind $kind): void
    {
        $type = $kind->type();
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $type)) {
            throw new \InvalidArgumentException("not a reward type: {$type}");
        }
        if (isset(self::$kinds[$type]) && self::$kinds[$type]::class !== $kind::class) {
            throw new \LogicException("package reward type '{$type}' is already served by " . self::$kinds[$type]::class . ' (second registration by ' . $kind::class . ')');
        }
        self::$kinds[$type] = $kind;
    }

    public static function find(?string $type): ?RewardKind
    {
        return $type === null ? null : (self::$kinds[$type] ?? null);
    }

    /** @return list<RewardKind> in picker order */
    public static function all(): array
    {
        $kinds = array_values(self::$kinds);
        usort($kinds, fn (RewardKind $a, RewardKind $b) => [$a->order(), $a->type()] <=> [$b->order(), $b->type()]);

        return $kinds;
    }

    /** @return array<string,string> type => label, in picker order */
    public static function options(): array
    {
        $options = [];
        foreach (self::all() as $kind) {
            $options[$kind->type()] = $kind->label();
        }

        return $options;
    }

    /**
     * @param  list<int|string>  $ids
     * @return array<int|string,array{name:?string,image:?string}>  empty when no feature serves the type
     */
    public static function labels(string $type, array $ids): array
    {
        return $ids === [] ? [] : (self::find($type)?->labels($ids) ?? []);
    }

    /** for tests only: forget every registration */
    public static function flush(): void
    {
        self::$kinds = [];
    }
}
