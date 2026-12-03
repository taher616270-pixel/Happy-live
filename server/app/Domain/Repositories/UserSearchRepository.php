<?php

namespace App\Domain\Repositories;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The user pickers every portal shares (by name, uid or id). The pickers that serve one feature's own accounts live in that feature.
 */
class UserSearchRepository
{
public function search($key, $perPage, $currentPage)
    {
        return User::query()
            ->where(function ($query) use ($key) {
                \App\Support\UserNameSearch::matches($query, $key, 'and');
                $query
                    ->orWhere('users.uid', 'like', \App\Support\IdSearch::contains($key))
                    ->orWhere('users.id', 'like', \App\Support\IdSearch::contains($key))->orWhereIn('users.id', \App\Support\Identity\IdentityMethods::resolve((string) $key))
                    ->orWhereIn('users.id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $key));
            })
            // the filters a feature adds to the picker (it reads its own request parameters); nothing registered = the list is whole
            ->tap(fn ($query) => \App\Support\UserExtensions::applyScope($query, 'searchFilters'))
            ->select([
                'users.id',
                DB::raw('concat(users.name, " - ", '.\App\Support\Identity\UserNumber::column().') as name'),
            ])
            ->orderBy('users.id')
            ->paginate($perPage, ['*'], 'page', $currentPage);
    }

public function searchWithPage($key, $page, $perPage)
    {
        return User::selectRaw('concat(name, " - ", '.\App\Support\Identity\UserNumber::column().') as name, id')
            ->where(\App\Support\UserNameSearch::COLUMN, 'like', \App\Support\UserNameSearch::like(\App\Support\UserNameSearch::typed($key)))
            ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', \App\Support\IdSearch::contains($key))
            ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))->orWhereIn('id', \App\Support\Identity\IdentityMethods::resolve((string) $key))
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

public function searchWithPageNew($key, $page, $perPage)
    {

        return User::select('id', \App\Support\Identity\UserNumber::selectColumn(), 'name')
            ->where(\App\Support\UserNameSearch::COLUMN, 'like', \App\Support\UserNameSearch::like(\App\Support\UserNameSearch::typed($key)))
            ->orWhere(\App\Support\Identity\UserNumber::column(), 'like', \App\Support\IdSearch::contains($key))
            ->orWhere('id', 'like', \App\Support\IdSearch::contains($key))->orWhereIn('id', \App\Support\Identity\IdentityMethods::resolve((string) $key))
            ->orderBy('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }
}
