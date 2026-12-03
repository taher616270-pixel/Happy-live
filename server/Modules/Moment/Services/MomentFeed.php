<?php

namespace Modules\Moment\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Transformers\UserResource;
use Modules\Profile\Social\Api\Social;

/**
 * The moments feed, the search and the views. Every list the card shows is decorated once here (first comment, "I follow the author"),
 * so the card never asks for it moment by moment. The order of the feed is MomentFeedRanking's numbers: the score of every moment
 * (points over age), a random draw among the best, a place kept for the new and one for the classics, no author twice in a row.
 */
class MomentFeed
{
    public const PAGE = 10;

    /** @var (callable(): float)|null a test seam: a number from 0 up to 1 in place of the random draw */
    public $random = null;

    public function base(int $viewerId): Builder
    {
        $hidden = \App\Support\SearchFilters::excludedUserIds($viewerId);

        return Moment::query()
            ->whereHas('user')
            ->when($hidden !== [], fn (Builder $q) => $q->whereNotIn('user_id', $hidden))
            ->with(Moment::authorWith())
            ->likeExists($viewerId)
            ->withCount(['likes', 'comments'])
            ->withGiftsN();
    }

    /**
     * One page of the ranked feed. The first request (no cursor, or a cursor whose session is gone) draws the whole session for this person and keeps
     * its list of ids; the pages after it are slices of that list, so the scroll never repeats a moment and a refresh draws others.
     *
     * @return array{items: Collection, next_cursor: ?string, has_more: bool}
     */
    public function feed(int $viewerId, ?string $cursor): array
    {
        [$token, $offset] = $this->readCursor($cursor);
        $ids = $token === null ? null : Cache::get($this->sessionKey($viewerId, $token));
        if (! is_array($ids)) {
            $token = bin2hex(random_bytes(8));
            $offset = 0;
            $ids = $this->session($viewerId);
            Cache::put($this->sessionKey($viewerId, $token), $ids, now()->addMinutes(MomentFeedRanking::SESSION_CACHE_MINUTES));
        }

        $slice = array_slice($ids, $offset, self::PAGE);
        $rows = $slice === [] ? collect() : $this->base($viewerId)->whereIn('moment.id', $slice)->get()->keyBy('id');
        $items = collect($slice)->map(fn ($id) => $rows->get($id))->filter()->values();
        $this->markShown($viewerId, $items->pluck('id')->all());
        $next = $offset + self::PAGE;
        $more = $next < count($ids);

        return $this->answer($items, $more ? "s:{$token}:{$next}" : null, $more, $viewerId);
    }

