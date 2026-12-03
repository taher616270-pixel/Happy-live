<?php

namespace Modules\Profile\Tests\Unit\Social\Services;

use Modules\Profile\Social\Services\SocialBlockService;
use Modules\Profile\Social\Jobs\FollowJob;
use App\Services\UserService;
use Modules\Profile\Social\Listeners\ClearFollowsBetweenBlockedPair;
use Modules\Profile\Social\Services\RelationsService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Pins the C1 follow-counter rewiring: the legacy users.following/follower/friend
 * columns are frozen (no writers, no logic readers); all logic reads the
 * number_of_* family which is recalculated from the follows table.
 * Pure source-reflection, no DB — runs deterministically anywhere.
 */
class FollowCounterRewireShapeTest extends TestCase
{
    private function methodSource(string $class, string $method): string
    {
        $ref = new ReflectionMethod($class, $method);
        $lines = array_slice(
            file($ref->getFileName()),
            $ref->getStartLine() - 1,
            $ref->getEndLine() - $ref->getStartLine() + 1
        );

        return implode('', $lines);
    }

    public function test_follow_job_no_longer_writes_legacy_counters(): void
    {
        $source = $this->methodSource(FollowJob::class, 'handle');

        $this->assertDoesNotMatchRegularExpression('/->friend\b/', $source);
        $this->assertDoesNotMatchRegularExpression('/->follower\b/', $source);
        $this->assertDoesNotMatchRegularExpression('/->following\b/', $source);
        $this->assertStringNotContainsString('->save()', $source);
        $this->assertStringNotContainsString('followBack', $source, 'a follow is never a friendship: no "now you are friends" on a follow back');
        $this->assertFalse(method_exists(\Modules\Profile\Social\Services\SocialNotifier::class, 'followBack'), 'nothing sends the follow-back notification any more');
        $this->assertStringNotContainsString('"key": "profile.follow_back"', (string) file_get_contents(dirname(__DIR__, 4) . '/feature.json'));
        $this->assertStringNotContainsString('Follow::', $source, 'the follow job does not look at the other direction');
        $this->assertStringContainsString('app(\Modules\Profile\Social\Services\SocialNotifier::class)->follow', $source);
        $this->assertStringContainsString('UserCounterServices', $source);
    }

    public function test_unfollow_recalculates_after_deleting_the_edge(): void
    {
        $source = $this->methodSource(RelationsService::class, 'unFollowUser');

        $this->assertDoesNotMatchRegularExpression('/->friend\b|->follower\b|->following\b/', $source);

        $deletePos = strpos($source, 'deleteFollow');
        $recalcPos = strpos($source, 'UserFollowHelper::updateCounts');
        $this->assertNotFalse($deletePos);
        $this->assertNotFalse($recalcPos);
        $this->assertLessThan($recalcPos, $deletePos, 'updateCounts must run AFTER the follow edge is deleted, otherwise the recalc reads the stale edge.');
    }

    public function test_dead_handle_follow_back_is_removed(): void
    {
        $this->assertFalse(
            (new ReflectionClass(UserService::class))->hasMethod('handleFollowBack'),
            'handleFollowBack was dead code (call commented out) and a legacy-counter writer; it must stay deleted.'
        );
    }

    public function test_the_social_block_tells_its_listener_which_recalculates_both_parties(): void
    {
        $add = $this->methodSource(SocialBlockService::class, 'add');

        $this->assertStringContainsString('UserBlocked', $add, 'blocking fires the event; the listener (not the block) deletes the follow rows');
        $this->assertStringNotContainsString('follows', $add);

        $listener = $this->methodSource(ClearFollowsBetweenBlockedPair::class, 'handle');
        $this->assertSame(3, substr_count($listener, '->delete()'), 'Blocking deletes both follow edges and the friendship ...');
        $this->assertStringContainsString('recalcIds([$event->blockerId, $event->blockedId])', file_get_contents((new ReflectionClass(ClearFollowsBetweenBlockedPair::class))->getFileName()), '... so both parties must be recalculated.');
    }

    public function test_friends_are_not_read_from_the_follows(): void
    {
        $source = file_get_contents(dirname(__DIR__, 6) . '/' . 'Modules/Profile/Social/Support/UserRelations.php');
        $this->assertStringNotContainsString("resolveRelationUsing('friends'", $source, 'the old friends relation was two follows; friends live in f_profile__friendships');
    }
}
