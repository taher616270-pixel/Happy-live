<?php

namespace Modules\VoiceRooms\Domain\Repositories;

use Modules\RoomTarget\Entities\RoomTargetEarning;
use App\Domain\Repositories\AbstractRepository;



class RoomEarningsRepository extends AbstractRepository
{

    /**
     * @param Model $model
     */
    public function __construct()
    {
        if (self::present()) {
            parent::__construct(new RoomTargetEarning());
        }
    }

    /** The room-target add-on keeps the earnings: without it (not installed) there are none, and nothing here may ask for its class. */
    public static function present(): bool
    {
        return class_exists(RoomTargetEarning::class)
            && \Nwidart\Modules\Facades\Module::has('RoomTarget') && \Nwidart\Modules\Facades\Module::isEnabled('RoomTarget');
    }


    public function searchRoomSalary($RoomId)
    {
        if (! self::present()) {
            return null;
        }

        return $this->model->query()->where('room_id', $RoomId)->where('is_paid', 0)->orderByDesc('id')->first();
    }


    public function incrementCutAmount($RoomId, $amount)
    {
        $roomSalary = $this->searchRoomSalary($RoomId);
        if( $roomSalary) $roomSalary->increment('cut_amount', $amount);
        return true;
    }

    /**
     * MEDIUM-3 fix: atomic cut against a room's salary. Must run
     * inside a DB::transaction. Locks every unpaid room-salary row (stable id
     * order), re-checks the spendable total under the lock, then cuts. The blind
     * increment had no lock/re-check, so concurrent charges double-spent the same
     * room salary. Column here is `salary` (not `earning_usd`).
     */
    public function lockAndIncrementCutAmount($RoomId, $amount)
    {
        if (! self::present()) {
            throw new \Exception('Low Balance');
        }

        $rows = $this->model->query()
            ->where('room_id', $RoomId)
            ->where('is_paid', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($rows->isEmpty()) {
            throw new \Exception('Low Balance');
        }

        $available = $rows->sum(fn ($row) => $row->earning_usd - $row->cut_amount);
        if ($available < $amount) {
            throw new \Exception('Low Balance');
        }

        $rows->last()->increment('cut_amount', $amount);

        return true;
    }
}
