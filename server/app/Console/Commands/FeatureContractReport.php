<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureContract;
use App\Features\FeatureRegistry;
use App\Features\PanelScreensRegistrar;
use Illuminate\Console\Command;

/**
 * What every feature gives the base, item by item, from its files (docs/FEATURE-CONTRACT.md). Reads files only.
 * Exit 1 when a REQUIRED item is missing - the same rule feature:validate and the install enforce.
 */
class FeatureContractReport extends Command
{
    protected $signature = 'feature:contract {feature? : slug or module folder} {--all : every Modules/*/feature.json} {--json : machine-readable output} {--app-repo= : the app repository checkout: adds the ui_kit_app row (the app side, a gate at signing) from the app guard} {--owners= : JSON file {"<module folder or slug>": "<owner>"} to group the gaps by owner}';

    protected $description = 'Report, per feature, which contract items exist, are missing or do not apply (required gaps fail)';

    public function handle(): int
    {
        $wanted = $this->argument('feature');
        if (! $wanted && ! $this->option('all')) {
            $this->error('Give a slug or a module folder, or use --all.');

            return self::INVALID;
        }
        $contract = new FeatureContract(base_path('Modules'), base_path(), (string) ($this->option('app-repo') ?: (getenv('APP_REPO_PATH') ?: '')) ?: null);
        $owners = [];
        if (is_string($this->option('owners')) && $this->option('owners') !== '') {
            $owners = (array) json_decode((string) @file_get_contents((string) $this->option('owners')), true);
        }
        $rows = [];
        foreach ($contract->dirs() as $dir) {
            $r = $contract->inspect($dir);
            if ($wanted && $dir !== $wanted && $r['slug'] !== $wanted) {
                continue;
            }
            $r['owner'] = (string) ($owners[$dir] ?? $owners[$r['slug']] ?? '');
            $r['required_missing'] = array_sum(array_map(fn ($i) => $i['required'] ? count($i['findings']) : 0, $r['items']));
            $rows[] = $r;
        }
        if ($wanted && $rows === []) {
            $this->error("No feature.json found for '{$wanted}'.");

            return self::FAILURE;
        }
        $failing = array_values(array_filter($rows, fn ($r) => $r['required_missing'] > 0));
        // the enabled features together: a feature compose() drops (a screen id another feature or the base has) loses every portal route
        $conflicts = (new PanelScreensRegistrar(FeatureRegistry::make()))->conflicts();
        if ($wanted) {
            $names = array_merge(array_column($rows, 'slug'), array_column($rows, 'dir'));
            $conflicts = array_filter($conflicts, function (string $why, string $slug) use ($names) {
                foreach ($names as $name) {
                    if ($slug === $name || str_contains($why, "'{$name}'")) {
                        return true;
                    }
                }

                return false;
            }, ARRAY_FILTER_USE_BOTH);
        }

        if ($this->option('json')) {
            $this->line(json_encode([
                'features' => count($rows), 'failing' => count($failing),
                'by_item' => $this->byItem($rows), 'screen_id_conflicts' => $conflicts, 'rows' => $rows,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
        } else {
            foreach ($rows as $r) {
                $this->line(($r['required_missing'] > 0 ? '<fg=red>FAIL</>' : '<fg=green>OK</>') . "  {$r['dir']} ({$r['slug']})" . ($r['owner'] !== '' ? "  owner: {$r['owner']}" : ''));
                $table = [];
                foreach ($r['items'] as $id => $it) {
                    $table[] = [$id, $it['required'] ? 'required' : ($id === 'ui_kit_app' ? 'at signing' : 'optional'), $it['status'], $it['count'], count($it['findings'])];
                }
                $this->table(['item', 'level', 'status', 'checked', 'gaps'], $table);
                foreach ($r['items'] as $id => $it) {
                    foreach ($it['findings'] as $f) {
                        $this->line(($it['required'] ? '  <fg=red>[' : '  <fg=yellow>[') . "{$id}]</> {$f['file']}" . ($f['line'] > 0 ? ":{$f['line']}" : '') . " - {$f['message']}");
                    }
                }
            }
            foreach ($conflicts as $slug => $why) {
                $this->line("<fg=red>FAIL</>  panel_screens of {$slug}: {$why}");
            }
            $this->line(sprintf('%d features, %d fail a required item.', count($rows), count($failing) + count($conflicts)));
        }

        return self::exitCode($failing, $conflicts);
    }

    /** a required gap OR a feature whose screens are dropped fails the command */
    public static function exitCode(array $failing, array $conflicts): int
    {
        return ($failing === [] && $conflicts === []) ? self::SUCCESS : self::FAILURE;
    }

    /** @return array<string,array{required:bool,features:int,gaps:int}> */
    private function byItem(array $rows): array
    {
        $out = [];
        foreach (FeatureContract::ITEMS as $id => [$req]) {
            $out[$id] = ['required' => $req, 'features' => 0, 'gaps' => 0];
        }
        foreach ($rows as $r) {
            foreach ($r['items'] as $id => $it) {
                if ($it['findings'] !== []) {
                    $out[$id]['features']++;
                    $out[$id]['gaps'] += count($it['findings']);
                }
            }
        }

        return $out;
    }
}
