<?php

namespace Modules\AgencyApp\Classes;

use App\Models\Setting;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use App\Support\SettingsGuardRule;
use Modules\AgencyApp\Services\Earnings\TargetDiamondsRateService;
use Modules\AgencyApp\Support\TargetPeriod;

/**
 * What the agencies feature says about the settings table: the target period decides how the salary engine slices time and what the
 * Targets page will accept as a days requirement, so an unrecognised value would not fail loudly - it would quietly become
 * "monthly" at every read site. It is normalised once, on the way in, by whichever settings writer carries it (the generic
 * settings page used to do this inline). The agencies provider registers it: SettingsGuard::register('agencies', new AgencySettingsRule()).
 */
final class AgencySettingsRule implements SettingsGuardRule
{
    public function normalize(array $data): array
    {
        if (array_key_exists(AgencyTargetPeriod::SETTING_KEY, $data)) {
            $data[AgencyTargetPeriod::SETTING_KEY] = TargetPeriod::normalize($data[AgencyTargetPeriod::SETTING_KEY]);
        }

        // dead keys: the conversion rates live on the Withdrawal Settings page now; a stray post of one is never persisted again. The
        // target's own diamonds-per-dollar rate too (owner 11-11: one price, the coin's - the target pages value at it since 11-18)
        unset($data['zones_coins'], $data['super_admin_coins'], $data['shipping_coins'], $data['user_coins'], $data[TargetDiamondsRateService::KEY]);

        return $data;
    }

    public function refusal(array $data): ?string
    {
        // the hours on the mic that count a day (owner 11-16): more than none, twelve at most
        if (array_key_exists(\Modules\AgencyApp\Support\AchievedDay::SETTING_KEY, $data)
            && ! \Modules\AgencyApp\Support\AchievedDay::valid($data[\Modules\AgencyApp\Support\AchievedDay::SETTING_KEY])) {
            return __('hours_required_for_achieved_day_invalid', ['max' => \Modules\AgencyApp\Support\AchievedDay::MAX_HOURS]);
        }

        // who takes a host out of an agency (owner 11-16): one of the three, never a stray value that would read as the default
        if (array_key_exists(\Modules\AgencyApp\Support\AgencyLeaveSettings::MODE_KEY, $data)
            && ! in_array($data[\Modules\AgencyApp\Support\AgencyLeaveSettings::MODE_KEY], \Modules\AgencyApp\Support\AgencyLeaveSettings::MODES, true)) {
            return __('host_leave_mode_invalid');
        }

        // the host diamond's picture is a file the admin uploads, never a path typed into the post
        if (array_key_exists(\Modules\AgencyApp\Support\HostDiamondImage::KEY, $data)
            && ! \Modules\AgencyApp\Support\HostDiamondImage::valid($data[\Modules\AgencyApp\Support\HostDiamondImage::KEY])) {
            return __('host_diamond_image_invalid');
        }

        return null;
    }

    public function activationRefusals(array $data): array
    {
        return [];
    }

    public function ownsKey(string $key): bool
    {
        return false;
    }

    public function keepsStoredOnBlank(string $key, mixed $value): bool
    {
        return false;
    }

    public function saving(Setting $setting): void
    {
    }
}
