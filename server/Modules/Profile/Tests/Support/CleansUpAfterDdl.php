<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Profile\PersonalData\Services\CountryRemoval;

/**
 * A test that creates a real table (a DDL statement commits the open transaction, so DatabaseTransactions can no longer roll it back) says what it
 * made, and tearDown removes exactly that, pass or fail: the tables, the rows it listed, and the "removed countries" setting as it was.
 * Call ddlStart() first; ddlTable() / ddlRow() as things are made. Use it in a class that uses DatabaseTransactions (its tearDown runs after ours).
 */
trait CleansUpAfterDdl
{
    /** @var list<string> */
    private array $ddlTables = [];

    /** @var list<array{string,int}> */
    private array $ddlRows = [];

    private bool $ddlStarted = false;

    private ?string $ddlDeletedIsos = null;

    protected function ddlStart(): void
    {
        $this->ddlStarted = true;
        $this->ddlDeletedIsos = (string) DB::table('settings')->where('key', CountryRemoval::DELETED_KEY)->value('value');
        $this->ddlHadSetting = DB::table('settings')->where('key', CountryRemoval::DELETED_KEY)->exists();
    }

    private bool $ddlHadSetting = false;

    protected function ddlTable(string $table, callable $blueprint): void
    {
        Schema::dropIfExists($table);
        Schema::create($table, $blueprint);
        $this->ddlTables[] = $table;
    }

    protected function ddlRow(string $table, int $id): int
    {
        $this->ddlRows[] = [$table, $id];

        return $id;
    }

    protected function tearDown(): void
    {
        if ($this->ddlStarted) {
            foreach (array_reverse($this->ddlRows) as [$table, $id]) {
                DB::table($table)->where('id', $id)->delete();
            }
            foreach ($this->ddlTables as $table) {
                Schema::dropIfExists($table);
            }
            $row = \App\Models\Setting::query()->where('key', CountryRemoval::DELETED_KEY)->first();
            if ($this->ddlHadSetting && $row) {
                $row->update(['value' => $this->ddlDeletedIsos]);
            } else {
                $row?->delete();
            }
        }
        parent::tearDown();
    }
}
