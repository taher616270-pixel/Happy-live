<?php

namespace Tests\Feature\Rewards;

use PHPUnit\Framework\TestCase;
use Tests\Support\RewardGrantScanner;

/**
 * A reward is given by the reward engine (App\Rewards\Rewards::give), or by a kind (a class that implements RewardKind: that is where the
 * item is really handed over). Nothing else may call the give-calls of the owners (CoinCredit, the badge/medal/ware calls, PackGrant, VipCommon,
 * a PrizeKind, the older granters): two ways to give the same prize is how a winner gets it twice, or never.
 *
 * tests/baselines/reward-grants-outside-engine.json lists the files that still do. It is a ratchet: it may only shrink. A file that is not on
 * it fails; a file on it that no longer gives rewards that way must leave it; and MAX below is the most it has ever held, so adding a file to the
 * list (instead of moving the file to the engine) fails too. `permanent` entries are money flows that are not rewards, each with its reason.
 */
final class NoRewardGrantOutsideEngineTest extends TestCase
{
    /** the size of the baseline when the engine was added: lower it when entries leave, never raise it */
    private const MAX = 22;

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_no_file_gives_a_reward_outside_the_engine_unless_the_baseline_names_it(): void
    {
        $found = $this->outsideTheEngine();
        $baseline = $this->baseline();

        $new = [];
        foreach ($found as $path => $patterns) {
            $allowed = $baseline[$path]['patterns'] ?? [];
            if (array_diff($patterns, $allowed) !== []) {
                $new[] = $path . ' (' . implode(',', array_diff($patterns, $allowed)) . ')';
            }
        }
        $this->assertSame([], $new, 'give the reward through App\Rewards\Rewards::give (or write a RewardKind); do not add to the baseline');
    }

    #[\PHPUnit\Framework\Attributes\Group('monorepo')]
    public function test_the_baseline_names_only_files_that_still_do_it(): void
    {
        $found = $this->outsideTheEngine();
        $stale = [];
        foreach ($this->baseline() as $path => $entry) {
            $gone = array_diff($entry['patterns'], $found[$path] ?? []);
            if ($gone !== []) {
                $stale[] = $path . ' (' . implode(',', $gone) . ')';
            }
        }
        $this->assertSame([], $stale, 'fixed: take it off the baseline and lower MAX');
    }

    public function test_the_baseline_never_grows_and_every_entry_says_why(): void
    {
        $baseline = $this->baseline();
        $this->assertLessThanOrEqual(self::MAX, count($baseline), 'the baseline may only shrink');
        foreach ($baseline as $path => $entry) {
            $this->assertContains($entry['kind'], ['pending', 'permanent'], $path);
            $this->assertNotSame('', trim((string) $entry['reason']), "$path has no reason");
            $this->assertNotSame([], $entry['patterns'], $path);
        }
        $this->assertGreaterThanOrEqual(1, count(array_filter($baseline, fn ($e) => $e['kind'] === 'permanent')));
    }

    public function test_the_scan_sees_a_call_through_an_alias_and_a_full_name_and_ignores_comments_and_strings(): void
    {
        $code = <<<'PHP'
<?php
use App\Services\Wallet\CoinCredit as Wallet;
use Modules\Mall\Support\PackGrant;
// CoinCredit::credit(1)
$s = "CoinCredit::credit(1)";
/* VipCommon::createUserVip() */
Wallet::credit(1, 2);
\Modules\Vip\Support\VipCommon::createUserVip(1);
PackGrant::addWareToUser(1);
FeatureCalls::call('wallet.credit_coins', null, 1);
FeatureCalls::call('something.else', 1);
$x = PrizeKinds::of('vip')->grant(1);
$y = PrizeKinds::of('vip')->label(1);
event(new \Modules\Achievement\Events\AchievementGranted(1));
app(RewardGrant::class)->for('vip');
PHP;

        $this->assertSame(
            ['coin_credit' => [7], 'vip_create' => [8], 'pack_grant' => [9], 'credit_call' => [10], 'prize_kind_grant' => [12], 'achievement_granted' => [14], 'reward_grant_for' => [15]],
            RewardGrantScanner::scan($code)
        );
    }

    public function test_a_class_that_implements_a_kind_is_the_engines_own_side(): void
    {
        $this->assertTrue(RewardGrantScanner::isKindFile('<?php use App\Rewards\Contracts\RewardKind; final class K implements RewardKind {}'));
        $this->assertTrue(RewardGrantScanner::isKindFile('<?php final class K implements \Modules\Rewards\Contracts\RewardKind, Other {}'));
        $this->assertFalse(RewardGrantScanner::isKindFile('<?php final class K implements Other { /* RewardKind */ }'));
    }

    /** @return array<string,list<string>> path => patterns, for every file under app/ and Modules/ that is not the engine's own side */
    private function outsideTheEngine(): array
    {
        $root = dirname(__DIR__, 3);
        $out = [];
        foreach (['app', 'Modules'] as $dir) {
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
            foreach ($it as $file) {
                if ($file->getExtension() !== 'php') {
                    continue;
                }
                $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($root) + 1));
                if (str_contains($path, '/Tests/') || str_contains($path, '/node_modules/') || str_starts_with($path, 'app/Rewards/') || str_starts_with($path, 'Modules/Wallet/')) {
                    continue;
                }
                $code = (string) file_get_contents($file->getPathname());
                $found = RewardGrantScanner::scan($code);
                if ($found === [] || RewardGrantScanner::isKindFile($code)) {
                    continue;
                }
                $out[$path] = array_keys($found);
                sort($out[$path]);
            }
        }
        ksort($out);

        return $out;
    }

    /** @return array<string,array{patterns:list<string>,kind:string,reason:string}> */
    private function baseline(): array
    {
        $json = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/baselines/reward-grants-outside-engine.json'), true, 512, JSON_THROW_ON_ERROR);

        return $json['files'];
    }
}