    /**
     * The order of a whole session: the places kept for the new and for the classics, the rest drawn by score, no author twice in a row and no more than
     * MAX_PER_AUTHOR_PER_PAGE in a page (relaxed only when nobody else is left). What the person was shown within the day comes last, the oldest shown first.
     *
     * @return list<int>
     */
    public function session(int $viewerId): array
    {
        $dayAgo = now()->subHours(MomentFeedRanking::SEEN_HOURS);
        $weekAgo = now()->subDays(MomentFeedRanking::CLASSIC_UNSEEN_DAYS);
        // "not shown to this person since": a NOT EXISTS on the shown table, never a list of ids
        $unseenSince = fn ($since) => fn ($q) => $q->selectRaw('1')->from('f_moments__shown as sh')->whereColumn('sh.moment_id', 'm.id')->where('sh.user_id', $viewerId)->where('sh.shown_at', '>=', $since);

        $pick = fn ($rows) => $rows->map(fn ($r) => ['id' => (int) $r->id, 'user_id' => (int) $r->user_id, 'w' => (float) $r->w])->all();
        $pool = $pick($this->candidates($viewerId)->whereNotExists($unseenSince($dayAgo))->orderByDesc('s.score')->orderByDesc('m.id')->limit(MomentFeedRanking::POOL)->selectRaw('m.id, m.user_id, s.score as w')->get());
        $classic = $pick($this->candidates($viewerId)->whereNotExists($unseenSince($weekAgo))->orderByDesc('s.points')->orderByDesc('m.id')->limit(MomentFeedRanking::POOL)->selectRaw('m.id, m.user_id, s.points as w')->get());
        $fresh = $pick($this->candidates($viewerId)->whereNotExists($unseenSince($dayAgo))->where('m.created_at', '>=', now()->subHours(MomentFeedRanking::FRESH_HOURS))->orderByDesc('m.created_at')->orderByDesc('m.id')->limit(MomentFeedRanking::POOL)->selectRaw('m.id, m.user_id, 1 as w')->get());
        $seen = $pick($this->candidates($viewerId)
            ->join('f_moments__shown as sn', fn ($j) => $j->on('sn.moment_id', '=', 'm.id')->where('sn.user_id', '=', $viewerId)->where('sn.shown_at', '>=', $dayAgo))
            ->orderBy('sn.shown_at')->orderBy('m.id')->limit(MomentFeedRanking::POOL)->selectRaw('m.id, m.user_id, 1 as w')->get());

        $order = [];
        $taken = [];
        $author = [];
        $previous = null;
        $place = 0;
        $take = function (array $lists, bool $weighted) use (&$order, &$taken, &$author, &$previous, &$place): bool {
            $page = intdiv($place, self::PAGE);
            foreach ([0, 1, 2] as $relax) {
                foreach ($lists as $list) {
                    $open = array_values(array_filter($list, fn ($m) => ! isset($taken[$m['id']])
                        && ($relax === 2 || $m['user_id'] !== $previous)
                        && ($relax >= 1 || ($author[$page][$m['user_id']] ?? 0) < MomentFeedRanking::MAX_PER_AUTHOR_PER_PAGE)));
                    if ($open === []) {
                        continue;
                    }
                    $chosen = $weighted ? $this->weighted($open) : $open[0];
                    $taken[$chosen['id']] = true;
                    $order[] = $chosen['id'];
                    $author[$page][$chosen['user_id']] = ($author[$page][$chosen['user_id']] ?? 0) + 1;
                    $previous = $chosen['user_id'];
                    $place++;

                    return true;
                }
            }

            return false;
        };

        while (true) {
            $slot = MomentFeedRanking::slot($place);
            // the place for a classic takes the highest points the person has not been shown this week (not a draw: that is what a classic is; the week
            // of not being shown is what rotates them); only with none left does it fall back to the others
            $placed = $slot === 'classic' && $take([$classic], false);
            if (! $placed) {
                $lists = match ($slot) {
                    'fresh' => [$fresh, $pool, $classic],
                    'classic' => [$pool, $fresh],
                    default => [$pool, $fresh, $classic],
                };
                if (! $take($lists, true)) {
                    break;
                }
            }
        }
        while ($take([$seen], false)) {
            // the moments shown within the day follow, the oldest shown first
        }

        return $order;
    }

    /** the moments anybody may be shown: the author is there, not blocked either way, not under an account ban */
    private function candidates(int $viewerId)
    {
        $hidden = \App\Support\SearchFilters::excludedUserIds($viewerId);

        return DB::table('moment as m')
            ->join('f_moments__scores as s', 's.moment_id', '=', 'm.id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->whereNull('u.deleted_at')
            ->when($hidden !== [], fn ($q) => $q->whereNotIn('m.user_id', $hidden))
            ->whereNotExists(\App\Models\Ban::query()->active()->where('type', 'account')->whereColumn('bans.user_id', 'm.user_id')->select(DB::raw('1')));
    }

    /** @param list<array{id: int, user_id: int, w: float}> $open */
    private function weighted(array $open): array
    {
        $total = 0.0;
        foreach ($open as $m) {
            $total += max($m['w'], 1e-9);
        }
        $at = ($this->random ? ($this->random)() : mt_rand() / mt_getrandmax()) * $total;
        foreach ($open as $m) {
            $at -= max($m['w'], 1e-9);
            if ($at <= 0) {
                return $m;
            }
        }

        return $open[array_key_last($open)];
    }

    /** the moments of this page are now "shown": the next refresh leaves them for others */
    private function markShown(int $viewerId, array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $now = now();
        DB::table('f_moments__shown')->upsert(array_map(fn ($id) => ['user_id' => $viewerId, 'moment_id' => (int) $id, 'shown_at' => $now], $ids), ['user_id', 'moment_id'], ['shown_at']);
        DB::table('f_moments__shown')->where('user_id', $viewerId)->where('shown_at', '<', $now->copy()->subDays(MomentFeedRanking::CLASSIC_UNSEEN_DAYS))->delete();
    }

    private function sessionKey(int $viewerId, string $token): string
    {
        return "moments:feed:{$viewerId}:{$token}";
    }

    /**
     * @return array{0: ?string, 1: int}
     */
    private function readCursor(?string $cursor): array
    {
        if ($cursor !== null && preg_match('/^s:([0-9a-f]{16}):(\d+)$/', $cursor, $m)) {
            return [$m[1], (int) $m[2]];
        }

        return [null, 0];
    }

    public function search(int $viewerId, string $term)
    {
        $term = trim(mb_substr($term, 0, 100));
        $query = $this->base($viewerId);
        if ($term === '') {
            return $query->whereRaw('1 = 0')->paginate(self::PAGE);
        }

        $like = '%' . addcslashes($term, '\\%_') . '%';
        $page = $query
            ->where(function ($w) use ($like) {
                $w->where('description', 'like', $like)
                    ->orWhereExists(fn ($e) => $e->selectRaw('1')->from('moment_user_comments as fc')
                        ->whereColumn('fc.moment_id', 'moment.id')
                        ->whereRaw('fc.id = (select min(c2.id) from moment_user_comments c2 where c2.moment_id = moment.id)')
                        ->where('fc.comment', 'like', $like))
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like));
            })
            ->orderByDesc('id')
            ->paginate(self::PAGE);

