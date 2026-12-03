<?php

namespace Tests\Support;

use App\Domain\Repositories\UserRepository;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\Request;

/** Runs the two UserService screens whose repositories are replaced by ones that only record the relations they were asked for. */
trait CapturesScreenRelations
{
    /** the relation NAMES of a with() array, plain or constrained, sorted */
    public function names(array $with): array
    {
        $names = array_map(fn ($k, $v) => is_string($k) ? $k : $v, array_keys($with), array_values($with));
        sort($names);

        return $names;
    }

    private function profileV2With(User $user): array
    {
        $repo = new class extends UserRepository {
            public array $seen = [];
            public ?User $user = null;

            public function __construct() {}

            public function findOrFail(int $id, array $relations = []): \Illuminate\Database\Eloquent\Model
            {
                $this->seen = $relations;

                return $this->user;
            }
        };
        $repo->user = $user;

        $service = app()->make(UserService::class, ['userRepository' => $repo]);
        $service->vTwoshowUser($user->id, $user, Request::create('/'), false);

        return $repo->seen;
    }
}
