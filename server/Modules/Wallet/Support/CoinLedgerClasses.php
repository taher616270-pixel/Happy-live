<?php

namespace Modules\Wallet\Support;

use App\Admin\Support\PanelSlots;
use Modules\Wallet\Enum\CoinLogType;
use Modules\Wallet\Enum\UserCoinLogType;

/**
 * What each ledger type is in the coin economy: its class (closed list) and its counterparty, by direction.
 * The table is the wallet's and fixed: no type is classified by a silent default; a class declared in a feature's own slot wins over its row. A registered reason of a feature whose type is
 * not here brings its own `class` / `counterparty` in its slot (PanelSlots::register('wallet.credit_reason' | 'wallet.charge_reason',
 * ..., ['type' => ..., 'class' => 'mint_free', 'counterparty' => 'mint:reward'])); a type with neither is `unclassified` (a ratchet
 * test counts them; L2 turns it into a refusal at boot). A direction the table has no entry for is `unclassified` too, never guessed.
 */
final class CoinLedgerClasses
{
    public const MINT_PAID = 'mint_paid';
    public const MINT_FREE = 'mint_free';
    public const MINT_EXCHANGE = 'mint_exchange';
    public const MINT_DOLLAR = 'mint_dollar';
    public const TRANSFER = 'transfer';
    public const BURN_FINAL = 'burn_final';
    public const BURN_CLAIM = 'burn_claim';
    public const BURN_PARTNER = 'burn_partner';
    public const BURN_FORFEIT = 'burn_forfeit';
    public const BURN_ADJUST = 'burn_adjust';
    public const UNCLASSIFIED = 'unclassified';

    /** the dollar classes (unit usd): the withdrawal add-on writes them through WithdrawalLedger */
    public const WITHDRAW_PAID = 'withdraw_paid';
    public const WITHDRAW_FEE = 'withdraw_fee';
    public const AGENCY_COIN_WITHDRAW = 'agency_coin_withdraw';
    /** dollars of a wallet converted into coins (UsdToCoinLedger): a liability moves from dollars to coins, only the conversion fee is realized */
    public const USD_TO_COIN = 'usd_to_coin';

    public const COIN_CLASSES = [
        self::MINT_PAID, self::MINT_FREE, self::MINT_EXCHANGE, self::MINT_DOLLAR, self::TRANSFER,
        self::BURN_FINAL, self::BURN_CLAIM, self::BURN_PARTNER, self::BURN_FORFEIT, self::BURN_ADJUST,
    ];

    /** what the ledger may hold: the closed list plus the one marked gap */
    public const USD_CLASSES = [self::WITHDRAW_PAID, self::WITHDRAW_FEE, self::AGENCY_COIN_WITHDRAW, self::USD_TO_COIN];

    public const ALLOWED = [...self::COIN_CLASSES, self::UNCLASSIFIED];

