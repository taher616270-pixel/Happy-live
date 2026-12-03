<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Features\FeatureRegistry;
use App\Support\Secrets\SecretInventory;
use Illuminate\Console\Command;

class FeatureClear extends Command
{
    protected $signature = 'feature:clear';

    protected $description = 'Remove the frozen feature registry (bootstrap/cache/features.php) and the secrets inventory verdict';

    public function handle(): int
    {
        $this->info(FeatureRegistry::make()->clear() ? 'Feature registry cache removed.' : 'No feature registry cache to remove.');
        $this->info(SecretInventory::clearCache() ? 'Secrets inventory cache removed.' : 'No secrets inventory cache to remove.');

        return self::SUCCESS;
    }
}
