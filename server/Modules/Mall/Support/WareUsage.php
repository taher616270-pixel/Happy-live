<?php

declare(strict_types=1);

namespace Modules\Mall\Support;

use Closure;

/**
 * Who uses a product. A feature that hands a store product out as a prize (a reward screen, a level gift, a daily prize...) registers here
 * from its own provider, once, and the store asks every registered feature before it deletes a product: while one still uses it, the delete
 * is refused with a message that says where, and the product stays. The store names no feature: it only knows this list.
 *
 *   WareUsage::register('ranking_reward', fn (): string => __('Ranking rewards'), function (array $wareIds): array {
 *       return [['ware_id' => 12, 'reward' => 'Weekly top 1', 'url' => admin_url('ranking-rewards/3')], ...];
 *   });
 *
 * The finder gets plain ids and answers plain rows: ware_id (int), reward (the prize as the admin knows it), url (optional). A feature
 * without the store installed has no class to call, so it checks `class_exists(WareUsage::class)` and hides its product option itself.
 * The same owner registering again replaces its entry (a provider booting twice).
 * It only answers a delete: a product being disabled (enable = 0) is not asked about, and nothing changes for it.
 */
final class WareUsage
{
    /** @var array<string, array{label: Closure, find: Closure}> owner => the feature's name and its finder */
    private static array $users = [];

    /**
     * @param Closure(): string $label the feature's translated name, read when the message is built (the admin's language at that moment)
     * @param Closure(list<int>): list<array{ware_id: int, reward: string, url?: string}> $find
     */
    public static function register(string $owner, Closure $label, Closure $find): void
    {
        self::$users[$owner] = ['label' => $label, 'find' => $find];
    }

    public static function forget(string $owner): void
    {
        unset(self::$users[$owner]);
    }

    /** @return list<string> the owners that registered, in registration order */
    public static function owners(): array
    {
        return array_keys(self::$users);
    }

    /**
     * Every place the products still sit, asked of every registered feature.
     *
     * @param array<int, mixed> $wareIds raw ids (a zero-padded or non-numeric one is read the way the delete route reads it)
     * @return list<array{ware_id: int, feature: string, reward: string, url: ?string}>
     */
    public static function usedBy(array $wareIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(fn ($id): int => (int) $id, $wareIds),
            fn (int $id): bool => $id > 0
        )));
        if ($ids === []) {
            return [];
        }

        $found = [];
        foreach (self::$users as $user) {
            foreach ($user['find']($ids) as $row) {
                $found[] = [
                    'ware_id' => (int) $row['ware_id'],
                    'feature' => (string) $user['label'](),
                    'reward' => (string) $row['reward'],
                    'url' => isset($row['url']) ? (string) $row['url'] : null,
                ];
            }
        }

        return $found;
    }

    /** The translated refusal for these products, or null when no feature uses any of them. */
    public static function blockingMessage(array $wareIds): ?string
    {
        $rows = self::usedBy($wareIds);
        if ($rows === []) {
            return null;
        }

        $where = collect($rows)->map(fn (array $r): string => '#' . $r['ware_id'] . ' - ' . $r['feature'] . ': ' . $r['reward'] . ($r['url'] ? ' - ' . $r['url'] : ''))
            ->implode(' | ');

        return __('mall::dashboard.wareInUse', ['where' => $where]);
    }
}
