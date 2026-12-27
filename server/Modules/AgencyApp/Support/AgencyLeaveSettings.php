<?php

namespace Modules\AgencyApp\Support;

/**
 * What the agencies' settings say about a host leaving and about the shipping agencies' withdrawals.
 */
class AgencyLeaveSettings
{
    /** the setting that says who takes a host out of an agency (owner 11-16) */
    public const MODE_KEY = 'host_leave_mode';

    /** the host leaves by himself, whenever he likes (the default) */
    public const MODE_SELF = 'self';

    /** the agency owner takes the host out, whenever he likes; the host cannot leave by himself */
    public const MODE_OWNER = 'owner';

    /** nobody leaves: only the platform admin takes a host out, from the panel */
    public const MODE_ADMIN = 'admin';

    public const MODES = [self::MODE_SELF, self::MODE_OWNER, self::MODE_ADMIN];

    /**
     * Who takes a host out of his agency (owner 11-16: "leaving is exactly like a transfer"; the day window is gone). Whatever the mode, the
     * platform admin may take a host out from the panel. A value that is none of the three reads as the default.
     */
    public static function mode(): string
    {
        $value = \App\Services\SettingsService::getSettingValue(self::MODE_KEY);

        return in_array($value, self::MODES, true) ? $value : self::MODE_SELF;
    }

    /** the host may leave his agency by himself, now */
    public static function hostMayLeave(): bool
    {
        return self::mode() === self::MODE_SELF;
    }

    /** the agency owner may take a host out of his agency */
    public static function ownerMayRemove(): bool
    {
        return self::mode() === self::MODE_OWNER;
    }

    /** the old answer the app reads (host_can_leave_agency): whether the leave button works */
    public static function hostCanLeaveAgency(): bool
    {
        return self::hostMayLeave();
    }

    /**
     * The old day window the app reads (leave_window). There is no window any more: always open, the whole month, so a build that still
     * checks it never refuses a host the mode lets leave.
     */
    public static function leaveWindow(): array
    {
        return ['open' => true, 'from' => 1, 'to' => 31];
    }

    /**
     * Minimum USD required to withdraw via a shipping agency. Returns null when
     * unset (no minimum enforced) so the default preserves current behavior.
     * This is a separate floor from the platform-wide limit_daily_withdrawal.
     */
    public static function minWithdrawShipping(): ?int
    {
        $value = \App\Services\SettingsService::getSettingValue('min_withdraw_shipping');
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        return max(0, (int) $value);
    }
}
