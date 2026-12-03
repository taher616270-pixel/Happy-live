<?php

declare(strict_types=1);

namespace Modules\Chat\Tests\Support;

trait SetsAsideTheFeatureCache
{
    private ?string $featureCacheAside = null;

    protected function setAsideTheFeatureCache(): void
    {
        $file = base_path('bootstrap/cache/features.php');
        if (is_file($file)) {
            $this->featureCacheAside = (string) file_get_contents($file);
            unlink($file);
        }
    }

    protected function putTheFeatureCacheBack(): void
    {
        $file = base_path('bootstrap/cache/features.php');
        if ($this->featureCacheAside !== null) {
            file_put_contents($file, $this->featureCacheAside);
            $this->featureCacheAside = null;
        }
    }
}
