<?php

namespace Modules\Moment\Http\Controllers;

use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Moment\Services\MomentFeed;
use Modules\Moment\Transformers\MomentResource;

class MomentFeedController extends Controller
{
    public function __construct(private MomentFeed $feed) {}

    /** the one feed, ranked by the points and the age of each moment (MomentFeedRanking): a refresh draws other moments, the pages after it go on from the same draw with no moment twice; paged by a cursor */
    public function feed(Request $request)
    {
        $cursor = $request->query('cursor');
        $page = $this->feed->feed((int) Auth::id(), is_string($cursor) ? $cursor : null);

        return response()->json([
            'success' => true,
            'message' => '',
            'data' => MomentResource::collection($page['items'])->resolve(),
            'paginates' => ['next_cursor' => $page['next_cursor'], 'has_more' => $page['has_more']],
        ]);
    }

    /** the moment's text, its first comment and its author's name; `paginates.meta.total` is the number of results */
    public function search(Request $request)
    {
        $q = $request->query('q');
        $page = $this->feed->search((int) Auth::id(), is_string($q) ? $q : '');

        return Common::apiResponse(1, '', MomentResource::collection($page), 200);
    }
}
