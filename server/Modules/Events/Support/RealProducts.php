<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Modules\Rewards\Support\Rewards;

/**
 * The real products of the store a prize can be: for each kind of prize a surface offers (frames, entrances, bubbles, VIP levels ...) the first items
 * that have a name and a picture and are not test rubbish ("cxbnvmbnmn.", "2222"). Used by the one-time seeders of a test server's levels and prizes;
 * it reads, never writes.
 */
final class RealProducts
{
    /**
     * @return array<string, list<string>> kind => ids of its products (an amount kind, coins, has no list)
     */
    public static function byKind(string $surface, int $perKind = 12): array
    {
        $out = [];
        foreach (array_keys(EventPrizes::offered($surface)) as $type) {
            $picker = EventPrizes::picker($surface, (string) $type);
            if ($picker === null) {
                continue;
            }
            $model = (new \ReflectionClass($picker['selectable']))->getDefaultProperties()['model'] ?? null;
            if (! is_string($model) || ! class_exists($model)) {
                continue;
            }
            $ids = [];
            foreach ($model::query()->orderBy('id')->limit(500)->get() as $row) {
                $label = app(Rewards::class)->label((string) $type, $row->getKey());
                $name = trim((string) ($label['name'] ?? ''));
                $picture = trim((string) (($label['badge'] ?? '') ?: ($label['image'] ?? '')));
                if ($name === '' || $picture === '' || self::isRubbish($name)) {
                    continue;
                }
                $ids[] = (string) $row->getKey();
                if (count($ids) >= $perKind) {
                    break;
                }
            }
            if ($ids !== []) {
                $out[(string) $type] = $ids;
            }
        }

        return $out;
    }

    /** a name nobody meant: too short, only digits or marks, a full stop at the end of a lone word, or letters with next to no vowel in them */
    public static function isRubbish(string $name): bool
    {
        $name = trim($name);
        if (mb_strlen($name) < 3) {
            return true;
        }
        if (preg_match('/^[\d\W_]+$/u', $name)) {
            return true;
        }
        if (preg_match('/^\S+\.$/u', $name)) {
            return true;
        }
        if (preg_match('/^[a-z]{6,}$/', $name)) {
            $vowels = preg_match_all('/[aeiouy]/', $name);

            return $vowels / mb_strlen($name) < 0.2;
        }
        if (preg_match('/\b(test|qa|asdf|xxx|lorem)\b/i', $name)) {
            return true;
        }

        return false;
    }
}
