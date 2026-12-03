<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/** Revoked (with the rows taken back) | NothingToRevoke | CannotRevoke(reason) (sig B4) */
final class RevokeOutcome
{
    private function __construct(private readonly int $rows, private readonly ?string $cannot)
    {
    }

    public static function revoked(int $rows): self
    {
        return $rows > 0 ? new self($rows, null) : self::nothingToRevoke();
    }

    public static function nothingToRevoke(): self
    {
        return new self(0, null);
    }

    public static function cannotRevoke(string $reason): self
    {
        return new self(0, $reason);
    }

    public function isRevoked(): bool
    {
        return $this->rows > 0;
    }

    public function rows(): int
    {
        return $this->rows;
    }
}
