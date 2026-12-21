<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

use App\Admin\Support\PanelSlots;

/**
 * The conditions that open the games for a user. A feature that opens them (a VIP level, a charged amount, an
 * agency...) registers its own condition in `games.unlock_conditions`:
 *
 *   UnlockConditions::register('vip', 'vip', [
 *       'label' => 'Has a VIP level',                 // translation key: the condition's name
 *       'hint'  => 'A user with any VIP level ...',   // translation key: the sentence under it
 *       'check' => fn (int $userId, ?int $threshold): bool => ...,   // true when the user meets it now
 *       'threshold' => ['config' => 'games_min_level', 'default' => 10, 'label' => '...', 'hint' => '...'],   // optional
 *       'order' => 100,                               // optional: the order on the page
 *   ]);
 *
 * Each condition has a switch on the page (the configs row `games_unlock_<key>_enabled`, on by default). The games
 * open the first time a user meets any enabled condition, and losing it later does not close them.
 */
final class UnlockConditions
{
    public const PLACE = 'games.unlock_conditions';

    /** @param array<string,mixed> $data */
    public static function register(string $key, string $owner, array $data): void
    {
        PanelSlots::register(self::PLACE, $key, $owner, $data);
    }

    /**
     * @return array<string,array{key:string,label:string,hint:string,check:callable,threshold:?array{config:string,default:int,label:string,hint:string,min:int},order:int}>
     */
    public static function all(): array
    {
        $out = [];
        foreach (PanelSlots::all(self::PLACE) as $key => $d) {
            if (! is_callable($d['check'] ?? null)) {
                continue;
            }
            $t = is_array($d['threshold'] ?? null) && is_string($d['threshold']['config'] ?? null) ? $d['threshold'] : null;
            $out[(string) $key] = [
                'key' => (string) $key,
                'label' => (string) ($d['label'] ?? $key),
                'hint' => (string) ($d['hint'] ?? ''),
                'check' => $d['check'],
                'threshold' => $t === null ? null : [
                    'config' => (string) $t['config'],
                    'default' => (int) ($t['default'] ?? 0),
                    'label' => (string) ($t['label'] ?? $t['config']),
                    'hint' => (string) ($t['hint'] ?? ''),
                    'min' => (int) ($t['min'] ?? 0),
                ],
                'order' => (int) ($d['order'] ?? 100),
            ];
        }
        uasort($out, fn (array $a, array $b) => $a['order'] <=> $b['order']);

        return $out;
    }

    public static function enabledKey(string $key): string
    {
        return 'games_unlock_' . $key . '_enabled';
    }

    public static function isEnabled(string $key): bool
    {
        return (string) (\App\Helpers\Common::getConfig(self::enabledKey($key)) ?? '1') !== '0';
    }

    public static function thresholdOf(array $condition): ?int
    {
        $t = $condition['threshold'];
        if ($t === null) {
            return null;
        }
        $raw = \App\Helpers\Common::getConfig($t['config']);

        return $raw === null || trim((string) $raw) === '' ? $t['default'] : max($t['min'], (int) $raw);
    }

    /** The key of the first enabled condition this user meets now, or null. */
    public static function firstMet(int $userId): ?string
    {
        foreach (self::all() as $key => $condition) {
            try {
                if (self::isEnabled($key) && (bool) ($condition['check'])($userId, self::thresholdOf($condition))) {
                    return $key;
                }
            } catch (\Throwable $e) {
                // An error in one feature's condition means that condition is not met, never a 500 on /my-data.
                \Illuminate\Support\Facades\Log::error('games unlock condition failed', ['condition' => $key, 'user_id' => $userId] + \App\Support\FailureForLog::of($e));
            }
        }

        return null;
    }
}
