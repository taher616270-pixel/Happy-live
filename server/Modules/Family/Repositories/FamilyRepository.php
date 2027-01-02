<?php

namespace Modules\Family\Repositories;

use Modules\Family\Entities\Family;
use App\Domain\Repositories\AbstractRepository;
use App\Models\User;
use App\Support\KnownRelations;

class FamilyRepository extends AbstractRepository
{

    public function __construct()
    {
        $model = new Family;
        parent::__construct($model);

        if (!$this->model instanceof Family) return;
    }

    public function getWithSearch($search = null)
    {
        $conditions = [['status', 1]];
        if (!is_null($search))   $conditions[] =  ['name', 'like', "%$search%"];
        return $this->getPaginate(
            conditions: $conditions,
            with: [
                'members' => fn ($q) => $q->limit(10),
                'owner' => fn($q) => $q->with(KnownRelations::of(User::class, ['profile' => fn ($p) => $p->select('id', 'user_id', 'avatar'), 'country' => fn ($c) => $c->select('id', 'name', 'flag')])),
            ],
            withCount: ['members', 'usersRequests']
        );
    }

    public function findById($id)
    {
        return $this->model->query()
            ->with([
                'owner' => fn($q) => $q->with(KnownRelations::of(User::class, [
                    'profile' => fn ($p) => $p->select('id', 'user_id', 'avatar'),
                    'country' => fn ($c) => $c->select('id', 'name', 'flag'),
                ])),
                'allMembers.user',
            ])
            ->withCount(['members', 'allMembers'])
            ->find($id);
    }

    public function findByUserId($userId)
    {
      return  $this->model->query()->where('user_id', $userId)->first();
    }

    public function delete($family)
    {
        $family->delete();
        return true;
    }

    public function getPaginate(array $conditions = [], array $with = [], array $select = ['*'],array $orderBy = ['id' => 'desc'], array $withCount =[]): mixed
    {
        return $this->prepareQuery($conditions,$with,$select)->withCount($withCount)
            ->when(!empty($orderBy), function ($query) use ($orderBy) {
                foreach ($orderBy as $key=>$value) {
                    $query->orderBy($key,$value);
                }
            })->paginate(config('app.element_number_per_page'));
    }
}
