<?php

namespace Tests\Support;

/**
 * Finds the places that give a reward without the reward engine (App\Rewards\Rewards), by TOKENS, not by grep: a comment or a string that
 * says the call does not count, and `use X as Y` / a fully qualified name does (a grep that only knew the short name has been fooled by an alias
 * before). A finding is `pattern => lines`.
 *
 * Patterns: coin_credit (CoinCredit::credit*), credit_call / badge_call / medal_call / ware_call (FeatureCalls::call of the four give-calls),
 * prize_kind_grant (PrizeKinds::of(...)->grant), pack_grant (PackGrant::add*WareToUser / removeEventsWareFromUser), vip_create
 * (VipCommon::createUserVip), user_badge_write (UserBadge::create|insert|updateOrCreate), achievement_granted (new AchievementGranted),
 * reward_grant_for (RewardGrant::class ... ->for(), the older granters).
 */
final class RewardGrantScanner
{
    private const STATIC_CALLS = [
        'CoinCredit' => ['credit' => 'coin_credit', 'creditWithReceipt' => 'coin_credit', 'creditIfPositive' => 'coin_credit'],
        'PackGrant' => ['addWareToUser' => 'pack_grant', 'addEvintsWareToUser' => 'pack_grant', 'removeEventsWareFromUser' => 'pack_grant'],
        'VipCommon' => ['createUserVip' => 'vip_create'],
        'UserBadge' => ['create' => 'user_badge_write', 'insert' => 'user_badge_write', 'updateOrCreate' => 'user_badge_write'],
    ];

    private const FEATURE_CALLS = [
        'wallet.credit_coins' => 'credit_call',
        'badge.grant' => 'badge_call',
        'medals.grant' => 'medal_call',
        'wares.grant' => 'ware_call',
    ];

    /** classes whose files are the engine's own side: a file that implements one of these is a kind or a granter, the place a grant is MEANT to be */
    private const KIND_INTERFACES = ['RewardKind', 'RevocableKind', 'LocalizedRewardKind', 'CostedKind', 'RewardGranter', 'PrizeKind'];

    /**
     * @return array<string,list<int>> pattern => lines
     */
    public static function scan(string $code): array
    {
        $tokens = array_values(array_filter(token_get_all($code), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $aliases = self::imports($tokens);
        $found = [];
        $n = count($tokens);
        for ($i = 0; $i < $n; $i++) {
            $t = $tokens[$i];
            if (! is_array($t)) {
                continue;
            }
            if (self::isName($t)) {
                $class = self::last(self::resolve($t[1], $aliases));
                $next = $tokens[$i + 1] ?? null;
                $method = $tokens[$i + 2] ?? null;
                if ($next === null || ! is_array($next) || $next[0] !== T_DOUBLE_COLON || ! is_array($method)) {
                    continue;
                }
                if (isset(self::STATIC_CALLS[$class][$method[1]]) && ($tokens[$i + 3] ?? null) === '(') {
                    $found[self::STATIC_CALLS[$class][$method[1]]][] = $t[2];
                }
                if ($class === 'FeatureCalls' && $method[1] === 'call' && ($tokens[$i + 3] ?? null) === '(' && is_array($arg = $tokens[$i + 4] ?? null) && $arg[0] === T_CONSTANT_ENCAPSED_STRING) {
                    $name = trim($arg[1], '\'"');
                    if (isset(self::FEATURE_CALLS[$name])) {
                        $found[self::FEATURE_CALLS[$name]][] = $t[2];
                    }
                }
                if ($class === 'PrizeKinds' && $method[1] === 'of' && ($tokens[$i + 3] ?? null) === '(') {
                    $close = self::closing($tokens, $i + 3);
                    if ($close !== null && is_array($arrow = $tokens[$close + 1] ?? null) && $arrow[0] === T_OBJECT_OPERATOR && is_array($m = $tokens[$close + 2] ?? null) && $m[1] === 'grant') {
                        $found['prize_kind_grant'][] = $t[2];
                    }
                }
                if ($class === 'RewardGrant' && $method[1] === 'class' && ($tokens[$i + 3] ?? null) === ')' && is_array($arrow = $tokens[$i + 4] ?? null) && $arrow[0] === T_OBJECT_OPERATOR && is_array($m = $tokens[$i + 5] ?? null) && $m[1] === 'for') {
                    $found['reward_grant_for'][] = $t[2];
                }
            }
            if ($t[0] === T_NEW && is_array($name = $tokens[$i + 1] ?? null) && self::isName($name) && self::last(self::resolve($name[1], $aliases)) === 'AchievementGranted') {
                $found['achievement_granted'][] = $t[2];
            }
        }

        return $found;
    }

    /** does this file declare a class that implements a kind or a granter: the engine's own side */
    public static function isKindFile(string $code): bool
    {
        $tokens = array_values(array_filter(token_get_all($code), fn ($t) => ! is_array($t) || ! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)));
        $aliases = self::imports($tokens);
        foreach ($tokens as $i => $t) {
            if (is_array($t) && $t[0] === T_IMPLEMENTS) {
                for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j] !== '{'; $j++) {
                    if (is_array($tokens[$j]) && self::isName($tokens[$j]) && in_array(self::last(self::resolve($tokens[$j][1], $aliases)), self::KIND_INTERFACES, true)) {
                        return true;
                    }
                }
            }
            if (is_array($t) && $t[0] === T_EXTENDS) {
                for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j] !== '{' && ! (is_array($tokens[$j]) && $tokens[$j][0] === T_IMPLEMENTS); $j++) {
                    if (is_array($tokens[$j]) && self::isName($tokens[$j]) && in_array(self::last(self::resolve($tokens[$j][1], $aliases)), self::KIND_INTERFACES, true)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private static function isName(array $t): bool
    {
        return in_array($t[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true);
    }

    private static function last(string $name): string
    {
        return ltrim(substr($name, (int) strrpos($name, '\\')), '\\');
    }

    /** `use A\B as C;` gives C => A\B (a plain `use A\B;` gives B => A\B) */
    private static function imports(array $tokens): array
    {
        $map = [];
        $n = count($tokens);
        for ($i = 0; $i < $n; $i++) {
            if (! is_array($tokens[$i]) || $tokens[$i][0] !== T_USE) {
                continue;
            }
            $name = $tokens[$i + 1] ?? null;
            if (! is_array($name) || ! in_array($name[0], [T_NAME_QUALIFIED, T_STRING], true)) {
                continue;
            }
            $alias = self::last($name[1]);
            if (is_array($as = $tokens[$i + 2] ?? null) && $as[0] === T_AS && is_array($a = $tokens[$i + 3] ?? null)) {
                $alias = $a[1];
            }
            $map[$alias] = $name[1];
        }

        return $map;
    }

    private static function resolve(string $name, array $aliases): string
    {
        $first = explode('\\', ltrim($name, '\\'))[0];

        return $name[0] !== '\\' && isset($aliases[$first]) ? $aliases[$first] : $name;
    }

    /** the index of the ')' that closes the '(' at $open */
    private static function closing(array $tokens, int $open): ?int
    {
        $depth = 0;
        for ($i = $open, $n = count($tokens); $i < $n; $i++) {
            if ($tokens[$i] === '(') {
                $depth++;
            } elseif ($tokens[$i] === ')' && --$depth === 0) {
                return $i;
            }
        }

        return null;
    }
}
