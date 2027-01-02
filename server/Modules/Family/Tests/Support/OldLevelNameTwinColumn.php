<?php

namespace Modules\Family\Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** the fold tests build the OLD shape: the twin column is put back for the test (it is dropped by the families migration) and taken away again */
trait OldLevelNameTwinColumn
{
    private bool $twinColumnAdded = false;

    protected function addTheTwinColumn(): void
    {
        if (! Schema::hasColumn('family_levels', 'name_en')) {
            Schema::table('family_levels', fn (Blueprint $table) => $table->text('name_en')->nullable());
            $this->twinColumnAdded = true;
        }
    }

    protected function removeTheTwinColumn(): void
    {
        if ($this->twinColumnAdded && Schema::hasColumn('family_levels', 'name_en')) {
            Schema::table('family_levels', fn (Blueprint $table) => $table->dropColumn('name_en'));
        }
    }
}
