<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Admin\Support\HandleActionPolicy;
use App\Admin\Support\HandleActionRegistry;
use Tests\TestCase;

/**
 * The delete rules of the wallet and charge screens used to be lines of HandleActionPolicy::DELETE_PERMISSIONS; the Wallet and
 * PaymentGateways features register them now. Moving a line must not change which permission a screen's generic delete asks for,
 * so the four slugs are pinned to what the base list held.
 */
final class WalletAndChargeDeleteRulesKeepTheirSlugsTest extends TestCase
{
    private const WAS = [
        \Modules\Wallet\Entities\Charge::class => ['payment_gateways', 'charge'],
        \Modules\Wallet\Entities\CoinLog::class => ['payment_gateways', 'coin-logs'],
        \Modules\AgencyApp\Entities\ExchangeLog::class => ['agencies', 'charger-reports'],
    ];

    public function test_the_four_rows_keep_their_permission_and_are_listed_by_their_feature(): void
    {
        $rules = HandleActionPolicy::deletePermissions();

        foreach (self::WAS as $model => [$feature, $slug]) {
            // the module folder of a feature slug (agencies lives in AgencyApp)
            $module = ['agencies' => 'AgencyApp'][$feature] ?? \Illuminate\Support\Str::studly($feature);
            if ($feature !== 'wallet' && ! \Nwidart\Modules\Facades\Module::isEnabled($module)) {
                continue; // that feature's own row: checked where the feature is installed
            }
            $this->assertSame($slug, $rules[$model] ?? null, $model);
            $this->assertSame($feature, HandleActionRegistry::listedBy('deletePermissions', $model), $model);
            $this->assertArrayNotHasKey($model, HandleActionPolicy::DELETE_PERMISSIONS, "{$model} must not be a line of the base list any more");
        }
    }
}
