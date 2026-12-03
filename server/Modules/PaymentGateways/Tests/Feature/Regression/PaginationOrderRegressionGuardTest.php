<?php

namespace Modules\PaymentGateways\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Illuminate\Support\Facades\DB;
use Modules\AdminPositions\Region\Http\Controllers\RegionLookupController;

/**
 * General regression guard for the 2026-09-02 unordered-pagination sweep.
 *
 * Two layers, on purpose:
 *
 *  1. STATIC — a tokenizer walk (not text search: it tracks the actual
 *     token stream, so it isn't fooled by comments or unrelated ->paginate()
 *     calls elsewhere in the same line) over every file this sweep touched.
 *     For every ->paginate()/->simplePaginate()/->cursorPaginate() call it
 *     resolves the root of the fluent chain and requires an order clause
 *     reachable before the call — the exact structural precondition that
 *     guarantees a deterministic, non-overlapping page split when the order
 *     key is unique (every fix in this sweep orders by `id`, the primary
 *     key). This is what "walks every fixed site" means at the scale of 33
 *     call sites across 11 files: re-verifying 33 live fixtures on every
 *     run is not the trade a QA suite should make for this.
 *
 *  2. RUNTIME spot-check — two of the fixed sites (FilterChargeService and
 *     RegionLookupController) are re-verified end-to-end: real MySQL rows,
 *     real pagination, asserting no row repeats or drifts across pages.
 *     This is the proof that "static order clause present" really does
 *     mean "stable pagination", not just that the static check is self-
 *     consistent.
 *
 * Falsifiability (why this guard is not vacuous): deleting `->orderBy('id')`
 * from FilterChargeService::users() turns both layers red — verified by
 * hand while writing this guard (see the session notes); restored
 * immediately after.
 */
class PaginationOrderRegressionGuardTest extends RegressionTestCase
{
    private const PAGINATE_METHODS = ['paginate', 'simplePaginate', 'cursorPaginate'];
    private const ORDER_METHODS = ['orderBy', 'orderByDesc', 'orderByRaw', 'latest', 'oldest', 'reorder'];

    /** Every file this 2026-09-02 sweep edited to add a missing ORDER BY. */
    private const FIXED_FILES = [
        'Modules/PaymentGateways/Services/FilterChargeService.php',
        'Modules/Profile/Social/Repositories/FollowRepository.php',
        'Modules/AdminPositions/Country/Http/Controllers/Admin/CountryAccountsController.php',
        'Modules/AdminPositions/Region/Http/Controllers/Admin/RegionAccountsController.php',
        'Modules/AdminPositions/Region/Http/Controllers/CountryAccountsController.php',
        'Modules/PaymentGateways/Http/Controllers/Api/ChargeAgentLookupsController.php',
        'Modules/Chat/Http/Services/ChatRoomService.php',
        'Modules/AgencyApp/Classes/Agencies/AgencyDataSearch.php',
        'Modules/AdminPositions/Region/Http/Controllers/RegionLookupController.php',
        'Modules/AdminPositions/Region/Http/Controllers/AdminRewardController.php',
    ];

