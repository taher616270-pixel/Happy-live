<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use Modules\Vip\Contracts\VipCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Vip\Entities\OVip;

/** The VIP tiers (OVip rows) behind the base's VipCatalog port. Holds nothing between calls: it lives across requests. */
final class EloquentVipCatalog implements VipCatalog
{
    public function installed(): bool
    {
        return true;
    }

    public function all(): array
    {
        return OVip::query()->orderBy('level')->orderBy('id')->get(['id', 'name', 'level'])->map(fn ($v) => $this->row($v))->all();
    }

    public function find(int $id): ?array
    {
        $v = OVip::query()->whereKey($id)->first(['id', 'name', 'level']);

        return $v ? $this->row($v) : null;
    }

    public function model(): Model
    {
        return new OVip();
    }

    public function byIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn (int $i) => $i > 0)));
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (OVip::query()->whereIn('id', $ids)->get(['id', 'name', 'level']) as $v) {
            $out[(int) $v->id] = $this->row($v);
        }

        return $out;
    }

    public function idsByLevel(): array
    {
        $out = [];
        foreach (OVip::query()->get(['id', 'level']) as $v) {
            $out[(int) $v->id] = (int) $v->level;
        }

        return $out;
    }

    public function findModel(int $id): ?Model
    {
        return OVip::query()->find($id);
    }

    public function modelClass(): string
    {
        return OVip::class;
    }

    public function relation(Model $owner, string $column = 'target'): HasOne
    {
        return $owner->hasOne(OVip::class, 'id', $column);
    }

    public function tier(int $id): ?object
    {
        return OVip::find($id);
    }

    /** @return array{id:int,name:string,level:int} */
    private function row(OVip $v): array
    {
        return ['id' => (int) $v->id, 'name' => (string) $v->name, 'level' => (int) $v->level];
    }
}
