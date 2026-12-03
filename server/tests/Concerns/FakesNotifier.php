<?php

namespace Tests\Concerns;

use App\Services\Notifications\Notifier;
use Mockery\MockInterface;

/**
 * Replaces the Notifier with a mock that accepts any send, so a test can say what a flow told whom (an expectation on `deliver`) without
 * reaching a push provider. Expectations added by the test win over the accept-anything default.
 */
trait FakesNotifier
{
    protected function fakeNotifier(): MockInterface
    {
        $notifier = \Mockery::mock(Notifier::class);
        $notifier->shouldReceive('deliver')->andReturn(['push' => 0, 'in_app' => 0, 'panel' => 0, 'skipped' => null])->byDefault();
        $this->app->instance(Notifier::class, $notifier);

        return $notifier;
    }
}
