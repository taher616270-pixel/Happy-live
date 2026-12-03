<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\DB;

/**
 * Where an event pays an item as a prize, for Rewards' "where is it used" question (the owner of an item asks before it deletes it).
 * Every event that pays prizes registers ONE reporter from its own provider and hands this the shape of its prize table; the answer is
 * read once for all the asked targets: `[target, reward, url]` rows (the reward is the event's name, with the place when the prize has one).
 *
 *   $usage->register('weekly_star', fn (string $kind, array $targets): array => EventRewardUsage::for($kind, $targets, [
 *       'owner' => 'weekly_star', 'table' => 'rewards', 'parent' => 'weekly_stars', 'fk' => 'weekly_star_id', 'where' => ['type' => 'weekly_star'],
 *       'soft' => true, 'name' => 'eventweeklystar::hub.title', 'url' => 'weekly-star', 'place' => 'level',
 *   ]));
 */
final class EventRewardUsage
{
    /**
     * @param  list<int|string>  $targets
     * @param  array{owner:string,table:string,parent:string,fk:string,name:string,url:string,soft?:bool,where?:array<string,string>,place?:string}  $shape
     * @return list<array{target:int|string,reward:string,url:?string}>
     */
    public static function for(string $kind, array $targets, array $shape): array
    {
        if (! FeatureSwitch::ownerOn($shape['owner'])) {
            return [];
        }
        $wanted = array_flip(array_map(self::key(...), $targets));
        $place = $shape['place'] ?? null;
        $query = DB::table($shape['table'] . ' as r')
            ->join($shape['parent'] . ' as p', 'p.id', '=', 'r.' . $shape['fk'])
            ->where('r.type', $kind)
            ->select(array_filter(['r.target', 'p.id as parent_id', $place ? 'r.' . $place . ' as place' : null]));
        if ($shape['soft'] ?? false) {
            $query->whereNull('p.deleted_at');
        }
        foreach ($shape['where'] ?? [] as $column => $value) {
            $query->where('p.' . $column, $value);
        }

        return $query->get()->filter(fn ($r) => isset($wanted[self::key($r->target)]))->map(fn ($r) => [
            'target' => is_numeric($r->target) ? (int) $r->target : $r->target,
            'reward' => (string) __($shape['name']) . (isset($r->place) ? ' / ' . $r->place : ''),
            'url' => url(config('admin.route.prefix', 'admin') . '/' . $shape['url'] . '/' . $r->parent_id . '/edit'),
        ])->values()->all();
    }

    /** the item a stored target names, read the way every payer reads it (a numeric string is the number it converts to) */
    private static function key(mixed $target): string
    {
        return is_numeric($target) ? (string) (int) $target : (string) $target;
    }
}