    /**
     * type value => [feature, credit [class, counterparty] | null, debit [class, counterparty] | null]
     *
     * @return array<string, array{0: string, 1: ?array{0: string, 1: string}, 2: ?array{0: string, 1: string}}>
     */
    public static function table(): array
    {
        $reward = ['wallet', [self::MINT_FREE, 'mint:reward'], [self::BURN_ADJUST, 'burn:adjust']];
        $spend = fn (string $feature) => [$feature, [self::BURN_ADJUST, "feature:{$feature}"], [self::BURN_FINAL, "feature:{$feature}"]];
        $sale = ['wallet', [self::MINT_PAID, 'mint:sale'], null];

        return [
            'admin_charge' => $sale, 'region_charge' => $sale, 'bd_charge' => $sale, 'google_pay' => $sale, 'payment' => $sale,
            'app_charge' => ['wallet', [self::TRANSFER, 'user:sender'], null],
            'transfer_out' => ['wallet', null, [self::TRANSFER, 'user:receiver']],
            // a Google Play license-test purchase: Google took no money, so it is a free mint, never a sale (the app's earnings page sums MINT_PAID)
            'test_purchase' => ['wallet', [self::MINT_FREE, 'mint:test'], null],
            'exchange' => ['wallet', [self::MINT_EXCHANGE, 'burn:diamonds'], null],
            'remaining_diamonds' => ['wallet', [self::MINT_EXCHANGE, 'burn:diamonds'], null],
            'vip' => $spend('vip'), 'packs' => $spend('mall'), 'special_id_purchase' => $spend('special_id'),
            'background_images' => $spend('mall'), 'private_comment' => $spend('private_comment'), 'comment' => $spend('gifts'),
            'family' => $spend('family'),
            'cp' => ['cp', null, [self::BURN_FINAL, 'feature:cp']],
            'cps' => ['cp', null, [self::BURN_FINAL, 'feature:cp']],
            'gifts' => ['gifts', [self::BURN_ADJUST, 'feature:gifts'], [self::BURN_CLAIM, 'feature:gifts']],
            'lucky_gift' => ['lucky_gifts', [self::BURN_PARTNER, 'feature:lucky_gifts'], [self::BURN_PARTNER, 'feature:lucky_gifts']],
            'cashback' => ['lucky_gifts', [self::BURN_PARTNER, 'feature:lucky_gifts'], [self::BURN_PARTNER, 'feature:lucky_gifts']],
            'lucky_box' => ['lucky_box', [self::TRANSFER, 'user:sender'], [self::TRANSFER, 'user:receiver']],
            'coin_game' => ['games', [self::TRANSFER, 'feature:games'], [self::BURN_PARTNER, 'feature:games']],
            'daily_gift' => $reward, 'weekly_star' => $reward, 'weekly_cp' => $reward, 'charge_event' => $reward, 'milestone' => $reward,
            'host_level' => $reward, 'gift-ranking' => $reward, 'level_interval' => $reward, 'country_reward' => $reward,
            'region_manager_reward' => $reward, 'invitation_code' => $reward, 'invitation_charge_earnings' => $reward,
            'admin_reward' => $reward,
            'return_charge' => ['wallet', null, null],
            'admin_adjustment' => ['wallet', [self::MINT_FREE, 'mint:adjust'], [self::BURN_ADJUST, 'burn:adjust']],
        ];
    }

    /** @return array{feature: string, class: string, counterparty: string} */
    public static function classify(CoinLogType $type, int $signedAmount, ?string $itemName = null): array
    {
        $value = $type->typeValue();
        // CP credits two things under one type: the reward of a relation level (CpService::assignCoins, item name 'cps': a free mint)
        // and the refund of a request the sender paid for (CpserviceCo, no item name: the reversal of a spend)
        if ($value === 'cp' && $signedAmount > 0) {
            return $itemName === 'cps'
                ? ['feature' => 'cp', 'class' => self::MINT_FREE, 'counterparty' => 'mint:reward']
                : ['feature' => 'cp', 'class' => self::BURN_ADJUST, 'counterparty' => 'feature:cp'];
        }
        // the feature's own declaration wins: a class and counterparty in the slot of its reason (the place of its direction: a credit reason classifies credits, a charge reason charges) beat any row of this table
        $place = $signedAmount >= 0 ? CoinCreditReasons::PLACE : CoinChargeReasons::PLACE;
        foreach (PanelSlots::all($place) as $slot) {
            if (($slot['type'] ?? null) === $value && in_array($slot['class'] ?? null, self::COIN_CLASSES, true)) {
                $counterparty = is_string($slot['counterparty'] ?? null) ? $slot['counterparty'] : 'feature:' . $value;

                return ['feature' => $value, 'class' => $slot['class'], 'counterparty' => $counterparty];
            }
        }

        $row = self::table()[$value] ?? null;
        if ($row !== null) {
            $side = $signedAmount >= 0 ? $row[1] : $row[2];
            if ($side !== null) {
                return ['feature' => $row[0], 'class' => $side[0], 'counterparty' => $side[1]];
            }

            return ['feature' => $row[0], 'class' => self::UNCLASSIFIED, 'counterparty' => 'feature:' . $row[0]];
        }

        return ['feature' => 'wallet', 'class' => self::UNCLASSIFIED, 'counterparty' => 'feature:wallet'];
    }

    /** @return list<string> the wallet's own types the table does not know (must be empty: a new case of the enum needs its row) */
    public static function ownTypesMissing(): array
    {
        return array_values(array_filter(
            array_map(fn (UserCoinLogType $c) => $c->value, UserCoinLogType::cases()),
            fn (string $v) => ! isset(self::table()[$v])
        ));
    }
}
