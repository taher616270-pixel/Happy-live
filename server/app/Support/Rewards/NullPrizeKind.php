<?php

declare(strict_types=1);

namespace App\Support\Rewards;

use App\Contracts\PrizeKind;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Log;
use LogicException;

/** No feature serves this prize kind on this server: no item exists and nothing is granted. */
final class NullPrizeKind implements PrizeKind
{
    public function __construct(private readonly string $kind)
    {
    }

    public function installed(): bool
    {
        return false;
    }

    public function all(): array
    {
        return [];
    }

    public function find(int $id): ?array
    {
        return null;
    }

    public function model(): Model
    {
        throw new LogicException("No feature serves the '{$this->kind}' prize kind on this server: no screen of its items can be built.");
    }

    public function byIds(array $ids): array
    {
        return [];
    }

    public function idsByLevel(): array
    {
        return [];
    }

    public function findModel(int $id): ?Model
    {
        return null;
    }

    public function modelClass(): string
    {
        return '';
    }

    /** a relation that never matches (on a table every server has), so `with('item')` and `$row->item` work and answer null */
    public function relation(Model $owner, string $column = 'target'): HasOne
    {
        return $owner->hasOne(User::class, 'id', $column)->whereRaw('0 = 1');
    }

    public function tier(int $id): ?object
    {
        return null;
    }

    public function picker(): string
    {
        return '';
    }

    public function grant(User $user, object $item, $expire, $sender = null, $receiveType = '', $isUsed = null, $sendNotification = 1, $message = null, $img = null): bool
    {
        Log::error("PrizeKind: nothing serves '{$this->kind}', the prize was not given", ['user_id' => $user->id, 'item_id' => $item->id ?? null, 'receive_type' => $receiveType]);

        return false;
    }

    public function revoke(User $user, $id, $receiveType)
    {
        Log::error("PrizeKind: nothing serves '{$this->kind}', the prize was not taken back", ['user_id' => $user->id, 'item_id' => $id, 'receive_type' => $receiveType]);

        return null;
    }
}
