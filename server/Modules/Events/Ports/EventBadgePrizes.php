<?php

declare(strict_types=1);

namespace Modules\Events\Ports;

/**
 * PORT (events): the badges the running and coming events hand out as prizes ("place N in event Y and get badge X"), for the badges
 * feature's "My badges" screen. The events feature binds its implementation; a base without it gets NullEventBadgePrizes (no prizes).
 */
interface EventBadgePrizes
{
    /**
     * Prizes of events that have not ended on $today (Y-m-d), oldest event first, then by rank. `target` is the badge id as the
     * reward row stores it (it may be anything: the caller keeps the numeric ones); `url` is the event's page, stored relative or absolute.
     *
     * @return list<array{reward_id:int,target:mixed,rank:int,days:int,event_id:int,event_type:string,start_date:string,end_date:string,category:?string,url:?string}>
     */
    public function current(string $today): array;
}
