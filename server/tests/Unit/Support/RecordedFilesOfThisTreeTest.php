<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use PHPUnit\Framework\TestCase;
use Tests\Concerns\RecordedFilesOfThisTree;

/**
 * A baseline or allowlist that names feature files is held to them only where the features are: the base on its own has no Modules folder.
 * A tree with a Modules folder is held to every recorded file, so a file that was fixed or removed still has to leave the list.
 */
final class RecordedFilesOfThisTreeTest extends TestCase
{
    public function test_a_tree_with_no_modules_folder_drops_the_feature_paths_and_a_tree_with_one_keeps_them(): void
    {
        $root = sys_get_temp_dir() . '/recorded-' . bin2hex(random_bytes(4));
        mkdir($root);
        try {
            $list = ['Modules/Gifts/A.php', 'database/migrations/b.php', 'app/C.php'];
            $this->assertSame(['database/migrations/b.php', 'app/C.php'], RecordedFilesOfThisTree::paths($list, $root));
            $this->assertSame(['app/y|ar|k' => '2026-12-31'], RecordedFilesOfThisTree::byPath(['app/y|ar|k' => '2026-12-31', 'Modules/Gifts/lang/ar.json|ar|k' => '2026-12-31'], $root));

            mkdir($root . '/Modules');
            $this->assertSame($list, RecordedFilesOfThisTree::paths($list, $root), 'Modules is there: every recorded file is still owed');
            $this->assertSame(['Modules/G/a' => 1], RecordedFilesOfThisTree::byPath(['Modules/G/a' => 1], $root));
        } finally {
            if (is_dir($root . '/Modules')) {
                rmdir($root . '/Modules');
            }
            rmdir($root);
        }
    }
}
