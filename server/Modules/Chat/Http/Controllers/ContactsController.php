<?php

namespace Modules\Chat\Http\Controllers;

use App\Helpers\Common;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactsController extends Controller
{
    private const MAX_PHONES = 2000;

    public function match(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phones'   => ['required', 'array', 'max:' . self::MAX_PHONES],
            'phones.*' => ['nullable', 'string', 'max:32'],
        ]);

        $callerId = (int) $request->user()->id;
        $matches = collect(\App\Support\Identity\IdentityMethods::lookup(array_values($data['phones'])))
            ->reject(fn ($m) => $m['user_id'] === $callerId);

        if ($matches->isEmpty()) {
            return Common::apiResponse(true, __('success'), [], 200);
        }

        $users = User::query()
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'avatar'))
            ->whereIn('users.id', $matches->pluck('user_id')->unique()->all())
            ->get(['users.id', 'users.uid', 'users.name'])
            ->keyBy('id');

        $result = $matches->map(function ($m) use ($users) {
            $u = $users->get($m['user_id']);

            return $u === null ? null : [
                'id'        => (int) $u->id,
                'uid'      => $u->uid,
                'name'      => $u->name,
                'avatar'    => \App\Support\UserPayload::value($u, 'avatar', $u, null),
                'phone_key' => $m['key'],
            ];
        })->filter()->values();

        return Common::apiResponse(true, __('success'), $result, 200);
    }
}
