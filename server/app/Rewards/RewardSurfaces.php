<?php

declare(strict_types=1);

namespace App\Rewards;

/**
 * The surfaces a feature that pays rewards declares, from its own provider (the base names none of them):
 * `$this->callAfterResolving(RewardSurfaces::class, fn (RewardSurfaces $s) => $s->register('host_level', owner: 'host_level', coinReason: 'host-level'))`.
 * A surface is the name of one reward screen and one claim. It may name the origin its rewards are stored under, the reason the wallet logs
 * its coins under, and the kinds it never carries (`excludes`: a kind the owner decided that surface does not hold).
 *
 * A surface nobody declared is still a surface: the features that pay through {@see Rewards::grant()} never declared one, and they keep working.
 */
final class RewardSurfaces
{
    /** @var array<string,array{owner:string,coinReason:?string,origin:?string,excludes:list<string>}> */
    private array $surfaces = [];

    /** @param  list<string>  $excludes  kind keys this surface never offers and never pays */
    public function register(string $surface, string $owner, ?string $coinReason = null, ?string $origin = null, array $excludes = []): void
    {
        self::assertName($surface);
        if (isset($this->surfaces[$surface]) && $this->surfaces[$surface]['owner'] !== $owner) {
            throw new \LogicException("reward surface '{$surface}' is already declared by '{$this->surfaces[$surface]['owner']}' (second declaration by '{$owner}')");
        }
        $this->surfaces[$surface] = ['owner' => $owner, 'coinReason' => $coinReason, 'origin' => $origin, 'excludes' => array_values($excludes)];
    }

    public function has(string $surface): bool
    {
        return isset($this->surfaces[$surface]);
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_keys($this->surfaces);
    }

    public function owner(string $surface): ?string
    {
        return $this->surfaces[$surface]['owner'] ?? null;
    }

    public function origin(string $surface): ?string
    {
        return $this->surfaces[$surface]['origin'] ?? null;
    }

    public function coinReason(string $surface): ?string
    {
        return $this->surfaces[$surface]['coinReason'] ?? null;
    }

    public function excludes(string $surface, string $kind): bool
    {
        return in_array($kind, $this->surfaces[$surface]['excludes'] ?? [], true);
    }

    /** a surface name is a lower-case word the ledger stores in a varchar(48) and prefixes every payment key with */
    public static function assertName(string $surface): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]{0,47}$/D', $surface)) {
            throw new \InvalidArgumentException("not a reward surface: {$surface}");
        }
    }
}
