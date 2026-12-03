<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureInstallRefused;
use App\Features\MigrationMover;
use Illuminate\Console\Command;

/**
 * Moves a feature's migrations from database/migrations into Modules/<X>/Database/Migrations (same name, same bytes,
 * git mv), so the "Ran" row of every database stays valid. Dry-run by default.
 */
class FeatureMoveMigrations extends Command
{
    protected $signature = 'feature:move-migrations {feature : module folder or slug}
        {--migration=* : migration name to move (repeatable, with or without .php)}
        {--table=* : move every migration that creates or alters this table (repeatable)}
        {--apply : actually move (default is a dry-run plan)}';

    protected $description = 'Move a feature\'s migrations into its module folder, same name and same bytes (dry-run unless --apply)';

    public function handle(): int
    {
        $mover = app()->bound(MigrationMover::class) ? app(MigrationMover::class) : new MigrationMover(base_path());
        $plan = $mover->plan((string) $this->argument('feature'), (array) $this->option('migration'), (array) $this->option('table'));

        foreach ($plan['moves'] as $name => $m) {
            $this->line($m['duplicate']
                ? "drop  {$name}  (identical copy already in Modules/{$plan['module']}/Database/Migrations)"
                : "move  {$name}  ->  Modules/{$plan['module']}/Database/Migrations/{$name}.php");
        }
        foreach ($plan['errors'] as $e) {
            $this->error($e);
        }
        if ($plan['errors'] !== []) {
            return self::FAILURE;
        }
        if (! $this->option('apply')) {
            $this->info('Dry-run only. Re-run with --apply to move ' . count($plan['moves']) . ' file(s).');

            return self::SUCCESS;
        }

        try {
            $done = $mover->apply($plan);
        } catch (FeatureInstallRefused $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('moved ' . count($done) . ' migration(s); names and bytes unchanged, so migrations rows stay Ran.');

        return self::SUCCESS;
    }
}
