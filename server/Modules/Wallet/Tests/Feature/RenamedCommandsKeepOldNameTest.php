<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature;

use App\Features\ArtisanNamespaces;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * `wallet` is a feature slug, so `wallet:*` belongs to the wallet's own namespace. Two base commands were renamed to leave it; their old
 * names stay as aliases (cron and runbooks may call them) and must still run the same command, without making the slug collide.
 */
final class RenamedCommandsKeepOldNameTest extends TestCase
{
    public function test_the_old_names_still_resolve_to_the_renamed_commands(): void
    {
        $all = Artisan::all();

        foreach ([
            'wallet:settle-and-freeze' => 'feature:settle-and-freeze',
            'wallet:backfill-related-type' => 'wallet-log:backfill-related-type',
        ] as $old => $new) {
            $this->assertArrayHasKey($old, $all, "$old must keep working");
            $this->assertSame($all[$new], $all[$old], "$old is the same command as $new");
        }
    }

    public function test_the_old_settle_name_runs_the_same_command(): void
    {
        $this->assertSame(1, Artisan::call('wallet:settle-and-freeze', ['feature' => 'jr_not_installed']));
        $this->assertSame(1, Artisan::call('feature:settle-and-freeze', ['feature' => 'jr_not_installed']));
    }

    public function test_the_aliases_do_not_make_the_wallet_slug_collide(): void
    {
        $this->assertSame([], ArtisanNamespaces::foreign('wallet', 'Modules\\Wallet'));
    }
}
