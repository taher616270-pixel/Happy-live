<?php

namespace Modules\Wallet\Enum;

enum UserCoinLogType: string implements CoinLogType
{
    case ADMIN_CHARGES = 'admin_charge';
    case REGION_CHARGES = 'region_charge'; // data migrated 2026_08_18_150000
    case BD_CHARGES = 'bd_charge';
    case APP_CHARGE = 'app_charge';
    case SPECIAL_MESSAGE = 'comment';
    case GOOGLE_PAY = 'google_pay';
    case PAYMENT = 'payment';
    case CP = 'cp';
    case CPS = 'cps';
    case EXCHANGE = 'exchange';
    case FAMILY = 'family';
    case BACKGROUND_IMAGES = 'background_images';
    case DAILY_GIFT = 'daily_gift';
    case WEEKLY_STAR = 'weekly_star';
    case WEEKLY_CP = 'weekly_cp';
    case CHARGE_EVENT = 'charge_event';
    case LUCK_BOX = 'lucky_box';
    case COIN_GAME = 'coin_game';
    case LUCKY_GIFT = 'lucky_gift';
    case CASHBACK = 'cashback';
    case VIP = 'vip';
    case PACK = 'packs';
    case GIFT = 'gifts';
    case RETURN_CHAGE = 'return_charge';
    case INVITATION_CODE = 'invitation_code';
    case INVITATION_CHARGE_EARNINGS = 'invitation_charge_earnings';
    case COUNTRY_REWARD = 'country_reward'; // data migrated 2026_08_18_150000
    case REGION_MANAGER_REWARD = 'region_manager_reward';
    case ADMIN_REWARD = 'admin_reward';
    case REMAINING_DIAMONDS = 'remaining_diamonds';
    case MILESTONE = 'milestone';
    case HOST_LEVEL = 'host_level';
    case GIFT_RANKING = 'gift-ranking';
    case LEVEL_INTERVAL = 'level_interval';
    case SPECIAL_ID_PURCHASE = 'special_id_purchase';

    /**
     * A balance correction entered by an operator on admin/users-settings.
     * Mirrors UserDiamondLogType::ADMIN_ADJUSTMENT for the same reason: every
     * other case here is the user's own activity, which is why `coin_balance`'s ledger
     * had no row for the one movement the user cannot explain - an admin
     * correction landed only in `admin_operation_log` and nowhere the
     * account's own coin history can see
     */
    case ADMIN_ADJUSTMENT = 'admin_adjustment';

    /**
     * A private comment charge: the ledger type records why the balance moved
     */
    case PRIVATE_COMMENT = 'private_comment';

    /**
     * Coins that LEAVE a user's balance to another user's, written as a NEGATIVE amount: an agent's send-money
     * (ChargeRepoService::sendMoney) cuts users.coin_balance and writes this line. The receiving side is
     * APP_CHARGE, so the two lines of one transfer sum to zero. Its own sub_type keeps it out of every report that
     * sums 'charges'.
     */
    case TRANSFER_OUT = 'transfer_out';

    /**
     * Coins of a Google Play license-test purchase (Google takes no money), delivered only while the admin allows test purchases on the
     * Google Pay form, so a customer can try the link. Not a recharge (no rechargeSource: no CoinsRecharged, so no recharge medal, charge
     * event, charge level or commission counts it), a free mint in the ledger (never a sale), and its own sub_type keeps it out of every
     * report that sums 'charges'. No feature may credit it (CoinCreditReasons::creditable).
     */
    case TEST_PURCHASE = 'test_purchase';

    /**
     * Where a recharge of this type came from, for the CoinsRecharged event; null when the type is not a recharge.
     * RETURN_CHAGE is not one: the owner decided there is no chargeback, and nothing writes it.
     */
    public function typeValue(): string
    {
        return $this->value;
    }

    public function rechargeSource(): ?string
    {
        return match ($this) {
            self::GOOGLE_PAY, self::PAYMENT => 'gateway',
            self::APP_CHARGE => 'agent',
            self::ADMIN_CHARGES => 'admin',
            self::BD_CHARGES => 'bd',
            self::REGION_CHARGES => 'region',
            default => null,
        };
    }

