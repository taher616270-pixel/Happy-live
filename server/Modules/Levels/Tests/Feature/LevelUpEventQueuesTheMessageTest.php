<?php

namespace Modules\Levels\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Modules\Levels\Jobs\SendLevelUpMessage;
use Modules\Levels\Services\LevelNotifier;
use Tests\TestCase;

/** "users.level_up" is said by the door levels.award_exp when an award climbs (ReachingALevelSendsTheLevelUpMessageTest); this feature turns it into the level-up message job (it was the base job SendCustomOfficialMessageToUser). */
class LevelUpEventQueuesTheMessageTest extends TestCase
{
    public function test_the_event_queues_one_message_job_per_side_on_the_notification_queue(): void
    {
        Queue::fake();

        Event::dispatch('users.level_up', [41, 'sender']);
        Event::dispatch('users.level_up', [42, 'received']);

        Queue::assertPushedOn('notification', SendLevelUpMessage::class, fn ($job) => $job->queue === 'notification');
        Queue::assertPushed(SendLevelUpMessage::class, 2);
    }

    public function test_each_side_sends_its_own_message(): void
    {
        $notifier = \Mockery::mock(LevelNotifier::class);
        $notifier->shouldReceive('senderLevel')->once()->with(41);
        $notifier->shouldReceive('receiverLevel')->once()->with(42);
        $this->app->instance(LevelNotifier::class, $notifier);

        (new SendLevelUpMessage(41, SendLevelUpMessage::SENDER))->handle();
        (new SendLevelUpMessage(42, SendLevelUpMessage::RECEIVED))->handle();
    }
}
