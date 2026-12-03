<?php

namespace Modules\PaymentGateways\Support;

use Illuminate\Http\Request;

/**
 * What the panel's "add coins" of a charge agency leaves behind that the form does not carry (owner 2026-11-11: no free-text field): the audit the
 * engine writes on the charges row (who, from where) and the word to the super admin when a staff member who is not the super admin adds a lot or
 * deducts anything. The threshold and the rule live here so the screen and the tests read one place.
 */
final class AgencyCoinsAudit
{
    /** a count above this, added by a staff member who is not the super admin, is told to the super admin */
    public const ALERT_ABOVE = 10000;

    public const EVENT = 'payment_gateways.agency_coins_adjusted';

    /** @return array{ip:?string, agent:?string, name:?string} */
    public static function of(Request $request, mixed $admin): array
    {
        return [
            'ip' => $request->ip(),
            'agent' => $request->userAgent(),
            'name' => \App\Support\Identity\AccountName::of($admin, 'Admin'),
        ];
    }

    /** the window the additions of one staff member to one agency are added up over */
    public const WINDOW_MINUTES = 60;

    /**
     * Every deduction, every addition above the threshold, and the addition that takes one of two running totals across the threshold: what ONE
     * staff member added inside the window over ALL agencies, and what ONE agency was given inside the window by ALL staff. So a count cut into
     * small presses does not slip under it, whether one person spreads it over many agencies or many people pile it on one. A total that crosses
     * tells once (the presses after it inside the window do not tell again and again); not when the one pressing is the super admin (`*`).
     *
     * @param  int  $adminWindow   what this staff member added inside the window, over all agencies, THIS press included
     * @param  int  $agencyWindow  what this agency was given inside the window, by all staff, THIS press included
     */
    public static function shouldAlert(int $coins, bool $actorIsSuper, int $adminWindow = 0, int $agencyWindow = 0): bool
    {
        if ($actorIsSuper) {
            return false;
        }
        if ($coins < 0 || $coins > self::ALERT_ABOVE) {
            return true;
        }

        return self::crossed($adminWindow, $coins) || self::crossed($agencyWindow, $coins);
    }

    private static function crossed(int $window, int $coins): bool
    {
        return $window > self::ALERT_ABOVE && $window - $coins <= self::ALERT_ABOVE;
    }

    /**
     * The two running totals of the last hour, read from the charges rows the engine wrote (the audit is the source): additions only, panel charges only.
     *
     * @return array{admin:int, agency:int}
     */
    public static function windows(int $adminId, int $agencyId): array
    {
        $since = now()->subMinutes(self::WINDOW_MINUTES);
        $rows = fn () => \Illuminate\Support\Facades\DB::table('charges')
            ->where('charger_type', 'dash')
            ->where('amount', '>', 0)
            ->where('created_at', '>=', $since);

        return [
            'admin' => (int) $rows()->where('charger_id', $adminId)->sum('amount'),
            'agency' => (int) $rows()->where('agency_id', $agencyId)->sum('amount'),
        ];
    }

    public static function alert(string $agency, string $actor, int $coins): void
    {
        \App\Services\Notifications\Notifier::sendSafely(self::EVENT, 'admins', [
            'admin' => $actor,
            'agency' => $agency,
            'amount' => number_format(abs($coins)),
            'direction' => $coins < 0 ? __('paymentgateways::admin.charge_deduct') : __('paymentgateways::admin.charge_add'),
        ]);
    }
}
