<?php

declare(strict_types=1);

namespace Modules\Vip\Services;

use App\Contracts\PrizeKind;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Vip\Admin\Selectables\OVips;
use Modules\Vip\Contracts\VipCatalog;
use Modules\Vip\Support\VipGrant;

/** The VIP levels as a prize kind: the reward screens of the other features reach the catalogue and the grant through this, by the kind name 'vip'. */
final class VipPrizeKind implements PrizeKind
{
    public function __construct(private readonly VipCatalog $catalog, private readonly VipGrant $grants)
    {
    }

    public function installed(): bool
    {
        return $this->catalog->installed();
    }

    public function all(): array
    {
        return $this->catalog->all();
    }

    public function find(int $id): ?array
    {
        return $this->catalog->find($id);
    }

    public function model(): Model
    {
        return $this->catalog->model();
    }

    public function byIds(array $ids): array
    {
        return $this->catalog->byIds($ids);
    }

    public function idsByLevel(): array
    {
        return $this->catalog->idsByLevel();
    }

    public function findModel(int $id): ?Model
    {
        return $this->catalog->findModel($id);
    }

    public function modelClass(): string
    {
        return $this->catalog->modelClass();
    }

    public function relation(Model $owner, string $column = 'target'): HasOne
    {
        return $this->catalog->relation($owner, $column);
    }

    public function tier(int $id): ?object
    {
        return $this->catalog->tier($id);
    }

    public function picker(): string
    {
        return OVips::class;
    }

    public function grant(User $user, object $item, $expire, $sender = null, $receiveType = '', $isUsed = null, $sendNotification = 1, $message = null, $img = null): bool
    {
        return $this->grants->addVipToUser($user, $item, $expire, $sender, $receiveType, $isUsed, $sendNotification, $message, $img);
    }

    public function revoke(User $user, $id, $receiveType)
    {
        return $this->grants->removeVipFromUser($user, $id, $receiveType);
    }
}