    public function meta(): array
    {
        return match ($this) {
            self::ADMIN_CHARGES => [
                'sub_type' => 'charges',
                'item_name' => 'admin',
                'queue_job' => null,
            ],
            self::BD_CHARGES => [
                'sub_type' => 'charges',
                'item_name' => 'BD',
                'queue_job' => null,
            ],
            self::APP_CHARGE => [
                'sub_type' => 'charges',
                'item_name' => 'app_charges',
                'queue_job' => null,
            ],

            self::SPECIAL_MESSAGE => [
                'sub_type' => 'special_messages',
                'item_name' => 'Special Message',
                'queue_job' => null,
            ],
            self::COUNTRY_REWARD => [
                'sub_type' => 'country_reward',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],
            self::REGION_MANAGER_REWARD => [
                'sub_type' => 'region_manager_reward',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],
            self::ADMIN_REWARD => [
                'sub_type' => 'admin_reward',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],
            self::GOOGLE_PAY => [
                'sub_type' => 'charges',
                'item_name' => 'google_pay',
                'queue_job' => null,
            ],
            self::PAYMENT => [
                'sub_type' => 'charges',
                'item_name' => 'payment',
                'queue_job' => null,
            ],
            self::CP => [
                'sub_type' => 'cps',
                'item_name' => 'cp',
                'queue_job' => null,
            ],
            self::CPS => [
                'sub_type' => 'cps',
                'item_name' => 'cps',
                'queue_job' => null,
            ],
            self::EXCHANGE => [
                'sub_type' => 'users',
                'item_name' => 'exchanges_diamonds',
                'queue_job' => null,
            ],
            self::FAMILY => [
                'sub_type' => 'families',
                'item_name' => 'create_family',
                'queue_job' => null,
            ],
            self::BACKGROUND_IMAGES => [
                'sub_type' => 'request_background_images',
                'item_name' => 'background',
                'queue_job' => null,
            ],
            self::DAILY_GIFT => [
                'sub_type' => 'daily_gifts',
                'item_name' => 'daily_gift',
                'queue_job' => null,
            ],
            self::WEEKLY_STAR => [
                'sub_type' => 'weekly_stars',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],
            self::WEEKLY_CP => [
                'sub_type' => 'weekly_cps',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],
            self::CHARGE_EVENT => [
                'sub_type' => 'charge_events',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],

            self::HOST_LEVEL => [
                'sub_type' => 'host_levels',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],

            self::SPECIAL_ID_PURCHASE => [
                'sub_type' => 'special_id_purchase',
                'item_name' => 'special_id',
                'queue_job' => null,
            ],

            self::LEVEL_INTERVAL => [
                'sub_type' => 'level_interval',
                'item_name' => 'rewards',
                'queue_job' => null,
            ],
            self::LUCK_BOX => [
                'sub_type' => 'lucky_boxs',
                'item_name' => 'lucky_box',
                'queue_job' => null,
            ],

            self::COIN_GAME => [
                'sub_type' => 'coin_game_users',
                'item_name' => 'coin_game',
                'queue_job' => \Modules\Wallet\Jobs\LogUserCumulativeCoinProfit::class,
            ],
            self::LUCKY_GIFT => [
                'sub_type' => 'gifts',
                'item_name' => 'lucky_gift',
                'queue_job' => \Modules\Wallet\Jobs\LogUserCumulativeCoinProfit::class,
            ],
            self::CASHBACK => [
                'sub_type' => 'lucky_gifts',
                'item_name' => 'cashback',
                'queue_job' => \Modules\Wallet\Jobs\LogUserCoinProfit::class,
            ],
            self::VIP => [
                'sub_type' => 'o_vips',
                'item_name' => 'vip',
                'queue_job' => null,
            ],
            self::PACK => [
                'sub_type' => 'packs',
                'item_name' => 'pack',
                'queue_job' => null,
            ],
            self::GIFT => [
                'sub_type' => 'gift_logs',
                'item_name' => 'gift',
                'queue_job' => \Modules\Wallet\Jobs\LogUserCoinProfit::class,
            ],
            self::RETURN_CHAGE => [
                'sub_type' => 'return_charges',
                'item_name' => 'return_charges',
                'queue_job' => null,
            ],
            self::INVITATION_CODE => [
                'sub_type' => 'invitation_code',
                'item_name' => 'invitation_code',
                'queue_job' => null,
            ],
            self::INVITATION_CHARGE_EARNINGS => [
                'sub_type' => 'invitation_charge_earnings',
                'item_name' => 'invitation_charge_earnings',
                'queue_job' => null,
            ],
            self::MILESTONE => [
                'sub_type' => 'milestones',
                'item_name' => 'milestone',
                'queue_job' => null,
            ],

            self::REMAINING_DIAMONDS => [
                'sub_type' => 'remaining_diamonds',
                'item_name' => 'remaining_diamonds',
                'queue_job' => null,
            ],
            self::GIFT_RANKING => [
                'sub_type' => 'gift-ranking',
                'item_name' => 'gift-ranking',
                'queue_job' => null,
            ],
            self::ADMIN_ADJUSTMENT => [
                'sub_type' => 'admin_operation_log',
                'item_name' => 'admin_adjustment',
                'queue_job' => null,
            ],
            self::PRIVATE_COMMENT => [
                'sub_type' => 'private_comment',
                'item_name' => 'private_comment',
                'queue_job' => null,
            ],
            self::TRANSFER_OUT => [
                'sub_type' => 'transfers',
                'item_name' => 'transfer_out',
                'queue_job' => null,
            ],
            self::TEST_PURCHASE => [
                'sub_type' => 'test_purchase',
                'item_name' => 'google_play_test',
                'queue_job' => null,
            ],
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::ADMIN_CHARGES               => __('coin_log_type_admin_charge'),
            self::REGION_CHARGES              => __('coin_log_type_region_charge'),
            self::BD_CHARGES                  => __('coin_log_type_bd_charge'),
            self::APP_CHARGE                  => __('coin_log_type_app_charge'),
            self::SPECIAL_MESSAGE                => __('coin_log_type_comment'),
            self::GOOGLE_PAY                  => __('coin_log_type_google_pay'),
            self::PAYMENT                     => __('coin_log_type_payment'),
            self::CP                          => 'CP',
            self::CPS                         => 'CPs',
            self::EXCHANGE                    => __('coin_log_type_exchange'),
            self::FAMILY                      => __('coin_log_type_family'),
            self::BACKGROUND_IMAGES           => __('coin_log_type_background_images'),
            self::DAILY_GIFT                  => __('coin_log_type_daily_gift'),
            self::WEEKLY_STAR                 => __('coin_log_type_weekly_star'),
            self::WEEKLY_CP                   => __('coin_log_type_weekly_cp'),
            self::CHARGE_EVENT                => __('coin_log_type_charge_event'),
            self::LUCK_BOX                    => __('coin_log_type_lucky_box'),
            self::COIN_GAME                   => __('coin_log_type_coin_game'),
            self::LUCKY_GIFT                  => __('coin_log_type_lucky_gift'),
            self::CASHBACK                    => __('coin_log_type_cashback'),
            self::VIP                         => 'VIP',
            self::PACK                        => __('coin_log_type_packs'),
            self::GIFT                        => __('coin_log_type_gifts'),
            self::RETURN_CHAGE                => __('coin_log_type_return_charge'),
            self::INVITATION_CODE             => __('coin_log_type_invitation_code'),
            self::INVITATION_CHARGE_EARNINGS  => __('coin_log_type_invitation_charge_earnings'),
            self::COUNTRY_REWARD              => __('coin_log_type_country_reward'),
            self::REGION_MANAGER_REWARD       => __('coin_log_type_region_manager_reward'),
            self::ADMIN_REWARD                => __('coin_log_type_admin_reward'),
            self::REMAINING_DIAMONDS          => __('coin_log_type_remaining_diamonds'),
            self::MILESTONE                   => __('coin_log_type_milestone'),
            self::HOST_LEVEL                  => __('coin_log_type_host_level'),
            self::GIFT_RANKING                => __('coin_log_type_gift_ranking'),
            self::LEVEL_INTERVAL              => __('coin_log_type_level_interval'),
            self::SPECIAL_ID_PURCHASE         => __('coin_log_type_special_id_purchase'),
            self::ADMIN_ADJUSTMENT            => __('coin_log_type_admin_adjustment'),
            self::PRIVATE_COMMENT             => __('coin_log_type_private_comment'),
            self::TRANSFER_OUT                => __('coin_log_type_transfer_out'),
            self::TEST_PURCHASE               => __('coin_log_type_test_purchase'),
        };
    }
}
