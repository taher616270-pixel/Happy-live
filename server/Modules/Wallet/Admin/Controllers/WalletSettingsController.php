<?php

namespace Modules\Wallet\Admin\Controllers;

use App\Helpers\Common;
use App\Services\SettingsService;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wallet\Support\CoinRate;
use Modules\Wallet\Support\ConvertRates;

/**
 * The wallet's settings page (admin/wallet-settings, the last item of its menu section): the switch to freeze the wallets of every user. It writes the settings key `stop_charge`, the
 * money kill-switch the charging doors read (Common::stopSwitch), so the key keeps its name and its fail-closed readers.
 */
class WalletSettingsController
{
    /** One rule for the page and its three saves: platform administrators only (it prices every coin: no grantable permission). */
    private static function allowed(): bool
    {
        $user = Admin::user();

        return $user !== null && $user->can('*');
    }

    /** The wallet's settings page: the Wallet tab (freeze switch, coin pictures, coin price) and the Conversion tab. Platform administrators only, like the saves it posts to; the menu row is `platform_only`, so nobody else sees it. */
    public function index(Content $content)
    {
        if (! self::allowed()) {
            abort(403);
        }

        return $content
            ->title(__('wallet::feature.permissions.settings'))
            ->body(view('wallet::settings.index'));
    }

    public function freezeAll(Request $request): JsonResponse
    {
        // a global money switch: platform administrators only
        if (! self::allowed()) {
            abort(403);
        }

        $value = $request->input('stop_charge') === 'false' ? '0' : '1';
        Common::withGuardedKeyWrite(fn () => (new SettingsService())->set('stop_charge', $value));

        return response()->json(['status' => true, 'stop_charge' => (int) $value]);
    }

    /**
     * The one price of the coin (N = coins per 1 USD): a whole number from 1, typed twice. Lowering it is not refused (the owner's decision),
     * the answer says `lowered` so the panel warns in text. Platform administrators only: it prices every charge, exchange and payout.
     */
    public function coinRate(Request $request): JsonResponse
    {
        if (! self::allowed()) {
            abort(403);
        }
        $value = $request->input('coin_rate');
        if (! CoinRate::isValid($value)) {
            return response()->json(['status' => false, 'message' => __('wallet::wallet.coin_rate_invalid', ['max' => number_format(CoinRate::MAX)])], 422);
        }
        try {
            $changed = app(CoinRate::class)->change($value, (string) $request->input('coin_rate_confirm'), (int) Admin::user()->getKey());
        } catch (\InvalidArgumentException) {
            return response()->json(['status' => false, 'message' => __('wallet::wallet.coin_rate_confirm_mismatch')], 422);
        }

        return response()->json(['status' => true, 'coin_rate' => $changed['to'], 'lowered' => $changed['lowered'], 'warning' => $changed['lowered'] ? __('wallet::wallet.coin_rate_lowered') : null]);
    }

    /**
     * The conversion rates: each a percent of the coin price N, from 0.01 to 100 with at most two decimals (never above 100%). Any of the four
     * may be sent; one invalid value refuses the whole save. Platform administrators only: it prices every dollar and diamond conversion.
     */
    public function convertRates(Request $request): JsonResponse
    {
        if (! self::allowed()) {
            abort(403);
        }
        $bps = [];
        foreach (ConvertRates::destinations() as $destination) {
            if (! $request->has($destination)) {
                continue;
            }
            $value = trim((string) $request->input($destination));
            if (preg_match('/^(\d{1,3})(?:\.(\d{1,2}))?\z/', $value, $m) !== 1) {
                return response()->json(['status' => false, 'message' => __('wallet::wallet.convert_invalid')], 422);
            }
            $bp = (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
            if (! ConvertRates::isValidBp($bp)) {
                return response()->json(['status' => false, 'message' => __('wallet::wallet.convert_invalid')], 422);
            }
            $bps[$destination] = $bp;
        }
        // the switch beside each price: a host may move his dollars to himself, to a user or to a charging agent. The settings keep the names they always had; a switch nobody wrote is on
        $switches = [];
        foreach (array_values(ConvertRates::SWITCHES) as $key) {
            if ($request->has($key)) {
                $switches[$key] = in_array($request->input($key), [1, '1', true, 'true', 'on'], true) ? '1' : '0';
            }
        }
        foreach ($bps as $destination => $bp) {
            ConvertRates::set($destination, $bp);
        }
        foreach ($switches as $key => $value) {
            (new SettingsService())->set($key, $value);
        }

        return response()->json(['status' => true, 'percents' => array_map(fn (int $bp) => $bp / 100, $bps), 'switches' => $switches]);
    }
}
