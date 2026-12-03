<?php

declare(strict_types=1);

namespace Modules\Levels\Services;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\DB;
use Modules\Levels\Events\UserLevelChanged;

/**
 * The medal kinds of this feature: reaching a level of the wealth ladder and of the charm ladder. The medals feature (when installed) owns the
 * kind's levels and the grant; this feature only registers the two kinds and tells how far each user got (`medals.add_progress`, unit: count).
 * The medals add progress, so the feature keeps the level it already told per user and kind (`f_levels__medal_progress.fed`) and tells the
 * difference only: a level that drops and comes back is not counted twice, and the same level told twice (a retry, the backfill) adds nothing.
 */
final class LevelMedals
{
    public const WEALTH = 'level_wealth_reached';

    public const CHARM = 'level_attraction_reached';

    /** The numbers the app's medal tabs ask with: 1, 2 and 3 are taken by the medal add-ons that registered first (the medals feature skips a second kind on a taken tab); these two do not clash with them or with the numbers the medals' own tests register (5 to 9) */
    public const TAB_WEALTH = 4;

    public const TAB_CHARM = 10;

    /** the level_tiers types of the two ladders (2 sender/wealth, 1 receiver/charm) */
    private const LADDER_WEALTH = 2;

    private const LADDER_CHARM = 1;

    /** UserLevelChanged kind => medal kind (the charge ladder brings no medal) */
    private const KINDS = [
        UserLevelChanged::KIND_SENDER => self::WEALTH,
        UserLevelChanged::KIND_RECEIVED => self::CHARM,
    ];

    public static function register(): void
    {
        FeatureCalls::call('medals.register_kind', null, self::WEALTH, 'levels::medal.level_wealth_reached', self::TAB_WEALTH, static fn (): string => (string) __('levels::medal.progress_wealth'), 'picked', null, 'count', null, null, ['target_label_key' => 'levels::medal.target_wealth_level', 'target_options' => static fn (): array => self::ladderOptions(self::LADDER_WEALTH)]);
        FeatureCalls::call('medals.register_kind', null, self::CHARM, 'levels::medal.level_attraction_reached', self::TAB_CHARM, static fn (): string => (string) __('levels::medal.progress_charm'), 'picked', null, 'count', null, null, ['target_label_key' => 'levels::medal.target_charm_level', 'target_options' => static fn (): array => self::ladderOptions(self::LADDER_CHARM)]);
    }

    /** @return array<int, string> level number => its name, for the medal form's pick (the key is the target the medal is granted at) */
    public static function ladderOptions(int $type): array
    {
        $locale = app()->getLocale();
        $options = [];
        foreach (app(\Modules\Levels\Contracts\LevelTierCatalog::class)->byType($type) as $tier) {
            $name = $tier->name($locale);
            $options[$tier->level] = $name === null ? (string) __('levels::medal.level_option', ['level' => $tier->level]) : (string) __('levels::medal.level_option_named', ['level' => $tier->level, 'name' => $name]);
        }

        return $options;
    }

    /** @return ?string the medal kind of a level kind, null for the one that has none */
    public static function kindOf(string $levelKind): ?string
    {
        return self::KINDS[$levelKind] ?? null;
    }

    /** Tells the medals how far the user got on this ladder; true when something was added. Safe to repeat. */
    public function feed(int $userId, string $levelKind, int $level): bool
    {
        $kind = self::kindOf($levelKind);
        if ($kind === null || $level <= 0 || ! FeatureCalls::has('medals.add_progress')) {
            return false;
        }

        return (bool) DB::transaction(function () use ($userId, $kind, $level) {
            DB::table('f_levels__medal_progress')->insertOrIgnore(['user_id' => $userId, 'kind' => $kind, 'fed' => 0, 'updated_at' => now()]);
            $fed = (int) DB::table('f_levels__medal_progress')->where(['user_id' => $userId, 'kind' => $kind])->lockForUpdate()->value('fed');
            if ($level <= $fed) {
                return false;
            }
            $user = \App\Models\User::query()->find($userId);
            if ($user === null) {
                return false;
            }
            FeatureCalls::call('medals.add_progress', null, $user, $kind, $level - $fed);
            DB::table('f_levels__medal_progress')->where(['user_id' => $userId, 'kind' => $kind])->update(['fed' => $level, 'updated_at' => now()]);

            return true;
        });
    }

    /** The listener of UserLevelChanged: a queued job tells the medals, so a gift or a profile view pays nothing for it */
    public function onLevelChanged(UserLevelChanged $event): void
    {
        if (self::kindOf($event->kind) === null || ! FeatureCalls::has('medals.add_progress')) {
            return;
        }
        dispatch(new \Modules\Levels\Jobs\FeedLevelMedal($event->userId, $event->kind))->onQueue('level_rewards');
    }
}