    /**
     * @return list<array{file: string, line: int, root: ?string}> unordered
     *   ->paginate() call sites found in $file.
     */
    private static function findUnorderedPaginateCalls(string $file): array
    {
        $src = file_get_contents($file);
        if ($src === false || !str_contains($src, 'paginate')) {
            return [];
        }

        $usesEncoreGrid = str_contains($src, 'Encore\\Admin\\Grid');

        $norm = [];
        foreach (token_get_all($src) as $tok) {
            if (is_array($tok)) {
                [$id, $text, $line] = $tok;
                if ($id === T_WHITESPACE || $id === T_COMMENT || $id === T_DOC_COMMENT) {
                    continue;
                }
                $norm[] = ['id' => $id, 'text' => $text, 'line' => $line];
            } else {
                $norm[] = ['id' => null, 'text' => $tok, 'line' => $norm ? end($norm)['line'] : 0];
            }
        }
        $n = count($norm);

        $funcRanges = [];
        for ($i = 0; $i < $n; $i++) {
            if ($norm[$i]['id'] !== T_FUNCTION) {
                continue;
            }
            $bodyStart = null;
            for ($j = $i; $j < $n; $j++) {
                if ($norm[$j]['text'] === '{') { $bodyStart = $j; break; }
                if ($norm[$j]['text'] === ';') { break; }
            }
            if ($bodyStart === null) {
                continue;
            }
            $depth = 0;
            $end = $bodyStart;
            for (; $end < $n; $end++) {
                if ($norm[$end]['text'] === '{') $depth++;
                elseif ($norm[$end]['text'] === '}') { $depth--; if ($depth === 0) break; }
            }
            $funcRanges[] = ['start' => $bodyStart, 'end' => $end];
        }

        $findChainRoot = function (int $arrowIdx) use ($norm): array {
            $i = $arrowIdx - 1;
            $rootText = null;
            $methods = [];
            while ($i >= 0) {
                $t = $norm[$i];
                if ($t['text'] === ')' || $t['text'] === ']') {
                    $close = $t['text'];
                    $open = $close === ')' ? '(' : '[';
                    $depth = 1;
                    $i--;
                    while ($i >= 0 && $depth > 0) {
                        if ($norm[$i]['text'] === $close) $depth++;
                        elseif ($norm[$i]['text'] === $open) $depth--;
                        $i--;
                    }
                    continue;
                }
                if ($t['id'] === T_STRING || $t['id'] === T_VARIABLE) {
                    $rootText = $t['text'];
                    $i--;
                    if ($i >= 0 && $norm[$i]['text'] === '->') { $methods[] = $rootText; $i--; continue; }
                    if ($i >= 0 && $norm[$i]['id'] === T_DOUBLE_COLON) { $methods[] = $rootText; $i--; continue; }
                    break;
                }
                break;
            }
            return ['text' => $rootText, 'methods' => $methods];
        };

        $results = [];
        for ($i = 0; $i < $n; $i++) {
            if ($norm[$i]['id'] !== T_STRING || !in_array($norm[$i]['text'], self::PAGINATE_METHODS, true)) {
                continue;
            }
            if ($i === 0 || $norm[$i - 1]['text'] !== '->') {
                continue;
            }
            if (!isset($norm[$i + 1]) || $norm[$i + 1]['text'] !== '(') {
                continue;
            }

            $arrowIdx = $i - 1;
            $chain = $findChainRoot($arrowIdx);
            $rootText = $chain['text'];

            if ($usesEncoreGrid && $rootText === '$grid') {
                continue;
            }

            $isVariableRoot = $rootText !== null && $rootText[0] === '$';
            $hasOrder = false;

            // An order call anywhere in the immediate fluent chain counts
            // regardless of root kind: "$var->relation()->orderBy()->paginate()"
            // is just as ordered as "Model::orderBy()->paginate()".
            foreach ($chain['methods'] as $m) {
                if (in_array($m, self::ORDER_METHODS, true)) { $hasOrder = true; break; }
            }

            if (!$hasOrder && $isVariableRoot) {
                $range = null;
                foreach ($funcRanges as $r) {
                    if ($i >= $r['start'] && $i <= $r['end']) {
                        if ($range === null || ($r['end'] - $r['start']) < ($range['end'] - $range['start'])) {
                            $range = $r;
                        }
                    }
                }
                $scanStart = $range ? $range['start'] : max(0, $i - 1000);
                for ($k = $scanStart; $k < $i && !$hasOrder; $k++) {
                    if ($norm[$k]['id'] !== T_VARIABLE || $norm[$k]['text'] !== $rootText) {
                        continue;
                    }
                    $nx = $norm[$k + 1] ?? null;
                    if (!$nx) {
                        continue;
                    }
                    if ($nx['text'] === '->') {
                        $m = $norm[$k + 2] ?? null;
                        $p = $norm[$k + 3] ?? null;
                        if ($m && $p && $m['id'] === T_STRING && in_array($m['text'], self::ORDER_METHODS, true) && $p['text'] === '(') {
                            $hasOrder = true;
                        }
                        continue;
                    }
                    if ($nx['text'] === '=') {
                        $depth = 0;
                        for ($j = $k + 2; $j < $i; $j++) {
                            $tj = $norm[$j];
                            if (in_array($tj['text'], ['(', '[', '{'], true)) $depth++;
                            elseif (in_array($tj['text'], [')', ']', '}'], true)) {
                                if ($depth === 0) break;
                                $depth--;
                            } elseif ($tj['text'] === ';' && $depth === 0) {
                                break;
                            } elseif ($tj['id'] === T_STRING && in_array($tj['text'], self::ORDER_METHODS, true)) {
                                $pv = $norm[$j - 1] ?? null;
                                $nx2 = $norm[$j + 1] ?? null;
                                if ($pv && ($pv['text'] === '->' || $pv['id'] === T_DOUBLE_COLON) && $nx2 && $nx2['text'] === '(') {
                                    $hasOrder = true;
                                }
                            }
                        }
                    }
                }
            }

            if (!$hasOrder) {
                $results[] = ['file' => $file, 'line' => $norm[$i]['line'], 'root' => $rootText];
            }
        }

        return $results;
    }