        $this->decorate($page->getCollection(), $viewerId);

        return $page;
    }

    /**
     * A share counts once for each user, and never the author's. A moment that is gone, or whose author is in a block with the sharer, is refused (false).
     */
    public function recordShare(int $momentId, int $viewerId): bool
    {
        if (MomentAccess::refusal($viewerId, $momentId, allowOwn: true) !== null) {
            return false;
        }
        if ((int) Moment::where('id', $momentId)->value('user_id') === $viewerId) {
            return true;
        }
        if (DB::table('f_moments__shares')->insertOrIgnore(['moment_id' => $momentId, 'user_id' => $viewerId, 'created_at' => now()])) {
            MomentScores::keep($momentId, ['shares_n' => 1]);
        }

        return true;
    }

    /**
     * A view counts once for each user, and never for the author.
     */
    public function recordView(int $momentId, int $viewerId): void
    {
        $authorId = Moment::where('id', $momentId)->value('user_id');
        if ($authorId === null || (int) $authorId === $viewerId) {
            return;
        }
        $inserted = DB::table('f_moments__views')->insertOrIgnore(['moment_id' => $momentId, 'user_id' => $viewerId, 'created_at' => now()]);
        if ($inserted) {
            Moment::where('id', $momentId)->increment('views_count');
            // the views are points (and so is a classic's way in): this moment's points and score follow, one row, no count
            MomentScores::keep($momentId);
        }
    }

    /**
     * The first comment and the "I follow the author" flag of every moment of a list, in two queries.
     */
    public function decorate(Collection $moments, int $viewerId): Collection
    {
        if ($moments->isEmpty()) {
            return $moments;
        }
        $ids = $moments->pluck('id')->all();
        $firsts = DB::table('moment_user_comments as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->whereIn('c.id', fn ($q) => $q->from('moment_user_comments')->selectRaw('min(id)')->whereIn('moment_id', $ids)->groupBy('moment_id'))
            ->get(['c.moment_id', 'c.comment', 'u.name'])
            ->keyBy('moment_id');
        $authors = $moments->pluck('user_id')->unique()->map(fn ($i) => (int) $i)->all();
        \App\Support\UserPayload::value(null, 'privileges_preload', $authors, null);
        $followed = array_flip(Social::graph()->followedAmong($viewerId, $authors));
        $friends = array_flip(Social::graph()->friendsAmong($viewerId, $authors));

        foreach ($moments as $moment) {
            $first = $firsts->get($moment->id);
            $moment->setAttribute('first_comment', $first ? ['user_name' => (string) $first->name, 'text' => (string) $first->comment] : null);
            $moment->setAttribute('is_following_author', isset($followed[(int) $moment->user_id]));
            // what the author's card says about the viewer, so the card does not ask the graph once for each moment
            $moment->user?->setAttribute(UserResource::VIEWER_FOLLOWS, isset($followed[(int) $moment->user_id]));
            $moment->user?->setAttribute(UserResource::VIEWER_FRIEND, isset($friends[(int) $moment->user_id]));
        }

        return $moments;
    }

    private function answer(Collection $items, ?string $next, bool $more, int $viewerId): array
    {
        return ['items' => $this->decorate($items->values(), $viewerId), 'next_cursor' => $next, 'has_more' => $more];
    }
}
