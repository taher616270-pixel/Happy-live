<?php

namespace Modules\Gifts\Repositories;

use Illuminate\Database\Eloquent\Relations\Pivot;
use Modules\Gifts\Entities\Gift;
use Illuminate\Support\Facades\Auth;
use App\Domain\Repositories\AbstractRepository;

class GiftRepository extends AbstractRepository
{
    public function __construct()
    {
        parent::__construct(new Gift());
    }

    public function getByCategory(?int $categoryId = null, ?int $type = null)
    {
        $user = Auth::user();

        if ($type === -1 && $user) {
            return $this->bagOf($user);
        }

        $key = 'gifts:category:' . ($categoryId === null ? 'all' : (int) $categoryId)
            . ':type:' . ($type === null ? 'all' : (int) $type);

        $resolver = function () use ($categoryId, $type) {
            // a gift with no price is not sold (a send of it is refused), so the catalogue does not offer it
            $query = $this->model->newQuery()->where('enable', 1)->where('price', '>=', 1);

            if ($categoryId && $type !== -1) {
                $query->where('gift_category_id', $categoryId);
            }

            return $query->with('category')
                ->orderByRaw('ISNULL(`sort`), `sort` ASC')
                ->orderBy('use_count', 'desc')
                ->orderBy('price')
                ->get();
        };

        try {
            return \App\Support\TaggedCache::remember(['gifts'], $key, now()->addSeconds(1800 + rand(0, 300)), $resolver);
        } catch (\Exception $e) {
            // Non-tag-capable cache driver (e.g. file): degrade to an uncached query.
            return $resolver();
        }
    }

    /**
     * The bag as the app lists it: one entry per gift that is still on sale, holding the units of all its live rows (a grant is a row, so a gift
     * granted twice is one entry of the sum, like a send takes it). `expire` is the whole days left until the soonest row that expires runs out
     * (rounded up, so the last day reads 1), 0 when none of the rows expires. A row with no units left is not shown.
     */
    private function bagOf($user)
    {
        // the seconds a timed row has left are counted by the database, with the clock the myGifts filter (NOW()) already used to keep the row
        $rows = $user->myGifts()
            ->select('gifts.*')
            ->selectRaw('CASE WHEN user_gifts.expire > 0 THEN TIMESTAMPDIFF(SECOND, NOW(), DATE_ADD(user_gifts.created_at, INTERVAL user_gifts.expire DAY)) END AS bag_seconds_left')
            ->where('gifts.enable', 1)
            ->where('user_gifts.quantity', '>', 0)
            ->with('category')
            ->orderByRaw('ISNULL(`sort`), `sort` ASC')
            ->orderBy('use_count', 'desc')
            ->orderBy('price')
            ->get();

        return $rows->groupBy('id')->map(function ($grants) {
            $gift = $grants->first();
            $daysLeft = $grants
                ->filter(fn ($g) => $g->bag_seconds_left !== null)
                ->map(fn ($g) => (int) ceil((int) $g->bag_seconds_left / 86400))
                ->min();
            $gift->offsetUnset('bag_seconds_left');
            $gift->setRelation('pivot', (new Pivot())->forceFill([
                'quantity' => (int) $grants->sum(fn ($g) => (int) $g->pivot->quantity),
                'expire' => (int) ($daysLeft ?? 0),
            ]));

            return $gift;
        })->values();
    }

    public function findById($giftId)
    {
        return $this->model->query()->select([
            'id',
            'name',
            'type',
            'price',
            'vip_level',
            'is_play',
            'img',
            'show_img',
            'show_img2',
            'image_type',
            'gift_category_id',
            'enable',
        ])->with('category')->where('id', $giftId)->first();
    }
}