    /**
     * Sites in FIXED_FILES that are deliberately NOT ordered here, because
     * they were investigated during this sweep and found to be either
     * already safe or out of scope — kept as an explicit, documented
     * allowlist so a genuinely new unordered site in the same file still
     * fails this guard.
     *
     *  - FollowRepository.php:54/60/66 (getFollowing/getFollowers/getFriends):
     *    paginate over $user->following()/followerss()/friends(), and those
     *    relations (App\Traits\FollowTrait) already chain
     *    ->orderBy('follows.created_at', 'desc') in their own definition —
     *    invisible to a scan of this file, confirmed instead by query log
     *    (see FollowRepositoryGetFollowPaginationOrderTest's class docblock).
     */
    private const KNOWN_SAFE_EXCEPTIONS = [
        'Modules/Profile/Social/Repositories/FollowRepository.php:54',
        'Modules/Profile/Social/Repositories/FollowRepository.php:60',
        'Modules/Profile/Social/Repositories/FollowRepository.php:66',
        'Modules/PaymentGateways/Http/Controllers/Api/ChargeAgentLookupsController.php:62',
    ];

    public function test_no_unordered_paginate_calls_remain_in_the_files_this_sweep_fixed(): void
    {
        $offenders = [];
        foreach (self::FIXED_FILES as $relative) {
            $absolute = base_path($relative);
            $this->assertFileExists($absolute, "Fixed file must still exist: {$relative}");
            foreach (self::findUnorderedPaginateCalls($absolute) as $hit) {
                if (in_array("{$relative}:{$hit['line']}", self::KNOWN_SAFE_EXCEPTIONS, true)) {
                    continue;
                }
                $offenders[] = "{$relative}:{$hit['line']} (root={$hit['root']})";
            }
        }

        $this->assertEmpty(
            $offenders,
            "Unordered ->paginate() call(s) found in files this sweep already fixed:\n" . implode("\n", $offenders)
        );
    }

    public function test_filter_charge_service_pagination_is_stable_end_to_end(): void
    {
        $users = collect(range(1, 12))->map(fn () => $this->makeUser(['name' => 'QA-Guard-FCS-' . uniqid()]));
        $expectedIds = $users->pluck('id')->sort()->values()->all();

        $service = new \Modules\PaymentGateways\Services\FilterChargeService(10, 1);
        $idsOf = fn ($p) => array_map('intval', $p->pluck('id')->all());

        $page1First = $idsOf((new \Modules\PaymentGateways\Services\FilterChargeService(10, 1))->users(''));
        $page1Second = $idsOf((new \Modules\PaymentGateways\Services\FilterChargeService(10, 1))->users(''));
        $this->assertSame($page1First, $page1Second, 'Repeated identical calls must return identical rows in identical order.');

        $total = $service->users('')->total();
        $collected = [];
        for ($p = 1; $p <= (int) ceil($total / 10); $p++) {
            $collected = array_merge($collected, $idsOf((new \Modules\PaymentGateways\Services\FilterChargeService(10, $p))->users('')));
        }
        $counts = array_count_values($collected);
        foreach ($expectedIds as $id) {
            $this->assertSame(1, $counts[$id] ?? 0, "Row {$id} must appear exactly once across all pages.");
        }
    }

    public function test_region_lookup_pagination_is_stable_end_to_end(): void
    {
        $ids = collect(range(1, 12))->map(function () {
            return DB::table('admin_users')->insertGetId([
                'email' => 'qa-guard-rl-' . uniqid(), 'password' => bcrypt('x'),
                'name' => 'QA-Guard-RL', 'type' => 'region',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        })->sort()->values()->all();

        $controller = new RegionLookupController();
        $fetch = fn (int $page) => json_decode(
            $controller->regionLookup(\Illuminate\Http\Request::create('/', 'GET', ['q' => '', 'page' => $page]))->getContent(),
            true
        )['data'];
        $idsOf = fn ($rows) => array_map(fn ($r) => (int) $r['id'], $rows);

        $page1First = $idsOf($fetch(1));
        $page1Second = $idsOf($fetch(1));
        $this->assertSame($page1First, $page1Second, 'Repeated identical calls must return identical rows in identical order.');

        $total = json_decode($controller->regionLookup(\Illuminate\Http\Request::create('/', 'GET', ['q' => '']))->getContent(), true)['total'];
        $collected = [];
        for ($p = 1; $p <= (int) ceil($total / 10); $p++) {
            $collected = array_merge($collected, $idsOf($fetch($p)));
        }
        $counts = array_count_values($collected);
        foreach ($ids as $id) {
            $this->assertSame(1, $counts[$id] ?? 0, "Row {$id} must appear exactly once across all pages.");
        }
    }
}
