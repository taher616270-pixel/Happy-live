<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Admin\Support\PanelSlots;

/**
 * A base test that measures what the BASE draws in a slot place must not see the entries of the features that happen to be open on the machine
 * (the test runner opens every module): call withoutFeatureSlots(place, ...) in the test (or setUp); the entries are taken out and put back,
 * with their owner, when the test ends, so the next test sees the registry as it was.
 */
trait WithoutFeatureSlots
{
    /** @var array<string,array<string,array{0:string,1:array<string,mixed>}>> place => key => [owner, data] */
    private array $stashedFeatureSlots = [];

    protected function withoutFeatureSlots(string ...$places): void
    {
        foreach ($places as $place) {
            foreach (PanelSlots::all($place) as $key => $data) {
                $owner = PanelSlots::ownerOf($place, (string) $key);
                if ($owner === null) {
                    continue;
                }
                $this->stashedFeatureSlots[$place][(string) $key] = [$owner, $data];
                PanelSlots::forget($place, (string) $key);
            }
        }
        $this->beforeApplicationDestroyed(function (): void {
            foreach ($this->stashedFeatureSlots as $place => $entries) {
                foreach ($entries as $key => [$owner, $data]) {
                    PanelSlots::forget($place, $key);
                    PanelSlots::register($place, $key, $owner, $data);
                }
            }
            $this->stashedFeatureSlots = [];
        });
    }
}
