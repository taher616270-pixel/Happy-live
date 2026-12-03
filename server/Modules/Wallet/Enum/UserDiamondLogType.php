<?php

namespace Modules\Wallet\Enum;

/** The movements of the user diamond ledger (f_wallet__diamond_logs.type); gift_audio and gift_live are the two gift surfaces that carry sound and picture. */
enum UserDiamondLogType: string
{
    case GIFT_AUDIO = 'gift_audio';
    case GIFT_LIVE = 'gift_live';
    case MOMENT = 'moment';
    case REEL = 'reel';
    case EXCHANGE = 'exchanges_diamonds';
    case ADMIN_ADJUSTMENT = 'admin_adjustment';
    /** the balance of a deleted account, given up after its restore period (AccountForfeit) */
    case FORFEIT = 'forfeit';
}
