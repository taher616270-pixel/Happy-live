<?php

declare(strict_types=1);

namespace App\Support\Rewards;

/**
 * The reward types the admin can pick for a level reward, and the picker each one opens. The feature that owns a type registers
 * it from its provider; a type nobody registered is simply not offered.
 * The entries live in the class (static), so every instance sees the same ones whether or not the container shares it; flush() is for tests.
 *
 * `$field` is the form column the chosen target is posted under (a reward interval reads one column per prize kind).
 */
final class RewardPickers
{
    /** @var array<string, array{label: string, selectable: class-string, field: string}> */
    private static array $pickers = [];

    /** @param class-string $selectable a laravel-admin selectable (App\Selectables\*) */
    public function register(string $type, string $label, string $selectable, string $field): void
    {
        self::$pickers[$type] = ['label' => $label, 'selectable' => $selectable, 'field' => $field];
    }

    /** @return array<string, array{label: string, selectable: class-string, field: string}> */
    public function all(): array
    {
        return self::$pickers;
    }

    public static function flush(): void
    {
        self::$pickers = [];
    }

    public function for(string $type): ?array
    {
        return self::$pickers[$type] ?? null;
    }
}
