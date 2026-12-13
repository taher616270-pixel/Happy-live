<?php

namespace Modules\AgencyApp\Enum;

enum UserDiamondLogType: string
{

    
    case GIFT_ROOM_AUDIO = 'gift_room_audio';
    case GIFT_ROOM_LIVE = 'gift_room_live';
    case EXCHANGE = 'exchanges_diamonds';
    case MOMENT = 'moment';
    case REEL = 'reel';

    /**
     * A balance correction entered by an operator on admin/users-settings.
     *
     * Every other case here is the user's own activity, which is why the
     * ledger had no row for the one movement the user cannot explain: an
     * admin correction landed in `admin_operation_log` and nowhere the
     * account's own history can see.
     *
     * `get_by_id` stays null for these rows on purpose. The other cases put a
     * `users.id` there; the party behind a correction is an `admin_users` row,
     * and writing that id into a column every other writer fills from a
     * different table would be a silent cross-table reference. Who made the
     * correction remains in `admin_operation_log`, correlated by user and
     * timestamp; what this case adds is that the movement exists in the
     * ledger at all, with its size and the balance it landed on.
     */
    case ADMIN_ADJUSTMENT = 'admin_adjustment';


    public function meta(): array
    {
        return match ($this) {

            self::ADMIN_ADJUSTMENT => [
                'sub_type' => 'admin_operation_log',
                'item_name' => 'admin_adjustment',
            ],

            self::EXCHANGE => [
                'sub_type' => 'users',
                'item_name' => 'exchanges_diamonds',

            ],


            self::GIFT_ROOM_AUDIO => [
                'sub_type' => 'gift_logs',
                'item_name' => 'gift',

            ],

            self::GIFT_ROOM_LIVE => [
                'sub_type' => 'gift_logs',
                'item_name' => 'gift',

            ],

            self::MOMENT => [
                'sub_type' => 'moment',
                'item_name' => 'moment',
            ],

            self::REEL => [
                'sub_type' => 'real',
                'item_name' => 'real',
            ],
        };
    }
}
