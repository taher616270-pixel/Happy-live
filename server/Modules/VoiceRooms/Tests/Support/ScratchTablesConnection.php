<?php

namespace Modules\VoiceRooms\Tests\Support;

use Closure;
use Illuminate\Database\MySqlConnection;

/**
 * The connection of PlantsScratchTables. The query builder and the schema builder put the table prefix on by themselves; a migration's raw SQL
 * (an ALTER TABLE `charge_winners`, an information_schema lookup bound to 'package_rewards') names the bare table. Those bare names, and only
 * the ones the test lists, are pointed at the prefixed copy here, so the raw SQL works on the scratch table and never on the job's own table
 * of the same name.
 */
final class ScratchTablesConnection extends MySqlConnection
{
    /** @var list<string> */
    private array $bareNames = [];

    /** @param list<string> $names */
    public function pointingBareNamesAtTheScratch(array $names): static
    {
        $this->bareNames = array_values(array_unique($names));

        return $this;
    }

    protected function run($query, $bindings, Closure $callback)
    {
        if ($this->bareNames !== [] && is_string($query)) {
            $prefix = $this->getTablePrefix();
            $names = implode('|', array_map(fn (string $name) => preg_quote($name, '/'), $this->bareNames));
            $query = preg_replace('/`(' . $names . ')`/', '`' . $prefix . '$1`', $query);

            if (stripos($query, 'information_schema') !== false) {
                $bindings = array_map(fn ($value) => is_string($value) && in_array($value, $this->bareNames, true) ? $prefix . $value : $value, $bindings);
            }
        }

        return parent::run($query, $bindings, $callback);
    }
}
