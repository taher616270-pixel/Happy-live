<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\ErrorsSpec;
use App\Features\FeatureRegistry;
use App\Features\FeatureValidator;
use Illuminate\Console\Command;
use JsonException;

/**
 * Static validation of feature.json (identity, slots, naming, translations, folder rules).
 * Reads files only - it never boots a module and never touches the database.
 */
class FeatureValidate extends Command
{
    protected $signature = 'feature:validate {feature? : slug or module folder} {--all : validate every Modules/*/feature.json, enabled or not} {--json : machine-readable output}';

    protected $description = 'Validate feature.json against the contract (schema, naming, translations, folder rules)';

    public function handle(): int
    {
        $modules = base_path('Modules');
        $wanted = $this->argument('feature');
        if (! $wanted && ! $this->option('all')) {
            $this->error('Give a slug or a module folder, or use --all.');

            return self::INVALID;
        }

        $report = [];
        $manifests = [];
        $total = 0;
        foreach ($this->candidates($modules) as $dir) {
            $file = "{$modules}/{$dir}/feature.json";
            try {
                $m = json_decode((string) file_get_contents($file), true, 64, JSON_THROW_ON_ERROR);
            } catch (JsonException $e) {
                $m = null;
                $violations = [['code' => 'invalid_json', 'path' => 'feature.json', 'message' => $e->getMessage()]];
            }
            if (is_array($m)) {
                $manifests[$dir] = $m;
            }
            if ($m !== null) {
                if ($wanted && $dir !== $wanted && ($m['slug'] ?? null) !== $wanted) {
                    continue;
                }
                $violations = is_array($m) ? (new FeatureValidator("{$modules}/{$dir}"))->validate($m) : [['code' => 'not_object', 'path' => '', 'message' => 'feature.json must be a JSON object']];
            } elseif ($wanted && $dir !== $wanted) {
                continue;
            }
            $report[$dir] = $violations;
            $total += count($violations);
        }

        // an error code declared by two features is refused (sub-add-ons share their parent's slug prefix)
        foreach (ErrorsSpec::duplicates($manifests) as $code => $dirs) {
            foreach ($dirs as $dir) {
                if (isset($report[$dir])) {
                    $report[$dir][] = ['code' => 'error_code_duplicate', 'path' => 'slots.errors', 'message' => "error code '{$code}' is also declared by " . implode(', ', array_diff($dirs, [$dir]))];
                    $total++;
                }
            }
        }

        if ($wanted && $report === []) {
            $this->error("No feature.json found for '{$wanted}'.");

            return self::FAILURE;
        }
        // identity problems the registry already knows (for the enabled modules)
        $registry = FeatureRegistry::make()->refresh();
        $failed = $registry->failed() + (new \App\Features\PanelScreensRegistrar($registry))->conflicts();

        if ($this->option('json')) {
            $this->line(json_encode(['violations' => $report, 'registry_failed' => $failed], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        } else {
            foreach ($report as $dir => $violations) {
                $this->line(($violations ? '<fg=red>FAIL</>' : '<fg=green>OK</>') . "  {$dir}");
                foreach ($violations as $x) {
                    $this->line("      [{$x['code']}] {$x['path']}: {$x['message']}");
                }
            }
            foreach ($failed as $module => $reason) {
                $this->line("<fg=yellow>registry:</> {$module} - {$reason}");
            }
        }

        $relevant = $wanted ? array_intersect_key($failed, $report) : $failed;

        return ($total > 0 || $relevant !== []) ? self::FAILURE : self::SUCCESS;
    }

    /** @return string[] module folders that have a feature.json */
    private function candidates(string $modules): array
    {
        $out = [];
        foreach (is_dir($modules) ? (scandir($modules) ?: []) : [] as $d) {
            if ($d !== '.' && $d !== '..' && is_file("{$modules}/{$d}/feature.json")) {
                $out[] = $d;
            }
        }
        sort($out, SORT_STRING);

        return $out;
    }
}
