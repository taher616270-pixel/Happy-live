<?php

namespace Modules\AgencyApp\Support;

/**
 * The classes of this feature that moved (out of app/, or out of another module), by their old name. A queued job, a stored class name
 * or a caller that still says the old name gets the moved class: the alias is made when the old name is first asked for, never earlier.
 * (They lived in the base's App\Support\MovedClasses; the base names no feature, so each feature holds its own.)
 */
final class MovedClasses
{
    private const MAP = [
    'App\\Admin\\Actions\\AcceptAgencyAction' => 'Modules\\AgencyApp\\Actions\\AcceptAgencyAction',
    'App\\Admin\\Actions\\ChangeAgencyAction' => 'Modules\\AgencyApp\\Actions\\ChangeAgencyAction',
    'App\\Admin\\Actions\\ChangeUsersAgencyAction' => 'Modules\\AgencyApp\\Actions\\ChangeUsersAgencyAction',
    'App\\Admin\\Actions\\Concerns\\ScopesAgencyActions' => 'Modules\\AgencyApp\\Actions\\Concerns\\ScopesAgencyActions',
    'App\\Admin\\Actions\\EarningsAction' => 'Modules\\AgencyApp\\Actions\\EarningsAction',
    'App\\Admin\\Actions\\KickOfAgencyAction' => 'Modules\\AgencyApp\\Actions\\KickOfAgencyAction',
    'App\\Admin\\Actions\\PayEarningsAction' => 'Modules\\AgencyApp\\Actions\\PayEarningsAction',
    'App\\Admin\\Actions\\RefuseAgencyAction' => 'Modules\\AgencyApp\\Actions\\RefuseAgencyAction',
    'App\\Admin\\Controllers\\AdminUsersController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AdminUsersController',
    'App\\Admin\\Controllers\\AgencyController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyController',
    'App\\Admin\\Controllers\\AgencyControllers\\AgencyTargetController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyControllers\\AgencyTargetController',
    'App\\Admin\\Controllers\\AgencyControllers\\HostDiamondController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyControllers\\HostDiamondController',
    'App\\Admin\\Controllers\\AgencyControllers\\UserController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyControllers\\UserController',
    'App\\Admin\\Controllers\\AgencyJoinRequestController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyJoinRequestController',
    'App\\Admin\\Controllers\\AgencySettingsController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencySettingsController',
    'App\\Admin\\Controllers\\AgencyStatisticController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyStatisticController',
    'App\\Admin\\Controllers\\AgencyUserJobController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyUserJobController',
    'App\\Admin\\Controllers\\AgencyWalletController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AgencyWalletController',
    'App\\Admin\\Controllers\\AppearChargerAgencyController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\AppearChargerAgencyController',
    'App\\Admin\\Controllers\\Concerns\\AgencyPortalTrait' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Concerns\\AgencyPortalTrait',
    'App\\Admin\\Controllers\\Concerns\\AgencyUserPortalTrait' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Concerns\\AgencyUserPortalTrait',
    'App\\Admin\\Controllers\\Concerns\\AppearChargerAgencyPortalTrait' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Concerns\\AppearChargerAgencyPortalTrait',
    'App\\Admin\\Controllers\\EarningPayoutHistoryController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\EarningPayoutHistoryController',
    'App\\Admin\\Controllers\\Filter\\AgencyController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Filter\\AgencyController',
    'App\\Admin\\Controllers\\HostAgencyEarningsController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\HostAgencyEarningsController',
    'App\\Admin\\Controllers\\HostEarningsController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\HostEarningsController',
    'App\\Admin\\Controllers\\RemainingDiamondHistoryController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\RemainingDiamondHistoryController',
    'App\\Admin\\Controllers\\ReportController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\ReportController',
    'App\\Admin\\Controllers\\Screens\\PortalAgenciesController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Screens\\PortalAgenciesController',
    'App\\Admin\\Controllers\\Screens\\PortalAgencyUsersController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\Screens\\PortalAgencyUsersController',
    'App\\Admin\\Controllers\\V2\\TargetEarningsController' => 'Modules\\AgencyApp\\Http\\Controllers\\Admin\\V2\\TargetEarningsController',
    'App\\Console\\Commands\\BackfillAgencyCountryId' => 'Modules\\AgencyApp\\Console\\BackfillAgencyCountryId',
    'App\\Console\\Commands\\CloseTargetWindow' => 'Modules\\AgencyApp\\Console\\CloseTargetWindow',
    'App\\Console\\Commands\\ListUnsettledSalaryHosts' => 'Modules\\AgencyApp\\Console\\ListUnsettledSalaryHosts',
    'App\\Console\\Commands\\RealTimeProjectMonthlyCommand' => 'Modules\\AgencyApp\\Console\\RealTimeProjectMonthlyCommand',
    'App\\Console\\Commands\\RemainingDiamondUsersCommand' => 'Modules\\AgencyApp\\Console\\RemainingDiamondUsersCommand',
    'App\\Console\\Commands\\SettleSalaryHost' => 'Modules\\AgencyApp\\Console\\SettleSalaryHost',
    'App\\Console\\Commands\\UpdateAgencyMonthlyActivityCommand' => 'Modules\\AgencyApp\\Console\\UpdateAgencyMonthlyActivityCommand',
    'App\\Console\\Commands\\UpdateUserSalaries' => 'Modules\\AgencyApp\\Console\\UpdateUserSalaries',
    'App\\Domain\\Repositories\\AdditionalInfoRepository' => 'Modules\\AgencyApp\\Repositories\\AdditionalInfoRepository',
    'App\\Domain\\Repositories\\AgencyEarningsRepository' => 'Modules\\AgencyApp\\Repositories\\AgencyEarningsRepository',
    'App\\Domain\\Repositories\\AgencyHostInviteRepository' => 'Modules\\AgencyApp\\Repositories\\AgencyHostInviteRepository',
    'App\\Domain\\Repositories\\AgencyJoinRequestRepository' => 'Modules\\AgencyApp\\Repositories\\AgencyJoinRequestRepository',
    'App\\Domain\\Repositories\\AgencyRepository' => 'Modules\\AgencyApp\\Repositories\\AgencyRepository',
    'App\\Domain\\Repositories\\AgencyUserJobRepository' => 'Modules\\AgencyApp\\Repositories\\AgencyUserJobRepository',
    'App\\Domain\\Repositories\\LeaveAgencyRequestRepository' => 'Modules\\AgencyApp\\Repositories\\LeaveAgencyRequestRepository',
    'App\\Domain\\Repositories\\TimeLogRepository' => 'Modules\\AgencyApp\\Repositories\\TimeLogRepository',
    'App\\Domain\\Repositories\\UserEarningsRepository' => 'Modules\\AgencyApp\\Repositories\\UserEarningsRepository',
    'App\\Domain\\Repositories\\UsersJoinedAgencyRepository' => 'Modules\\AgencyApp\\Repositories\\UsersJoinedAgencyRepository',
    'App\\Domain\\Services\\AgencyHostInviteService' => 'Modules\\AgencyApp\\Services\\Domain\\AgencyHostInviteService',
    'App\\Domain\\Services\\AgencyService' => 'Modules\\AgencyApp\\Services\\Domain\\AgencyService',
    'App\\Exports\\AgencyCharge' => 'Modules\\AgencyApp\\Exports\\AgencyCharge',
    'App\\Exports\\AgencyChargeTransactions' => 'Modules\\AgencyApp\\Exports\\AgencyChargeTransactions',
    'App\\Http\\Controllers\\Api\\V2\\AgencyController' => 'Modules\\AgencyApp\\Http\\Controllers\\Api\\V2\\AgencyController',
    'App\\Http\\Middleware\\RemainingDiamondsMiddleware' => 'Modules\\AgencyApp\\Http\\Middleware\\RemainingDiamondsMiddleware',
    'App\\Http\\Middleware\\WebAgencyFeatureEnable' => 'Modules\\AgencyApp\\Http\\Middleware\\WebAgencyFeatureEnable',
    'App\\Http\\Resources\\Api\\V1\\AdminsAgencyResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\AdminsAgencyResource',
    'App\\Http\\Resources\\Api\\V1\\AgencyCurrentMonthResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\AgencyCurrentMonthResource',
    'App\\Http\\Resources\\Api\\V1\\AgencyDetailsResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\AgencyDetailsResource',
    'App\\Http\\Resources\\Api\\V1\\AgencyJoinReqResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\AgencyJoinReqResource',
    'App\\Http\\Resources\\Api\\V1\\AgencyResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\AgencyResource',
    'App\\Http\\Resources\\Api\\V1\\AgencyUsersTargetResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\AgencyUsersTargetResource',
    'App\\Http\\Resources\\Api\\V1\\AllDataAgencyResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\AllDataAgencyResource',
    'App\\Http\\Resources\\Api\\V1\\GeneralAgencyResource' => 'Modules\\PaymentGateways\\Http\\Resources\\GeneralAgencyResource',
    'App\\Http\\Resources\\Api\\V1\\HistoryAgencyResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\HistoryAgencyResource',
    'App\\Http\\Resources\\Api\\V1\\MyDataForAgencyNewResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\MyDataForAgencyNewResource',
    'App\\Http\\Resources\\Api\\V1\\MyDataForAgencyResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\MyDataForAgencyResource',
    'App\\Http\\Resources\\Api\\V1\\ProfileForAjancyResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\ProfileForAjancyResource',
    'App\\Http\\Resources\\Api\\V1\\UserAgencyResource' => 'Modules\\AgencyApp\\Transformers\\Api\\V1\\UserAgencyResource',
    'App\\Http\\Resources\\DollarChargeAgencyResource' => 'Modules\\AgencyApp\\Transformers\\DollarChargeAgencyResource',
    'App\\Http\\Resources\\JoinedAgencyResource' => 'Modules\\AgencyApp\\Transformers\\JoinedAgencyResource',
    'App\\Jobs\\ProcessTargetDiamonds' => 'Modules\\AgencyApp\\Jobs\\ProcessTargetDiamonds',
    'App\\Models\\Agency' => 'Modules\\AgencyApp\\Entities\\Agency',
    'App\\Models\\AgencyFreezeHistory' => 'Modules\\AgencyApp\\Entities\\AgencyFreezeHistory',
    'App\\Models\\AgencyJoinRequest' => 'Modules\\AgencyApp\\Entities\\AgencyJoinRequest',
    'App\\Models\\AgencyManagerDeleted' => 'Modules\\AgencyApp\\Entities\\AgencyManagerDeleted',
    'App\\Models\\AgencyTargetEarning' => 'Modules\\AgencyApp\\Entities\\AgencyTargetEarning',
    'App\\Models\\Agent' => 'Modules\\AgencyApp\\Entities\\Agent',
    'App\\Models\\CountryCategory' => 'Modules\\AgencyApp\\Entities\\CountryCategory',
    'App\\Models\\EarningPayoutTransaction' => 'Modules\\AgencyApp\\Entities\\EarningPayoutTransaction',
    'App\\Models\\RemainingDiamond' => 'Modules\\AgencyApp\\Entities\\RemainingDiamond',
    'App\\Models\\Scopes\\HostAgencyScope' => 'Modules\\AgencyApp\\Entities\\Scopes\\HostAgencyScope',
    'App\\Models\\TargetLadderDiamondOffset' => 'Modules\\AgencyApp\\Entities\\TargetLadderDiamondOffset',
    'App\\Models\\TimeLog' => 'Modules\\AgencyApp\\Entities\\TimeLog',
    'App\\Models\\UserTarget' => 'Modules\\AgencyApp\\Entities\\UserTarget',
    'App\\Models\\UserTargetEarning' => 'Modules\\AgencyApp\\Entities\\UserTargetEarning',
    'App\\Models\\UsersJoinedAgency' => 'Modules\\AgencyApp\\Entities\\UsersJoinedAgency',
    'App\\Observers\\AgencyJoinRequestObserver' => 'Modules\\AgencyApp\\Observers\\AgencyJoinRequestObserver',
    'App\\Observers\\AgencyObserver' => 'Modules\\AgencyApp\\Observers\\AgencyObserver',
    'App\\Observers\\UserEarningsObserver' => 'Modules\\AgencyApp\\Observers\\UserEarningsObserver',
    'App\\Services\\Agencies\\AgencyMembershipService' => 'Modules\\AgencyApp\\Services\\Agencies\\AgencyMembershipService',
    'App\\Services\\Agencies\\AgencyProfileMemberRows' => 'Modules\\AgencyApp\\Services\\Agencies\\AgencyProfileMemberRows',
    'App\\Services\\Agencies\\AgencyWalletSeams' => 'Modules\\AgencyApp\\Services\\Agencies\\AgencyWalletSeams',
    'App\\Services\\Agencies\\AgencyWithdrawalSource' => 'Modules\\AgencyApp\\Services\\Agencies\\AgencyWithdrawalSource',
    'App\\Services\\Agencies\\ChargeAgents' => 'Modules\\AgencyApp\\Services\\Agencies\\ChargeAgents',
    'App\\Services\\Earnings\\AgencyTargetPeriod' => 'Modules\\AgencyApp\\Services\\Earnings\\AgencyTargetPeriod',
    'App\\Services\\Earnings\\DiamondsConsumedDuringEarningPass' => 'Modules\\AgencyApp\\Services\\Earnings\\DiamondsConsumedDuringEarningPass',
    'App\\Services\\Earnings\\HostEarningsService' => 'Modules\\AgencyApp\\Services\\Earnings\\HostEarningsService',
    'App\\Services\\Earnings\\RegularTarget' => 'Modules\\AgencyApp\\Services\\Earnings\\RegularTarget',
    'App\\Services\\Earnings\\TargetDiamondsRateService' => 'Modules\\AgencyApp\\Services\\Earnings\\TargetDiamondsRateService',
    'App\\Services\\Earnings\\TargetEarningCloseLedger' => 'Modules\\AgencyApp\\Services\\Earnings\\TargetEarningCloseLedger',
    'App\\Services\\Earnings\\TargetEarningDistributionRatioMisconfigured' => 'Modules\\AgencyApp\\Services\\Earnings\\TargetEarningDistributionRatioMisconfigured',
    'App\\Services\\Earnings\\TargetLadderCounterReset' => 'Modules\\AgencyApp\\Services\\Earnings\\TargetLadderCounterReset',
    'App\\Support\\TargetPeriod' => 'Modules\\AgencyApp\\Support\\TargetPeriod',
    'App\\Traits\\Earnings\\UserEarningsTrait' => 'Modules\\AgencyApp\\Traits\\Earnings\\UserEarningsTrait',
    'Modules\\RoleRewards\\Entities\\UserHistoryReward' => 'Modules\\AgencyApp\\Entities\\UserHistoryReward',
    ];

    private static bool $registered = false;

    /** @var array<string, string>|null */
    private static ?array $lower = null;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        spl_autoload_register(static function (string $class): void {
            // PHP looks classes up without regard to case, so `App\Models\PK` finds `App\Models\Pk`; the map does the same.
            self::$lower ??= array_change_key_case(self::MAP);
            $new = self::MAP[$class] ?? self::$lower[strtolower($class)] ?? null;
            if ($new !== null && (class_exists($new) || trait_exists($new) || interface_exists($new))) {
                class_alias($new, $class);
            }
        });
    }

    /** @return array<string, string> old name => new name */
    public static function map(): array
    {
        return self::MAP;
    }
}
