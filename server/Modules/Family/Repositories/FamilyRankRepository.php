<?php

namespace Modules\Family\Repositories;

use App\Domain\Repositories\AbstractRepository;
use Illuminate\Database\Eloquent\Model;
use App\Models\User;
use App\Support\KnownRelations;
use Modules\Family\Entities\FamilyRank;

class FamilyRankRepository extends AbstractRepository
{

    /**
     * @param Model $model
     */
    public function __construct()
    {
        parent::__construct(new FamilyRank());
    }

    public function ranking(array $condition = [], array $whereBetween = [], int $limit = 3, $paginate = null)
    {
        $builder = $this->model->query()->selectRaw('sum(coins) as coins,family_id')
            ->groupBy('family_id')->whereHas('family')
            ->with(['family' => fn($q) => $q->with(['owner' => fn($q) => $q->with(KnownRelations::of(User::class, ['country']))])])
            ->where($condition);

        foreach ($whereBetween as $key => $value) {
            $builder->whereBetween($key, $value);
        }
        if ($paginate) {
            $data =  $builder->orderByDesc("coins")->paginate($paginate);
        } else {
            // Each row carries an explicit rank, so the order is stated here too.
            $data = $builder
                ->orderByDesc('coins')
                ->take($limit)
                ->get();
        }

        return $data;
    }
}
