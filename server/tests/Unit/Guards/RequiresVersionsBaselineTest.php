<?php

declare(strict_types=1);

namespace Tests\Unit\Guards;

use App\Features\RequiresVersions;
use PHPUnit\Framework\TestCase;

/**
 * The list of `requires` version violations that existed when the check was added (app/Features/requires-known-violations.json) only shrinks, and a tree
 * with a violation that is not on it does not pass: this reads the real Modules feature.json files.
 */
final class RequiresVersionsBaselineTest extends TestCase
{
    /** @return array<string,array> slug => manifest */
    private function tree(): array
    {
        $m = [];
        foreach (glob(dirname(__DIR__, 3) . '/Modules/*/feature.json') ?: [] as $f) {
            $j = json_decode((string) file_get_contents($f), true);
            if (is_array($j) && is_string($j['slug'] ?? null)) {
                $m[$j['slug']] = $j;
            }
        }

        return $m;
    }

    public function test_no_feature_of_the_tree_has_a_version_constraint_that_is_neither_met_nor_on_the_known_list(): void
    {
        $tree = $this->tree();
        $versions = RequiresVersions::versionsOf($tree);
        $new = [];
        foreach ($tree as $slug => $m) {
            array_push($new, ...RequiresVersions::problems($slug, $m, $versions)['errors']);
        }

        $this->assertSame([], $new, "a requires constraint the feature on disk does not meet:\n" . implode("\n", $new));
    }

    public function test_an_entry_of_the_list_that_is_fixed_is_deleted_from_it(): void
    {
        $tree = $this->tree();
        $versions = RequiresVersions::versionsOf($tree);
        $stale = [];
        foreach (RequiresVersions::known() as $k) {
            $m = $tree[$k['feature']] ?? null;
            if ($m === null) {
                continue;
            }
            $still = array_filter(RequiresVersions::unmet($k['feature'], $m, $versions), fn (array $u): bool => $u['requires'] === $k['requires']);
            if ($still === []) {
                $stale[] = "{$k['feature']} {$k['requires']}";
            }
        }

        $this->assertSame([], $stale, 'fixed but still listed: delete the entry from app/Features/requires-known-violations.json');
    }

    public function test_the_list_names_only_what_it_was_made_for_and_never_grows(): void
    {
        $listed = array_map(fn (array $k): string => $k['feature'] . ' ' . $k['requires'], RequiresVersions::known());

        $this->assertLessThanOrEqual(8, count($listed), 'The list of known requires violations grew. Adding to this list needs a reviewer\'s approval (إضافة لهذه القايمة تحتاج موافقة مراجعة): fix the constraint of the feature instead.');
        $this->assertSame([], array_diff($listed, [
            'badges mall@^1', 'events mall@^1', 'host_level mall@^1', 'milestones mall@^1',
            'pk_event mall@^1', 'role_rewards mall@^1', 'room_backgrounds mall@^1', 'room_boom mall@^1',
        ]), 'A line was added to app/Features/requires-known-violations.json. Adding to this list needs a reviewer\'s approval (إضافة لهذه القايمة تحتاج موافقة مراجعة): fix the constraint of the feature instead.');
    }
}
