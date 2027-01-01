<?php

namespace Modules\Vip\Tests\Support;

use Illuminate\Support\Facades\Schema;

/** A test of the VIP together with another feature runs only where that feature's table is installed; elsewhere it is skipped by name (not passed). */
trait NeedsTables
{
    /** the purchase tests spend coins: they run where the wallet answers its calls (the sale is closed without it) */
    protected function needsTheWallet(): void
    {
        if (! \Modules\Vip\Support\VipPayment::open()) {
            $this->markTestSkipped('needs the wallet feature (the VIP sale is closed without it)');
        }
    }

    protected function needsTables(string ...$tables): void
    {
        foreach ($tables as $table) {
            [$name, $column] = array_pad(explode('.', $table, 2), 2, null);
            if (! Schema::hasTable($name) || ($column !== null && ! Schema::hasColumn($name, $column))) {
                $this->markTestSkipped("needs {$table} (another feature's table: run it where that feature is installed)");
            }
        }
    }
}
