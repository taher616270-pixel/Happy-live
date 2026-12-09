<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use Tests\TestCase;

/**
 * M1 (wave 6): the wallet / charge base files reach the agencies, gifts, moments, events, regions, countries, store and
 * gateways features only through the seams (WithdrawalSources, CoinMovementSources, CoinLogOwners, DiamondStatisticsSources,
 * ChargeActors::agencyReader, SettingsNormalizers, WornItems, GiftLedger, EventRewardReports, CoinPackageCatalog and the
 * relations the features add with resolveRelationUsing). This pins that none of them names a feature class again: the
 * file's text, so a `use` or a `::class` that comes back fails here before it shows in the base-edges ratchet.
 */
final class M1WalletBaseNamesNoFeatureTest extends TestCase
{
    /** @return array<string, array{0: string, 1: list<string>}> */
    public static function files(): array
    {
        $agency = ['Modules\\AgencyApp\\Entities\\Agency', 'Modules\\Bd\\Entities\\Bd;', 'Models\\Bd::', 'BdEarningsLedger', 'HostAgencyScope', 'Modules\\AgencyApp\\Entities\\Target;', 'Models\\Target::', 'ShippingAgency', 'AgencyWallet;', 'AgencyWalletLog'];

        return [
            'WalletLog' => ['Modules/Wallet/Entities/WalletLog.php', ['Modules\\AgencyApp\\Entities\\Agency', 'Modules\\AgencyApp\\Entities\\Target;', 'Target::class', 'Agency::class']],
            'UserWithdrawal' => ['Modules/Wallet/Entities/UserWithdrawal.php', ['Models\\Agency', 'Models\\Bd']],
            'WalletHelper' => ['Modules/Wallet/Helpers/WalletHelper.php', ['Modules\\AgencyApp\\Entities\\Agency;', 'Agency::find', 'BdEarningsLedger::']],
            'UsersWalletController' => ['Modules/Wallet/Http/Controllers/Api/UsersWalletController.php', ['Modules\\AgencyApp\\Entities\\Agency;', 'Agency::find', '?Agency']],
            'WalletController' => ['Modules/Wallet/Http/Controllers/Api/WalletController.php', ['TransactionResource']],
            'UserWithdrawalController' => ['Modules/Wallet/Http/Controllers/Web/UserWithdrawalController.php', ['Models\\Agency', 'BdEarningsLedger::', 'AgencyWalletHelper::']],
            'WalletService' => ['Modules/Wallet/Services/WalletService.php', ['MomentUserGift', 'GiftLogRepository', 'WareRepository', 'AudioGiftsListResource', 'MomentGiftResource']],
            'CoinHelper' => ['Modules/Wallet/Helpers/CoinHelper.php', ['ShippingAgency']],
            'AddTargetToJsonController' => ['Modules/AgencyApp/Http/Controllers/Admin/AddTargetToJsonController.php', ['AgencyTargetPeriod', 'TargetPeriod']],
            'CoinReportController' => ['Modules/Wallet/Http/Controllers/Api/CoinReportController.php', ['DailyUserGift', 'WinnerReward', 'PaymentGatewayService', 'PaymentResource', 'ShippingAgency']],
            'RechargeCoinsReportResource' => ['Modules/Wallet/Http/Resources/RechargeCoinsReportResource.php', ['PaymentCoin']],
            'Charge' => ['Modules/Wallet/Entities/Charge.php', ['HostAgencyScope', 'RegionAccount', 'SubRegionAccount', 'CountryAccount', 'SubAdmin']],
            'ChargePartyPresenter' => ['Modules/Wallet/Services/Charges/ChargePartyPresenter.php', ['UserTargetEarning']],
            'CoinMovement' => ['Modules/Wallet/Services/Charges/CoinMovement.php', ['ShippingAdminTransaction']],
            'CoinMovementQuery' => ['Modules/Wallet/Services/Charges/CoinMovementQuery.php', ['ShippingAdminTransaction']],
            'ColorNamePacks' => ['Modules/Wallet/Services/Charges/ColorNamePacks.php', ['App\\Models\\Pack', 'PackAccessService']],
            'ChargeActors' => ['Modules/Wallet/Support/ChargeActors.php', ['Modules\\AgencyApp\\Entities\\Agency']],
        ];
    }

    /**
     * @dataProvider files
     *
     * @param  list<string>  $names
     */
    public function test_the_base_file_names_no_feature_class(string $file, array $names): void
    {
        $text = file_get_contents(base_path($file));
        $this->assertIsString($text, $file);

        foreach ($names as $name) {
            $this->assertStringNotContainsString($name, $text, "{$file} names {$name}: reach it through its seam");
        }
    }
}
