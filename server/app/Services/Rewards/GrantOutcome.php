<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/** Granted | Skipped(reason) (sig B1) */
final class GrantOutcome
{
    private function __construct(private readonly ?SkipReason $reason)
    {
    }

    public static function granted(): self
    {
        return new self(null);
    }

    public static function skipped(SkipReason $reason): self
    {
        return new self($reason);
    }

    public function isGranted(): bool
    {
        return $this->reason === null;
    }

    public function reason(): ?SkipReason
    {
        return $this->reason;
    }
}
