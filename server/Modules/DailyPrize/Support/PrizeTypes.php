<?php

declare(strict_types=1);

namespace Modules\DailyPrize\Support;

use App\Support\DayCount;
use Modules\Rewards\Support\Rewards;

/**
 * The prize types a check-in gift or a task reward can be, and which of them this server can offer, show and pay. The items behind a prize
 * belong to the features that own them: a prize reaches them through the Rewards feature (the one list of reward kinds), never through their
 * tables or classes, so a server without one of those features offers no such prize, shows none and pays none. Coins are Rewards' coins kind
 * and need the wallet.
 */
final class PrizeTypes
{
    /** the surface this feature (and its tasks add-on) offers prizes on; Rewards decides which kinds a surface may carry */
    public const SURFACE = 'daily_prize';

    /** the order the form has always listed its types in; a kind another feature registers for this surface comes after them */
    private const ORDER = ['ware', 'vip', 'coins', 'badge'];

    /** the type can be chosen, shown and paid on this server */
    public static function available(string $type): bool
    {
        return array_key_exists($type, app(Rewards::class)->options(self::SURFACE));
    }

    /** @return array<string,string> type => name, every type the form offers here and now */
    public static function offered(): array
    {
        $names = app(Rewards::class)->options(self::SURFACE);
        $out = [];
        foreach (array_unique([...self::ORDER, ...array_keys($names)]) as $type) {
            if (self::available($type)) {
                $out[$type] = $names[$type] ?? (string) __($type);
            }
        }

        return $out;
    }

    /** @return array{selectable:class-string,field:string,days?:bool,label:string}|null the screen that picks the item of a type; null for an amount */
    public static function picker(string $type): ?array
    {
        return app(Rewards::class)->pickers(self::SURFACE)[$type] ?? null;
    }

    /** the form field a type's target is posted under: its picker's field, `target3` for coins, `target_<type>` for any other amount */
    public static function field(string $type): string
    {
        return self::picker($type)['field'] ?? ($type === 'coins' ? 'target3' : 'target_' . $type);
    }

    /** @return array<string,string> field => type, for every type this server offers */
    public static function fields(): array
    {
        $out = [];
        foreach (array_keys(self::offered()) as $type) {
            $out[self::field($type)] = $type;
        }

        return $out;
    }

    /** does a prize of the type last a number of days the admin gives (an amount does not, and neither does an item with its own duration) */
    public static function hasDays(string $type): bool
    {
        return app(Rewards::class)->pickers(self::SURFACE)[$type]['days'] ?? false;
    }

    /** the types of the offered list that carry a days field */
    public static function typesWithDays(): array
    {
        return array_values(array_filter(array_keys(self::offered()), fn (string $t) => self::hasDays($t)));
    }

    /**
     * Can the stored prize be paid now: its type is on this server, its item exists (a stopped item counts) and its days are days. A prize
     * that cannot is refused at the save and skipped by the claim.
     */
    public static function payable(string $type, mixed $target, mixed $days): bool
    {
        if (! self::available($type)) {
            return false;
        }
        $days = self::hasDays($type) && ! DayCount::isBlank($days) ? (int) $days : null;

        return app(Rewards::class)->payable(self::SURFACE, $type, is_scalar($target) ? (string) $target : '', $days);
    }

    /**
     * Everything the form refuses in a prize it is asked to save, as field => messages.
     *
     * @return array<string,list<string>>
     */
    public static function refusal(string $type, mixed $target, mixed $days): array
    {
        if (self::hasDays($type) && ! DayCount::isValidDays($days)) {
            return ['expire' => [(string) __('The days must be a whole number from 1 to :max', ['max' => DayCount::maxDays()])]];
        }

        return self::payable($type, $target, $days) ? [] : [self::field($type) => [(string) __('This prize cannot be paid: check the amount or the item')]];
    }

    /** how the panel and the app name a stored prize: the owner of its kind names it; null for a type this server does not serve, or an item that is gone */
    public static function label(string $type, mixed $target): ?array
    {
        if (! self::available($type) || ! is_scalar($target)) {
            return null;
        }

        return app(Rewards::class)->label($type, (string) $target);
    }
}
