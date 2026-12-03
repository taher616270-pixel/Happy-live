<?php

namespace Modules\Gifts\Console;

use Illuminate\Console\Command;
use Modules\Gifts\Support\GiftsMenuLayout;

/**
 * After feature:upgrade of the gifts or the lucky gifts on a server that already runs them: a page planted by the upgrade goes to the end of its
 * level, this puts the Gifts section back in its order (settings last). Idempotent.
 */
class ArrangeGiftsMenu extends Command
{
    protected $signature = 'gifts:arrange-menu';

    protected $description = 'Put the Gifts section of the sidebar in its order: the pages, the lucky gifts pages, the settings last';

    public function handle(): int
    {
        $this->info('rows changed: ' . GiftsMenuLayout::arrange());

        return self::SUCCESS;
    }
}
