<?php

namespace Modules\Mall\Console;

use Modules\Mall\Repositories\PackRepository;
use Illuminate\Console\Command;
use App\Support\FeatureCalls;

/**
 * Deletes the packs and the user VIPs whose time is over (#648). This ran inside GET api/user_info/my_pack for every
 * caller (a table-wide DELETE on a read); it is a scheduled job now, with the same predicate. The reads hide ended rows
 * themselves (Pack::scopeNotEnded, PackService::userPack), so nothing a user sees depends on how recently this ran.
 */
class DeleteExpiredPacks extends Command
{
    protected $signature = 'packs:delete-expired';

    protected $description = 'Delete packs and user VIPs whose time is over';

    public function handle(PackRepository $packs): int
    {
        $packs->deleteExpirePack();
        // the VIP's own rows that ended go with them (nothing answers on a server without the VIP)
        FeatureCalls::call('vip.delete_expired', null);

        return self::SUCCESS;
    }
}
