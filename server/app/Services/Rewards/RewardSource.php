<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/**
 * The GrantOrigin the base hands a granter (sig B3). of('source', '4') is 'source:4'; stored($raw) is a value exactly
 * as callers already store it ('admin_dedicate', 'source:4'), so no stored row changes meaning.
 */
final class RewardSource implements GrantOrigin
{
    private function __construct(private readonly string $value)
    {
    }

    public static function of(string $name, ?string $suffix = null): self
    {
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_.\-]*$/D', $name)) {
            throw new \InvalidArgumentException("not a reward source name: {$name}");
        }

        return self::stored($suffix === null || $suffix === '' ? $name : $name . ':' . $suffix);
    }

    public static function stored(string $raw): self
    {
        return new self($raw);
    }

    public function value(): string
    {
        return $this->value;
    }
}
