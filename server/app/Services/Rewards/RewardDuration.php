<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/** how long a reward lasts: the product default for its type, or a positive number of days (sig B1: there is no "forever" value) */
final class RewardDuration
{
    private function __construct(private readonly ?int $days)
    {
    }

    public static function productDefault(): self
    {
        return new self(null);
    }

    public static function days(int $days): self
    {
        if ($days <= 0) {
            throw new \InvalidArgumentException("a reward duration is a positive number of days, got {$days}");
        }

        return new self($days);
    }

    public function isProductDefault(): bool
    {
        return $this->days === null;
    }

    public function inDays(): ?int
    {
        return $this->days;
    }
}
