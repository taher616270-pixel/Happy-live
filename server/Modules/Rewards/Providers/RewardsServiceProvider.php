<?php

declare(strict_types=1);

namespace Modules\Rewards\Providers;

use App\Rewards\RewardKinds;
use App\Rewards\RewardUsage;
use App\Support\FeatureCalls;
use Illuminate\Support\ServiceProvider;

/**
 * The engine lives in the base now (App\Rewards, bound in AppServiceProvider); this feature is what is left until the coins kind moves to the
 * wallet: it registers that kind, and the two places the store and the owners of items ask "where is this item used as a reward".
 */
class RewardsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // the old names resolve to the base's one instance (the alias classes of Support/ and Contracts/ are the same classes)
        $this->app->alias(RewardKinds::class, \Modules\Rewards\Support\RewardKinds::class);
        $this->app->alias(RewardUsage::class, \Modules\Rewards\Support\RewardUsage::class);
        $this->app->alias(\App\Rewards\Rewards::class, \Modules\Rewards\Support\Rewards::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'rewards');

        // rewards.used_by(kind, ids): where those items are paid as rewards, for the owner of the item to ask before it deletes one
        FeatureCalls::register('rewards.used_by', 'rewards', fn (string $kind, array $targets): array => app(RewardUsage::class)->usedBy($kind, $targets));

        // the store asks "where is this ware used" before it deletes it (its WareUsage slot, one registration per feature); the store is
        // optional here: without it nothing is registered and nothing asks
        if (class_exists(\Modules\Mall\Support\WareUsage::class)) {
            \Modules\Mall\Support\WareUsage::register('rewards', fn (): string => (string) __('rewards::feature.name'), function (array $wareIds): array {
                return array_map(fn (array $r): array => ['ware_id' => (int) $r['target'], 'reward' => $r['reward'], 'url' => $r['url']], app(RewardUsage::class)->usedBy('ware', $wareIds));
            });
        }
    }
}
