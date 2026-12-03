<?php

namespace Modules\PaymentGateways\Support;

/**
 * The classes of this feature that moved out of app/ (1.x), by their old name. A stale panel page, a stored class name or a caller
 * that still says the old name gets the moved class: the alias is made when the old name is first asked for, never earlier.
 */
final class MovedClasses
{
    private const MAP = [
        'App\\Admin\\Actions\\ChargeAction2' => 'Modules\\PaymentGateways\\Admin\\Actions\\ChargeAction2',
        'Modules\\PaymentGateways\\Admin\\Actions\\ChargeAction2' => 'Modules\\PaymentGateways\\Admin\\Actions\\ChargeAction2',
        'App\\Admin\\Actions\\UsersChargeAction' => 'Modules\\PaymentGateways\\Admin\\Actions\\UsersChargeAction',
        'App\\Admin\\Controllers\\ChargesDetailsController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\ChargesDetailsController',
        'App\\Admin\\Controllers\\ChargeValueController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\ChargeValueController',
        'App\\Admin\\Controllers\\ChargesSettingController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\ChargesSettingController',
        'App\\Admin\\Controllers\\UsersChargeController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\UsersChargeController',
        'App\\Admin\\Controllers\\UserChargeHistoryController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\UserChargeHistoryController',
        'App\\Admin\\Controllers\\ChargeController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\ChargeController',
        'App\\Admin\\Controllers\\ChargeReportController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\ChargeReportController',
        'App\\Admin\\Controllers\\AdminRegionChargeController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\AdminRegionChargeController',
        'App\\Admin\\Controllers\\UserChargeReportController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\UserChargeReportController',
        'App\\Admin\\Controllers\\ChargerControllers\\ChargeController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\ChargerControllers\\ChargeController',
        'App\\Admin\\Controllers\\ChargerControllers\\HomeController' => 'Modules\\PaymentGateways\\Admin\\Controllers\\ChargerControllers\\HomeController',
    ];

    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        spl_autoload_register(static function (string $class): void {
            $new = self::MAP[$class] ?? null;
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
