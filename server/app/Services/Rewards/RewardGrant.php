<?php

declare(strict_types=1);

namespace App\Services\Rewards;

/**
 * The registry of reward granters, one per type (sig B1). A container singleton: a feature registers its granter from
 * its provider ($this->app->make(RewardGrant::class)->register(new SomeGrant), or callAfterResolving).
 *
 * A type is served by one class. The same class again (a provider booting twice in one process) replaces quietly;
 * another class taking a served type is a LogicException at boot, never a silent override. An unserved type is a
 * NullRewardGranter: grants skip with FeatureClosed.
 */
final class RewardGrant
{
    /** @var array<string,RewardGranter> */
    private array $granters = [];

    public function register(RewardGranter $granter): void
    {
        $type = $granter->type();
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $type)) {
            throw new \InvalidArgumentException("not a reward type: {$type}");
        }
        if (isset($this->granters[$type]) && $this->granters[$type]::class !== $granter::class) {
            throw new \LogicException("reward type '{$type}' is already served by " . $this->granters[$type]::class . ' (second registration by ' . $granter::class . ')');
        }
        $this->granters[$type] = $granter;
    }

    public function for(string $type): RewardGranter
    {
        return $this->granters[$type] ?? new NullRewardGranter($type);
    }

    /** how the panel and the app name ONE target of a type: ['name' => ?string, 'image' => ?string], or null (no such target, or no feature serves the type) */
    public function label(string $type, int|string $target): ?array
    {
        return $this->for($type)->labels([$target])[$target] ?? null;
    }

    /** @return array<string,class-string<RewardGranter>> type => granter class */
    public function registered(): array
    {
        return array_map(fn (RewardGranter $g) => $g::class, $this->granters);
    }
}
