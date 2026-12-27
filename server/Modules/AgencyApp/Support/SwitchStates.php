<?php

namespace Modules\AgencyApp\Support;

/** The pass / stop switch of the hosts screens (the block-status switch of a host). */
final class SwitchStates
{
    public static function passStop(): array
    {
        return [
            'on' => ['value' => 1, 'text' => 'pass', 'color' => 'success'],
            'off' => ['value' => 0, 'text' => 'stop', 'color' => 'danger'],
        ];
    }
}
