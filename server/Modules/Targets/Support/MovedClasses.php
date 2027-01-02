<?php

namespace Modules\Targets\Support;

/**
 * The classes of this feature that moved (out of app/, or out of another module), by their old name. A queued job, a stored class name
 * or a caller that still says the old name gets the moved class: the alias is made when the old name is first asked for, never earlier.
 * (They lived in the base's App\Support\MovedClasses; the base names no feature, so each feature holds its own.)
 */
final class MovedClasses
{
    private const MAP = [
    // the ladder: the agencies' names and the older app's names
    'App\\Console\\Commands\\BackfillTargetAppShare' => 'Modules\\Targets\\Console\\BackfillTargetAppShare',
    'App\\Console\\Commands\\BackfillTargetGeneration' => 'Modules\\Targets\\Console\\BackfillTargetGeneration',
    'App\\Models\\Target' => 'Modules\\Targets\\Entities\\Target',
    'App\\Models\\TargetEdit' => 'Modules\\Targets\\Entities\\TargetEdit',
    'App\\Models\\TargetGeneration' => 'Modules\\Targets\\Entities\\TargetGeneration',
    'Modules\\AgencyApp\\Console\\BackfillTargetAppShare' => 'Modules\\Targets\\Console\\BackfillTargetAppShare',
    'Modules\\AgencyApp\\Console\\BackfillTargetGeneration' => 'Modules\\Targets\\Console\\BackfillTargetGeneration',
    'Modules\\AgencyApp\\Console\\ConvertTargetsToUsdAmounts' => 'Modules\\Targets\\Console\\ConvertTargetsToUsdAmounts',
    'Modules\\AgencyApp\\Entities\\Target' => 'Modules\\Targets\\Entities\\Target',
    'Modules\\AgencyApp\\Entities\\TargetEdit' => 'Modules\\Targets\\Entities\\TargetEdit',
    'Modules\\AgencyApp\\Entities\\TargetGeneration' => 'Modules\\Targets\\Entities\\TargetGeneration',
    'Modules\\AgencyApp\\Services\\Earnings\\EloquentTargetLadder' => 'Modules\\Targets\\Services\\EloquentTargetLadder',
    'App\\Admin\\Controllers\\UnitTargetPolicyController' => 'Modules\\Targets\\Http\\Controllers\\Admin\\UnitTargetPolicyController',
    'App\\Console\\Commands\\PruneUnitTargetAccrualsCommand' => 'Modules\\Targets\\Console\\PruneUnitTargetAccrualsCommand',
    'App\\Jobs\\AccrueUnitTargetDiamonds' => 'Modules\\Targets\\Jobs\\AccrueUnitTargetDiamonds',
    'App\\Jobs\\SettleTargetSystemSwitch' => 'Modules\\Targets\\Jobs\\SettleTargetSystemSwitch',
    'App\\Models\\UnitTargetAccrual' => 'Modules\\Targets\\Entities\\UnitTargetAccrual',
    'App\\Models\\UnitTargetCounter' => 'Modules\\Targets\\Entities\\UnitTargetCounter',
    'App\\Models\\UnitTargetDiamondOffset' => 'Modules\\Targets\\Entities\\UnitTargetDiamondOffset',
    'App\\Models\\UnitTargetPayout' => 'Modules\\Targets\\Entities\\UnitTargetPayout',
    'App\\Models\\UnitTargetPolicy' => 'Modules\\Targets\\Entities\\UnitTargetPolicy',
    'App\\Models\\UnitTargetReturnedCarry' => 'Modules\\Targets\\Entities\\UnitTargetReturnedCarry',
    'App\\Models\\UnitTargetSystemChange' => 'Modules\\Targets\\Entities\\UnitTargetSystemChange',
    'App\\Observers\\UnitTargetSystemChangeObserver' => 'Modules\\Targets\\Observers\\UnitTargetSystemChangeObserver',
    'App\\Services\\Earnings\\UnitTargetLedger' => 'Modules\\Targets\\Services\\Earnings\\UnitTargetLedger',
    'App\\Services\\Earnings\\UnitTargetStats' => 'Modules\\Targets\\Services\\Earnings\\UnitTargetStats',
    'App\\Services\\Earnings\\UnitTargetSystem' => 'Modules\\Targets\\Services\\Earnings\\UnitTargetSystem',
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
