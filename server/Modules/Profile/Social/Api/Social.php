<?php

declare(strict_types=1);

namespace Modules\Profile\Social\Api;

/**
 * The public way for another feature to ask the profile about the people around a user: who follows whom, who looked at a profile.
 * With the profile installed these are its real answers; without it nobody follows anybody and no visit is remembered, so a feature that
 * lists the follow numbers keeps working on a server that has none.
 */
final class Social
{
    public static function graph(): SocialGraph
    {
        return app()->bound(SocialGraph::class) ? app(SocialGraph::class) : new NullSocialGraph();
    }

    /** does $viewer follow $target (nobody follows nobody; a user counts as following himself; no viewer or no target: no) */
    public static function follows($viewer, $target): bool
    {
        if (! $viewer || ! $target) {
            return false;
        }
        if ($viewer == $target) {
            return true;
        }

        return self::graph()->isFollowing((int) $viewer, (int) $target);
    }

    public static function visits(): ProfileVisits
    {
        return app()->bound(ProfileVisits::class) ? app(ProfileVisits::class) : new NullProfileVisits();
    }
}
