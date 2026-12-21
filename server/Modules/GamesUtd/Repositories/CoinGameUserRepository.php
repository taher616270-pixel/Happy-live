<?php

namespace Modules\GamesUtd\Repositories;

use App\Domain\Repositories\AbstractRepository;

use Modules\GamesUtd\Entities\CoinGameUser;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CoinGameUserRepository extends AbstractRepository
{


    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new CoinGameUser());
    }


    public function topThree()
    {
        // whereBetween uses the created_at index; whereDate would not.
        return $this->model->select(
            'user_id',
            DB::raw(" SUM(CASE WHEN type = 1 THEN coins ELSE 0 END) AS exp")
        )->groupBy('user_id')->with('user')->orderByRaw("exp desc")
            ->whereBetween('created_at', [Carbon::today()->startOfDay(), Carbon::today()->endOfDay()])
            ->limit(3)->get();
    }
}
