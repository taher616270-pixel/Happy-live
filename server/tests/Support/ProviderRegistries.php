<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Admin\Support\AdminAccountParts;
use App\Admin\Support\AdminNotificationLinks;
use App\Admin\Support\GridImage;
use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\NotificationPortals;
use App\Admin\Support\PanelSlots;
use App\Admin\Support\PortalHandleActions;
use App\Admin\Support\PortalRoles;
use App\Admin\Support\ProfileTabData;
use App\Admin\Support\ProfileTabs;
use App\Admin\Support\RewardKinds;
use App\Admin\Support\SortableModels;
use App\Admin\Support\UserGridColumns;
use App\Admin\Support\UserRowActions;
use App\Services\Media\MediaFormats;
use App\Services\Notifications\NotificationTypes;
use App\Services\Settings\SensitiveKeyGuard;
use App\Support\BanRestrictions;
use App\Support\BannerEventTargets;
use App\Support\Counters\UnreadCounters;
use App\Support\EffectSwitches;
use App\Support\FailedJobs\FailedJobRules;
use App\Support\FeatureCalls;
use App\Support\FeatureModels;
use App\Support\FeatureRegistrations;
use App\Support\HomeTabs;
use App\Support\Identity\IdentityMethods;
use App\Support\Media\MediaAuditTargets;
use App\Support\ModelExtensions;
use App\Support\NavIconRules;
use App\Support\Otp\OtpChannels;
use App\Support\ProfileUpdateParts;
use App\Support\RealtimeWatchlist;
use App\Support\Rewards\PrizeKinds;
use App\Support\Rewards\RewardPickers;
use App\Support\Routing\ResourceDeleteGuards;
use App\Support\Scope\ScopedModels;
use App\Support\SensitiveKeys;
use App\Support\SettingsGuard;
use App\Support\SmokeProbes;
use App\Support\StripPlaces;
use App\Support\ThrottleMessages;
use App\Support\Uploads\UploadScopes;
use App\Support\UserColumns;
use App\Support\UserExtensions;
use App\Support\UserInfoSections;
use App\Support\UserPayload;
use App\Support\UserSettingColumns;
use App\Support\VersionPayload;
use App\Support\WatchChecks;

/**
 * The static registries the service providers of the base and of the features write to from register() and boot().
 *
 * A new application is built for every test, but a static lives as long as the process: what one test's providers put in a registry (a panel slot, a
 * portal role, a guarded key, a strip place...) is still there for the next test, which then finds the slots of a feature that is not enabled in
 * its application (a screen pointing at a view namespace nobody registered). Every test that ends goes through here, so the next one starts with
 * empty registries and its own providers fill them again.
 *
 * The list is written out on purpose: a registry that gets a provider writer joins it here, with its flush() (or forget()). Not in it, on purpose: the
 * caches that are read from the database or the disk and not written by a provider (SettingsService, FeatureSwitch, FeatureRegistry, the secrets
 * caches...), and the registries whose own tests fill them by hand and flush them (ManifestSlots, RemovalChecks, AccessGates, BanHooks, SearchFilters).
 */
final class ProviderRegistries
{
    public static function flush(): void
    {
        AdminAccountParts::flush();
        AdminNotificationLinks::flush();
        BanRestrictions::flush();
        BannerEventTargets::flush();
        EffectSwitches::flush();
        FailedJobRules::flush();
        FeatureCalls::flush();
        FeatureModels::flush();
        FeatureRegistrations::flush();
        GridImage::flush();
        HandleActionRegistry::flush();
        HomeTabs::flush();
        IdentityMethods::flush();
        MediaAuditTargets::flush();
        MediaFormats::flush();
        ModelExtensions::flush();
        NavIconRules::flush();
        NotificationPortals::flush();
        NotificationTypes::flush();
        OtpChannels::flush();
        PanelSlots::flush();
        PortalHandleActions::flush();
        PortalRoles::flush();
        PrizeKinds::flush();
        ProfileTabData::flush();
        ProfileTabs::flush();
        ProfileUpdateParts::flush();
        RealtimeWatchlist::flush();
        ResourceDeleteGuards::flush();
        RewardKinds::flush();
        RewardPickers::flush();
        ScopedModels::flush();
        SensitiveKeyGuard::flush();
        SensitiveKeys::flush();
        SettingsGuard::flush();
        SmokeProbes::flush();
        SortableModels::flush();
        StripPlaces::flush();
        ThrottleMessages::flush();
        UnreadCounters::flush();
        UploadScopes::flush();
        UserColumns::flush();
        UserExtensions::flush();
        UserGridColumns::flush();
        UserInfoSections::flush();
        UserPayload::flush();
        UserRowActions::flush();
        UserSettingColumns::flush();
        VersionPayload::flush();
        WatchChecks::flush();
    }
}
