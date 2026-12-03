<?php

namespace Modules\Mall\Tests\Feature;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * The store installs and is removed on its own: no code of it reads a class of the wallet or of the special id feature, and no
 * line of it says "special id". A feature that sells through the store (the special id) hangs its own pieces on the store's places.
 * The migrations are history (they ran on servers before the move) and are not read here.
 */
class MallNamesNoOtherFeatureTest extends TestCase
{
    public function test_no_code_of_the_store_names_the_wallet_or_the_special_id(): void
    {
        $root = base_path('Modules/Mall');
        $hits = [];

        foreach (File::allFiles($root) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = substr($path, strlen(str_replace('\\', '/', $root)) + 1);

            if (str_starts_with($relative, 'Tests/') || str_starts_with($relative, 'Database/') || str_starts_with($relative, 'Resources/i18n/')
                || str_starts_with($relative, 'deploy/') || in_array($relative, ['CHANGELOG.md', 'FEATURE.md', 'signature.json'], true)) {
                continue;
            }
            if (! in_array($file->getExtension(), ['php', 'json'], true)) {
                continue;
            }

            foreach (preg_split('/\R/', (string) file_get_contents($path)) as $n => $line) {
                if (preg_match('/special[ _-]?id|Modules\\\\(Wallet|SpecialId)\b/i', $line)) {
                    $hits[] = $relative . ':' . ($n + 1);
                }
            }
        }

        $this->assertSame([], $hits, 'the store names another feature');
    }

    /**
     * The one place the store meets Rewards: the product as a reward kind. The class that needs Rewards' interface is named by the provider only
     * inside a callAfterResolving on Rewards' registry (a server without Rewards never resolves it, so the class is never loaded), and by
     * nothing else: a second mention is a second way to make the store need Rewards.
     */
    public function test_the_store_names_rewards_only_to_register_its_product_kind_when_rewards_asks(): void
    {
        $root = str_replace('\\', '/', base_path('Modules/Mall'));
        $hits = [];

        foreach (File::allFiles($root) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            $relative = substr($path, strlen($root) + 1);
            if (str_starts_with($relative, 'Tests/') || str_starts_with($relative, 'Database/') || str_starts_with($relative, 'Resources/i18n/')
                || str_starts_with($relative, 'deploy/') || in_array($relative, ['CHANGELOG.md', 'FEATURE.md', 'signature.json'], true)
                || ! in_array($file->getExtension(), ['php', 'json'], true)) {
                continue;
            }
            foreach (preg_split('/\R/', (string) file_get_contents($path)) as $n => $line) {
                if (! preg_match('/Modules\\\\{1,2}Rewards\b/', $line)) {
                    continue;
                }
                $isTheLazyRegistration = $relative === 'Providers/MallServiceProvider.php' && str_contains($line, 'callAfterResolving(');
                if ($relative !== 'Services/WareKind.php' && ! $isTheLazyRegistration) {
                    $hits[] = $relative . ':' . ($n + 1);
                }
            }
        }

        $this->assertSame([], $hits, 'the store names Rewards outside the lazy registration of its product kind');
        $this->assertFileExists($root . '/Services/WareKind.php');
    }

    public function test_the_store_registers_its_parts_under_its_own_feature_name(): void
    {
        $hits = [];
        foreach (['Providers', 'Support'] as $dir) {
            foreach (File::allFiles(base_path("Modules/Mall/{$dir}")) as $file) {
                foreach (preg_split('/\R/', (string) file_get_contents($file->getPathname())) as $n => $line) {
                    if (preg_match("/'store'\s*[,)\]]/", $line)) {
                        $hits[] = $file->getFilename() . ':' . ($n + 1);
                    }
                }
            }
        }
        $this->assertSame([], $hits, "a registration owned by 'store': the feature is 'mall'");

        foreach (\App\Support\UserPayload::registered() as $key => $owner) {
            $this->assertNotSame('store', $owner, "user payload {$key} is owned by 'store'");
        }
        $this->assertSame('mall', \App\Support\UserPayload::registered()['worn_look_v2'] ?? null);
    }

    public function test_no_feature_names_the_retired_inventory_classes_calls_or_requires(): void
    {
        $hits = [];
        foreach (File::directories(base_path('Modules')) as $module) {
            foreach (File::allFiles($module) as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if (! in_array($file->getExtension(), ['php', 'json'], true) || $file->getFilename() === 'MallNamesNoOtherFeatureTest.php' || str_contains($path, '/vendor/')
                    || str_contains($path, '/Database/Migrations/') || str_ends_with($path, '/signature.json') || str_ends_with($path, '/legacy_names.php')) {
                    continue;
                }
                foreach (preg_split('/\R/', (string) file_get_contents($path)) as $n => $line) {
                    if (preg_match('/Modules\\\\{1,2}Inventory\b|[\'"]inventory[.@]/', $line)) {
                        $hits[] = basename($module) . '/' . $file->getFilename() . ':' . ($n + 1);
                    }
                }
            }
        }
        $this->assertSame([], $hits, 'the Inventory feature is gone: its classes are the store\'s now (Modules\\Mall\\...)');
    }
}
