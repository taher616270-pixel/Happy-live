<?php

namespace Modules\Moment\Http\Services;

use Modules\Moment\Entities\Moment;

class MomentCommentsService
{

    /**
     * Removes a comment of $moment. The comment's author may remove it, and so may the moment's author (it is under
     * their post); nobody else. Returns 'deleted', 'not_found' (no such comment under this moment) or 'forbidden'.
     */
    public function delete($comment_id, Moment $moment, $actorId = null): string
    {
        $actorId = (int) ($actorId ?? \Illuminate\Support\Facades\Auth::id());

        $comment = $moment->comments()->where('moment_user_comments.id', $comment_id)->first();
        if (! $comment) {
            return 'not_found';
        }
        if ((int) $comment->user_id !== $actorId && (int) $moment->user_id !== $actorId) {
            return 'forbidden';
        }

        $comment->delete();

        return 'deleted';
    }

    /**
     * @param $moment
     * @return mixed
     */
    public function showComments($moment)
    {
        return $moment->comments()
        ->has('user') 
        ->with([
            'user' => function ($query) {
                $query->withoutProfileAppends()->with('profile')->select(['id', 'uid', 'name']);
            }
        ])->orderByDesc('id')->paginate(10);
    }

}
