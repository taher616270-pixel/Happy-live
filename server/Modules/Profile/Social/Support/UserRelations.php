<?php

namespace Modules\Profile\Social\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Profile\Social\Entities\Follow;

/**
 * The relations a user has through the social feature (the people he follows, who follows him, his friends, who looked at his profile).
 * They live with the feature: the provider registers them on the user model, and the base never calls them by name (it asks the
 * SocialGraph / ProfileVisits ports). Without the feature the user model simply has no such relation.
 */
final class UserRelations
{
    public static function register(): void
    {
        User::resolveRelationUsing('followers', fn (User $u) => $u->hasMany(Follow::class, 'followed_user_id', 'id'));

        // the follow row from the signed-in user to this one / from this one to the signed-in user
        User::resolveRelationUsing('followedByAuthUser', fn (User $u) => $u->hasOne(Follow::class, 'followed_user_id', 'id')->where('user_id', auth()->id()));
        User::resolveRelationUsing('followerByAuthUser', fn (User $u) => $u->hasOne(Follow::class, 'user_id', 'id')->where('followed_user_id', auth()->id()));

        // the users he follows, newest first
        User::resolveRelationUsing('following', fn (User $u): BelongsToMany => $u->belongsToMany(User::class, 'follows', 'user_id', 'followed_user_id')
            ->withPivot('status', 'created_at')
            ->withTimestamps()
            ->orderBy('follows.created_at', 'desc'));

        // the users that follow him, newest first
        User::resolveRelationUsing('followerss', fn (User $u): BelongsToMany => $u->belongsToMany(User::class, 'follows', 'followed_user_id', 'user_id')
            ->withPivot('status', 'created_at')
            ->withTimestamps()
            ->orderBy('follows.created_at', 'desc'));

        // who looked at his profile, the latest visit first
        User::resolveRelationUsing('profileVisits', fn (User $u): BelongsToMany => $u->belongsToMany(User::class, 'profile_visitors', 'user_id', 'visitor_id', 'id', 'id')
            ->orderByDesc('profile_visitors.updated_at')
            ->withPivot(['updated_at', 'created_at']));
    }
}
