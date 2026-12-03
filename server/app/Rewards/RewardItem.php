<?php

declare(strict_types=1);

namespace App\Rewards;

/**
 * One reward to give: the kind, the target (an item id, or an amount), the days (null: the item's own duration) and, when it was read from a
 * stored row, that row's id (it names the payment: `{key}#{rowId}`).
 */
final class RewardItem
{
    public function __construct(
        public readonly string $kind,
        public readonly int|string $target,
        public readonly ?int $days = null,
        public readonly int|string|null $rowId = null,
    ) {
    }

    /**
     * Read a stored reward row (an Eloquent model, a stdClass or an array) by the names its feature gives its columns:
     * `['type' => 'type', 'target' => 'target', 'days' => 'expire', 'id' => 'id']` (any of them may be left out; `days` and `id` may be null).
     * A day count of 0 or less is "no days" here; whether that is allowed for the kind is decided when it is given.
     */
    public static function fromRow(object|array $row, array $cols = []): self
    {
        $cols += ['type' => 'type', 'target' => 'target', 'days' => 'expire', 'id' => 'id'];
        $get = static fn (?string $c) => $c === null ? null : (is_array($row) ? ($row[$c] ?? null) : ($row->{$c} ?? null));
        $days = $get($cols['days']);
        $target = $get($cols['target']);

        return new self(
            (string) $get($cols['type']),
            is_int($target) ? $target : (string) $target,
            is_numeric($days) && (int) $days > 0 ? (int) $days : null,
            $get($cols['id']),
        );
    }
}
