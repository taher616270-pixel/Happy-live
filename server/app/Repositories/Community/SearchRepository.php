<?php

namespace App\Repositories\Community;

use App\Http\Resources\Api\V1\CommunityResource;
use App\Models\OfficialMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class SearchRepository implements SearchRepositoryInterface
{
    public function saveSearchHistory(int $userId, string $keywords): void
    {
        // search column is varchar(255); spammers send very long strings → 1406 truncation error
        $keywords = mb_substr($keywords, 0, 255);

        $searchExists = DB::table('search_histories')
            ->where('user_id', $userId)
            ->where('search', $keywords)
            ->where('type', 2)
            ->exists();

        if (!$searchExists) {
            DB::table('search_histories')->insert([
                'search' => $keywords,
                'user_id' => $userId,
            ]);
        }
    }

    /**
     * The app's user search. One box, the server decides: the text is trimmed and its runs of spaces made one; if it is letters and digits only (1 to 20, case and Arabic digits do not matter) it is also
     * the number a user shows (his uid, or the number he wears: DisplayId::resolveSearch); in every case it is a part of a name, in one
     * spelling (UserNameSearch: hamza, ta marbuta, alef maqsura, marks and case do not matter). The closest first: the number, then names
     * that begin with the text, then names that contain it. Empty, or over 200 characters, finds nobody.
     */
    public function userSearchHandV2(int $userId, string $keywords, array $blockedUserIds, int $page = 1)
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', $keywords));
        if (! $userId || $text === '' || mb_strlen($text) > 200) {
            return [];
        }

        $key = \App\Support\IdSearch::normalize($text);
        $isNumber = preg_match('/\A[A-Z0-9]{1,20}\z/', $key) === 1;
        // without the public-number add-on the number column is users.id: text like 12ABC would be cast by MySQL to 12 and name the wrong person
        $byColumn = $isNumber && (\App\Support\Identity\UserNumber::hasUid() || ctype_digit($key));
        $worn = $isNumber ? app(\App\Contracts\DisplayId::class)->resolveSearch($key) : null;
        [$nameScore, $nameBindings] = \App\Support\UserNameSearch::score($text);

        return User::query()
            ->select('users.*')
            ->selectRaw('CASE WHEN users.id = ? THEN 900 WHEN ' . \App\Support\Identity\UserNumber::column() . ' = ? THEN 800 ELSE ' . $nameScore . ' END AS total_score', array_merge([$worn ?? 0, $byColumn ? $key : ''], $nameBindings))
            ->tap(fn ($q) => \App\Support\UserPayload::preload($q, 'search_user_preload', 'search_user_preload_extra'))
            ->where(function ($query) use ($text, $key, $byColumn, $worn) {
                \App\Support\UserNameSearch::matches($query, $text, 'and');
                if ($byColumn) {
                    $query->orWhere(\App\Support\Identity\UserNumber::column(), $key);
                }
                if ($worn !== null) {
                    $query->orWhere('users.id', $worn);
                }
            })
            ->whereNotIn('users.id', $blockedUserIds)
            ->where('users.status', 1)
            ->orderByDesc('total_score')
            ->orderBy('users.id')
            ->take(10)
            ->get();
    }

    public function getNotifications(int $userId, int $type): AnonymousResourceCollection
    {
        // NT-1: a row of a type this user switched off is hidden (not deleted: it shows again when he switches it back on).
        // one definition of "what this user can see" (a broadcast row for everybody, his own rows, his group rows): the badge and the read endpoints use it too
        $messages = \App\Support\OfficialMessageInbox::visible(OfficialMessage::query(), $userId, $type)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(10);

        \App\Support\OfficialMessageInbox::attachReadState($messages->getCollection(), $userId);

        return CommunityResource::collection($messages);
    }
}
