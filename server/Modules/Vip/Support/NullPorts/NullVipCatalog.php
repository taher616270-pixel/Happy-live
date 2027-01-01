<?php

declare(strict_types=1);

namespace Modules\Vip\Support\NullPorts;

use Modules\Vip\Contracts\VipCatalog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

/** No VIP feature on this server: no tier exists. */
final class NullVipCatalog implements VipCatalog
{
    public function installed(): bool { return false; }
    public function all(): array { return []; }
    public function find(int $id): ?array { return null; }
    public function model(): Model
    {
        throw new LogicException('There is no VIP feature on this server: no screen of the tiers can be built.');
    }
    public function byIds(array $ids): array { return []; }
    public function idsByLevel(): array { return []; }

    public function findModel(int $id): ?Model { return null; }

    public function modelClass(): string { return ''; }

    public function tier(int $id): ?object { return null; }

    /** a relation that never matches (on a table every server has), so `with('vip')` and `$row->vip` work and answer null */
    public function relation(Model $owner, string $column = 'target'): HasOne
    {
        return $owner->hasOne(User::class, 'id', $column)->whereRaw('0 = 1');
    }
}
