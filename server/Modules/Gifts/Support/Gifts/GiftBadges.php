<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\Gifts;

use App\Support\FeatureCalls;

/**
 * PORT GiftBadges - a feature that ties gifts to something of its own (an event, a weekly race) puts a badge with its name on those gifts, in
 * whatever section of the gifts box they sit. The feature declares `requires: gifts` and, from its provider (when the gifts are open),
 *
 *   GiftBadges::register('events', 'cp_weekly', fn (array $giftIds, ?int $userId): array => [
 *       $giftId => [ ['text' => 'CP week', 'color' => '#FF5A8A', 'icon' => 'https://.../x.png'], ... ],
 *   ]);
 *
 * - `$owner` is the feature's key (a switched-off feature's badges vanish with it), `$key` names the badge source (lower case word, one per call).
 * - The resolver is asked ONCE per response with every gift id of the page (never one call per gift) and answers only the gifts that
 *   carry a badge. `text` is final text in the reader's language (the feature translates it; no key travels), `color` is an optional #RRGGBB,
 *   `icon` an optional https url, `event` an optional key of the event (lower case letters and _, up to 32; the app styles the badge by it). An answer that does not have that shape is dropped, and a resolver that throws is logged and skipped:
 *   a badge never stops the catalogue.
 * - The gifts answer them as `badges` on every gift of gifts/v2 and of the bag; the app draws them on the card beside the "VIP n" badge.
 */
final class GiftBadges
{
    public const MAX_PER_GIFT = 2;

    public static function register(string $owner, string $key, \Closure $resolver): void
    {
        FeatureCalls::register('gift_badges.' . $key, $owner, $resolver);
    }

    /**
     * @param  list<int|string>  $giftIds
     * @return array<int, list<array{text:string,color:?string,icon:?string}>> gift id => badges (gifts with none are absent)
     */
    public static function forGifts(array $giftIds, ?int $userId): array
    {
        $ids = array_values(array_unique(array_map('intval', $giftIds)));
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (array_keys(FeatureCalls::registered()) as $name) {
            if (! str_starts_with($name, 'gift_badges.') || ! FeatureCalls::has($name)) {
                continue;
            }
            try {
                $answer = FeatureCalls::call($name, [], $ids, $userId);
            } catch (\Throwable $e) {
                \Log::warning('gift badges: a resolver failed', ['call' => $name, 'error' => $e->getMessage()]);

                continue;
            }
            foreach ((array) $answer as $giftId => $badges) {
                if (! in_array((int) $giftId, $ids, true) || ! is_array($badges)) {
                    continue;
                }
                foreach ($badges as $badge) {
                    $clean = self::clean($badge);
                    if ($clean !== null && count($out[(int) $giftId] ?? []) < self::MAX_PER_GIFT) {
                        $out[(int) $giftId][] = $clean;
                    }
                }
            }
        }

        return $out;
    }

    /** @return array{text:string,color:?string,icon:?string,event?:string}|null */
    private static function clean(mixed $badge): ?array
    {
        if (! is_array($badge) || ! is_string($badge['text'] ?? null)) {
            return null;
        }
        // text only: no markup and no control characters (the badge is drawn in the app and may be shown in the panel)
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/u', ' ', strip_tags($badge['text'])));
        if ($text === '') {
            return null;
        }
        $color = $badge['color'] ?? null;
        $icon = $badge['icon'] ?? null;

        $clean = [
            'text' => mb_substr($text, 0, 24),
            'color' => is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/D', $color) ? strtoupper($color) : null,
            'icon' => is_string($icon) && preg_match('#^https://#i', $icon) ? $icon : null,
        ];
        // the event the badge belongs to (its key, for the app to style it); a name that is not lower case words joined by _ is dropped, the badge stays
        $event = $badge['event'] ?? null;
        if (is_string($event) && preg_match('/^[a-z][a-z_]{0,31}$/D', $event)) {
            $clean['event'] = $event;
        }

        return $clean;
    }
}
