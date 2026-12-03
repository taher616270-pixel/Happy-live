<?php

namespace Modules\PaymentGateways\Services;

use App\Contracts\DisplayId;
use App\Models\User;
use App\Support\Avatar;
use Illuminate\Support\Facades\DB;

/**
 * One ID field on the transfer screen (owner 2026-11-18): what was typed is a person's UID, or a charging agency's number. The answer says which and gives only
 * the name, the picture and the kind (and the reference the transfer sends): no balance, no phone, no mail. A person is found by his UID or his special id, worn or changed away from and still held (never by the
 * internal id, which would answer for somebody else's number); an agency by its number. The typer's own UID is `self`. When it matches both a person and an agency
 * both are returned and the app lets the agent choose. The caller treats this as a lookup, never as a permission: every transfer endpoint judges again.
 */
class AgencyResolveService
{
    public const MAX_LENGTH = 20;

    /** @return list<array{kind: string, name: string, image: string, ref: string, frozen?: bool}> */
    public function resolve(User $agent, string $typed): array
    {
        $typed = trim($typed);
        if ($typed === '' || strlen($typed) > self::MAX_LENGTH || preg_match('/\A[A-Za-z0-9]+\z/', $typed) !== 1) {
            return [];
        }

        $matches = [];

        // the number a person is found by (his UID, the special id he wears, or one he changed away from while he still holds it) is the one scope searchByUid
        // answers for. It also answers by the internal id when nobody has that number as a UID, which would charge somebody else, so only a UID match or the
        // DisplayId port's answer is kept. Two people (a special id of one equal to a UID of the other) are both returned and the agent chooses.
        $special = app(DisplayId::class)->resolveSearch($typed);
        $users = User::query()->searchByUid($typed)->limit(2)->get()
            ->filter(fn (User $u): bool => strcasecmp((string) $u->uid, $typed) === 0 || ($special !== null && (int) $u->id === (int) $special));
        foreach ($users as $user) {
            $matches[] = [
                'kind' => (int) $user->id === (int) $agent->id ? 'self' : 'user',
                'name' => (string) ($user->name ?? ''),
                'image' => (string) (Avatar::of($user) ?? ''),
                'ref' => (string) $user->id,
                'uid' => (string) $user->uid,
            ];
        }

        if (ctype_digit($typed) && strlen($typed) <= 18) {
            $agency = DB::table('agencies')
                ->where('id', (int) $typed)
                ->where('type', 2)
                ->where('status', 1)
                ->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('app_owner_id')->orWhere('app_owner_id', '<>', $agent->id))
                ->first(['id', 'name', 'img', 'is_frozen']);
            if ($agency !== null) {
                $matches[] = [
                    'kind' => 'agency',
                    'name' => (string) ($agency->name ?? ''),
                    'image' => (string) ($agency->img ?? ''),
                    'ref' => (string) $agency->id,
                    'frozen' => (int) $agency->is_frozen === 1,
                ];
            }
        }

        return $matches;
    }
}
