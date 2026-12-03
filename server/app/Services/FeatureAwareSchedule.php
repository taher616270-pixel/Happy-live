<?php

declare(strict_types=1);

namespace App\Services;

use App\Support\FeatureSwitch;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;

/**
 * The schedule: a task that belongs to a feature (an artisan command of a module, a job or callback of a module) is not due while the
 * feature is switched off (FeatureSwitch). The task stays on the schedule (schedule:list) and runs again when the switch is opened.
 */
class FeatureAwareSchedule extends Schedule
{
    public function dueEvents($app)
    {
        return (new Collection(parent::dueEvents($app)))->reject(fn (Event $event): bool => $this->isOff($event))->values();
    }

    private function isOff(Event $event): bool
    {
        $owner = $this->ownerOf($event);

        return $owner !== null && ! FeatureSwitch::isOn($owner);
    }

    private function ownerOf(Event $event): ?string
    {
        if ($event instanceof CallbackEvent) {
            $description = (string) ($event->description ?? '');
            if ($description !== '' && class_exists($description) && is_a($description, \App\Contracts\RunsEvenWhenFeatureIsOff::class, true)) {
                return null;
            }
            if ($description !== '' && class_exists($description) && ($owner = FeatureSwitch::ownerOfClass($description)) !== null) {
                return $owner;
            }
            $callback = (new \ReflectionProperty(CallbackEvent::class, 'callback'))->getValue($event);
            if ($callback instanceof \Closure) {
                return FeatureSwitch::ownerOfFile((string) (new \ReflectionFunction($callback))->getFileName());
            }
            $class = is_array($callback) ? ($callback[0] ?? null) : $callback;
            $class = is_object($class) ? $class::class : (is_string($class) ? $class : null);

            return $class === null || is_a($class, \App\Contracts\RunsEvenWhenFeatureIsOff::class, true) ? null : FeatureSwitch::ownerOfClass(ltrim($class, '\\'));
        }

        if (is_string($event->command) && preg_match('/artisan[\'"]?\s+([A-Za-z0-9:_.\-]+)/', $event->command, $m) === 1) {
            return FeatureSwitch::ownerOfCommand($m[1]);
        }

        return null;
    }
}
