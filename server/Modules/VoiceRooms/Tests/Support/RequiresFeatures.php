<?php

namespace Modules\VoiceRooms\Tests\Support;

use Nwidart\Modules\Facades\Module;

/**
 * Some of the rooms' tests need what OTHER features keep (the chat, the gifts, the events, the bag, the VIP...): they run when those features
 * are installed and say so when they are not, so the voice rooms alone are judged only by their own behaviour.
 */
trait RequiresFeatures
{
    protected function requireFeatures(string ...$modules): void
    {
        foreach ($modules as $module) {
            if (! (Module::has($module) && Module::isEnabled($module))) {
                $this->fail("needs the {$module} feature installed: the test carries #[Group('needs:{$module}')], so only the run that installs it may reach this line");
            }
        }
    }
}
