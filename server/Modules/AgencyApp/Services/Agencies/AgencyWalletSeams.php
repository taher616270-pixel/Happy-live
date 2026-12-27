<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Services\Agencies;

use Modules\AgencyApp\Entities\Agency;
use Modules\Wallet\Entities\Charge;
use Modules\Wallet\Entities\CoinLog;
use Modules\PaymentGateways\Entities\ShippingAgency;
use Modules\Wallet\Support\CoinLogOwners;
use Modules\AgencyApp\Entities\Scopes\HostAgencyScope;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Modules\Wallet\Support\ChargeActors;
use Modules\AgencyApp\Support\SettingsNormalizers;
use Modules\AgencyApp\Support\TargetPeriod;
use Modules\Wallet\Entities\UserWithdrawal;
use Modules\Wallet\Entities\WalletLog;

/**
 * What the agencies feature plugs into the wallet's own models and screens: the relations they used to declare themselves (same
 * names, same keys) and the reader the charge screens use to show an agency. Called from the agencies provider.
 */
final class AgencyWalletSeams
{
    public static function register(): void
    {
        // a charge row's agency: host agencies WITHOUT the type=1 scope, as the three relations always were
        Charge::resolveRelationUsing('agency', fn (Charge $c) => $c->belongsTo(Agency::class, 'agency_id')->withoutGlobalScope(HostAgencyScope::class));
        Charge::resolveRelationUsing('receiverage', fn (Charge $c) => $c->belongsTo(Agency::class, 'agency_id')->withoutGlobalScope(HostAgencyScope::class));
        // resolveRelationUsing stores the name verbatim while a real method is case-insensitive: callers eager-load both spellings
        foreach (['receiveragency', 'receiverAgency'] as $name) {
            Charge::resolveRelationUsing($name, fn (Charge $c) => $c->belongsTo(Agency::class, 'user_id')->withoutGlobalScope(HostAgencyScope::class));
        }

        // the counterpart of a wallet log row, by its related_type (WalletLog::relatedFor)
        WalletLog::resolveRelationUsing('target', fn (WalletLog $l) => app(\Modules\AgencyApp\Contracts\TargetLadder::class)->levelOf($l, 'related_id'));
        WalletLog::resolveRelationUsing('relatedAgency', fn (WalletLog $l) => $l->belongsTo(Agency::class, 'related_id'));

        // the source of an agency / BD withdrawal request
        UserWithdrawal::resolveRelationUsing('agency', fn (UserWithdrawal $w) => $w->belongsTo(Agency::class, 'agency_id'));

        // a shipping agency that bought coins (a claimed coin_logs row): credited by the money engine (the one writer of agencies.coins, #1293),
        // inside the claim's transaction (coin_logs locked first, then the agencies row; a live type=2 row or nothing). A whole number of coins
        // only (a negative or fractional figure is refused with an exception: the claim rolls back and the log stays open); zero/NULL credits nothing and
        // claims like a user's; a row that is not a live shipping agency answers false and the log stays open. An overflow past MAX_COINS is refused loudly.
        CoinLogOwners::register(ShippingAgency::class, 'agencies', function (ShippingAgency $owner, CoinLog $log) {
            $coins = $log->obtained_coins ?? 0;
            if (! is_numeric($coins) || (float) $coins !== floor((float) $coins) || (float) $coins < 0) {
                throw new \RuntimeException('A coin purchase must be a whole number of coins.');
            }
            // nothing bought (0 or NULL coins) and nothing paid (a grant): the claim goes through with nothing to credit, exactly as for a user
            // (CoinHelper skips the credit when obtained_coins is not > 0 and still marks the log claimed)
            if ((int) $coins === 0) {
                // ... unless the buyer PAID: money taken with no coins is a defect to look at, not to close. The log stays open, loudly.
                if ((float) ($log->paid_usd ?? 0) > 0) {
                    \Illuminate\Support\Facades\Log::critical('A shipping agency purchase was paid but has no coins to credit; the coin log stays open.', ['coin_log_id' => $log->getKey(), 'agency_id' => $owner->getKey(), 'paid_usd' => $log->paid_usd]);

                    return false;
                }

                return $owner;
            }

            try {
                app(\Modules\PaymentGateways\Services\ShippingAgencyCoinsEngine::class)->creditShippingAgencyCoinsInTransaction((int) $owner->getKey(), (int) $coins);
            } catch (\Modules\PaymentGateways\Exceptions\CoinsRowNotFoundException) {
                return false;
            }

            return $owner->refresh();
        });

        // the agency target's period: anything that is not one of the four windows is stored as monthly (the settings form)
        SettingsNormalizers::register(
            AgencyTargetPeriod::SETTING_KEY,
            'agencies',
            fn ($value) => TargetPeriod::normalize($value, TargetPeriod::MONTHLY)
        );

        // the agencies a page of charge rows names, read once per page (ChargeActors)
        ChargeActors::agencyReader(fn (array $ids) => Agency::whereIn('id', $ids)->get()->keyBy('id'));
    }
}
