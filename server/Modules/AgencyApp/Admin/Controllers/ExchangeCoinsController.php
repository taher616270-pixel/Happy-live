<?php

namespace Modules\AgencyApp\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Services\SettingsService;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Illuminate\Http\Request;

/**
 * The saver of the diamonds-to-coins exchange pair (POST admin/exchange-coins, the coin exchange tab of the charges settings): it was
 * the exchange action of the Public module's UpgradeLevelController until 2026-10-23, when that module was dissolved into the
 * features its actions served.
 */
class ExchangeCoinsController extends MainController
{
    public function exchange(Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('edit-exchange');
        }

        $back = url(config('admin.route.prefix') . '/charges-settings?firsttab=coinExchange');

        $x = $request->input('exchange_min_diamonds');
        $y = $request->input('exchange_coins_for_min');

        // whole numbers from 1 to 9e15 (big numbers, Salim 11-17): a float or decimal text is taken only when it is whole, never rounded
        $x = \Modules\AgencyApp\Helpers\ExchangePairHelper::wholeNumber($x);
        $y = \Modules\AgencyApp\Helpers\ExchangePairHelper::wholeNumber($y);
        if ($x === null || $y === null) {
            admin_toastr(__('Exchange values must be positive whole numbers'), 'error');
            return redirect($back);
        }

        // the pair is storable when a whole percentage gives exactly Y coins for X diamonds (the key the old screens still read),
        // judged in whole numbers
        $percentage = \Modules\AgencyApp\Helpers\ExchangePairHelper::equivalentPercentage($x, $y);

        if ($percentage === null) {
            [$low, $high] = \Modules\AgencyApp\Helpers\ExchangePairHelper::nearestValidCoins($x, $y);
            $suggestions = implode(' / ', array_filter([$low, $high], fn ($v) => $v !== null));
            admin_toastr(
                __('The pair :x diamonds = :y coins has no exact rate for the app and cannot be saved.', ['x' => $x, 'y' => $y])
                . ($suggestions !== '' ? ' ' . __('Nearest valid coin values: :values', ['values' => $suggestions]) : ''),
                'error'
            );
            return redirect($back);
        }

        $pairSettings = [
            'exchange_min_diamonds' => $x,
            'exchange_coins_for_min' => $y,
            // Kept in sync on every save: the mobile app and
            // RemainingDiamondUsersCommand still compute with this key.
            'exchange_coin_percentage' => $percentage,
        ];

        // #186 / #365: all three keys are in SettingObserver::refreshCache()'s
        // unconditional forget list, so the manual forget+put here (with a
        // year-long TTL) duplicated it on every save.
        foreach ($pairSettings as $key => $value) {
            (new SettingsService())->set($key, $value);
        }

        admin_toastr(__('Settings updated successfully!'), 'success');
        return redirect($back);
    }
}
