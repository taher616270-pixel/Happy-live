<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Support\FeatureSwitch;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * AccountForfeiters knows a feature that declares account_settlers (feature.json) is installed here by its tables: a delete is refused when a declared
 * feature has (any of) its tables and no settler is registered. A declaration none of whose tables exists in a feature that IS installed (loaded, switched on)
 * would make that guard silent for a feature that keeps balances. So every installed declared feature has at least one of its tables. A feature that is switched off
 * or not installed here is skipped: its tables may not be there yet, and the guard does not treat it as installed either.
 */
final class DeclaredSettlerTablesExistTest extends TestCase
{
    /**
     * @param array<string,array> $manifests slug => manifest
     * @param callable(string):bool $installed is this feature installed here (loaded and switched on)
     * @param callable(string):bool $tableExists
     * @return list<string> the installed declared features none of whose tables exist
     */
    public static function silentDeclarations(array $manifests, callable $installed, callable $tableExists): array
    {
        $bad = [];
        foreach ($manifests as $slug => $m) {
            if (! is_array($m['account_settlers'] ?? null) || $m['account_settlers'] === [] || ! $installed((string) $slug)) {
                continue;
            }
            $tables = array_values(array_filter((array) ($m['slots']['data']['tables'] ?? []), 'is_string'));
            if ($tables === [] || array_filter($tables, $tableExists) === []) {
                $bad[] = (string) $slug;
            }
        }
        sort($bad);

        return $bad;
    }

    public function test_every_installed_feature_that_declares_settlers_has_its_tables(): void
    {
        $this->assertSame([], self::silentDeclarations(FeatureSwitch::manifests(), fn (string $slug) => FeatureSwitch::isOn($slug), fn (string $t) => Schema::hasTable($t)), 'the declaration would never refuse a delete: list the feature\'s real tables in slots.data.tables');
    }

    public function test_the_check_catches_an_installed_declaration_without_tables_and_skips_a_closed_or_missing_feature(): void
    {
        $manifests = [
            'zz_gone' => ['account_settlers' => ['user'], 'slots' => ['data' => ['tables' => ['zz_no_such_table']]]],
            'zz_empty' => ['account_settlers' => ['user'], 'slots' => ['data' => ['tables' => []]]],
            'zz_fine' => ['account_settlers' => ['user'], 'slots' => ['data' => ['tables' => ['zz_no_such_table', 'users']]]],
            'zz_closed' => ['account_settlers' => ['user'], 'slots' => ['data' => ['tables' => ['zz_no_such_table']]]],
            'zz_declares_nothing' => ['slots' => ['data' => ['tables' => ['zz_no_such_table']]]],
        ];
        $exists = fn (string $t) => Schema::hasTable($t);

        $this->assertSame(['zz_empty', 'zz_gone'], self::silentDeclarations($manifests, fn (string $slug) => $slug !== 'zz_closed', $exists));
        $this->assertSame(['zz_closed', 'zz_empty', 'zz_gone'], self::silentDeclarations($manifests, fn (string $slug) => true, $exists), 'installed, it would be caught');
    }
}
