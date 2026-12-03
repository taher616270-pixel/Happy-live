<?php

namespace Modules\Chat\Tests\Support;

use App\Admin\Support\PanelSlots;
use Modules\Chat\Support\MessageTypes;

trait RegistersAShareCard
{
    protected function registerTheShareCard(): void
    {
        MessageTypes::register('test_card', 'chat', [], ['prefix' => 'share_card:', 'end' => 'Card', 'label' => 'Room']);
    }

    protected function forgetTheShareCard(): void
    {
        PanelSlots::forget(MessageTypes::PLACE, 'test_card');
    }
}
