<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use App\Models\User;
use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use Encore\Admin\Form;
use Modules\Rewards\Support\Rewards;

/**
 * The prizes of an event, entirely through the Rewards feature, for the surface the event declares (`weekly_star`, `weekly_cp`, `charge_king`):
 * the types the admin form offers, the field that names a prize, whether a stored prize can be paid, its payment and its label are what Rewards
 * answers. No event names a kind of prize, so a kind another feature registers is offered, paid and shown with no line of its own, and a kind
 * whose feature is not installed is not there.
 */
final class EventPrizes
{
    /** @return array<string,string> type => name */
    public static function offered(string $surface): array
    {
        return app(Rewards::class)->options($surface);
    }

    /** @return array{selectable:class-string,field:string,days?:bool,label:string}|null null for a kind that is an amount */
    public static function picker(string $surface, string $type): ?array
    {
        return app(Rewards::class)->pickers($surface)[$type] ?? null;
    }

    /** the form field a prize type's target is posted under: its picker's field, `target_<type>` for an amount */
    public static function field(string $surface, string $type): string
    {
        return self::picker($surface, $type)['field'] ?? 'target_' . $type;
    }

    /** does a prize of this type last some days the admin gives (an amount, or an item with its own duration, does not) */
    public static function hasDays(string $surface, string $type): bool
    {
        return (bool) (self::picker($surface, $type)['days'] ?? false);
    }

    public static function payable(string $surface, object $prize): bool
    {
        return array_key_exists((string) $prize->type, self::offered($surface))
            && app(Rewards::class)->payable($surface, (string) $prize->type, $prize->target, (int) $prize->expire ?: null);
    }

    /** pays one stored prize to one user; `$key` names this payment so a repeated claim never pays it twice */
    public static function grant(string $surface, User $user, object $prize, GrantOrigin $origin, ?string $key): ?GrantOutcome
    {
        if (! self::payable($surface, $prize)) {
            return null;
        }

        return app(Rewards::class)->grant($surface, $user, (string) $prize->type, $prize->target, (int) $prize->expire ?: null, $origin, $key);
    }

    /**
     * What a prize is called, in the reader's language when its kind can name its items in it (Rewards asks the kind); otherwise as its owner stores it.
     *
     * @return array{name:?string,image:?string}|null
     */
    public static function label(object $prize, ?string $lang = null): ?array
    {
        return app(Rewards::class)->label((string) $prize->type, $prize->target, $lang);
    }

    /** the name the apps list for a prize: "<days> days /<what>" in the reader's language, just "<what>" for a prize with no days of its own */
    public static function listedName(string $surface, object $prize, ?string $lang = null): string
    {
        $what = (string) (self::label($prize, $lang)['name'] ?? '');

        return self::hasDays($surface, (string) $prize->type)
            ? __('event_prize_with_days', ['days' => (int) $prize->expire, 'what' => $what], $lang)
            : $what;
    }

    /**
     * The pictures a label can carry (a VIP level's label is `{name, image, media, badge}`): `image`, the one to draw: the level's `badge`, else its raw
     * `media` (maybe an animation: the app draws it), else the kind's own `image`; `still`, the one an <img> can show (the badge, else the kind's own
     * image: never an animation); `media`, the raw picture itself.
     *
     * @return array{image:string,still:string,media:string}
     */
    /**
     * The labels of many prizes with ONE read for each kind (not one per prize), keyed by the prize's id: `null` where the kind or the item is
     * not there. The same answer as `label()` for each prize.
     *
     * @param  iterable<object>  $prizes
     * @return array<int|string, array|null>
     */
    public static function labels(iterable $prizes, ?string $lang = null): array
    {
        $byType = [];
        foreach ($prizes as $prize) {
            $byType[(string) $prize->type][] = $prize;
        }
        if ($byType === []) {
            return [];
        }

        $kinds = app(\Modules\Rewards\Support\RewardKinds::class);
        $out = [];
        foreach ($byType as $type => $rows) {
            $kind = $kinds->for($type);
            $targets = array_values(array_unique(array_map(fn (object $row) => $row->target, $rows)));
            $labels = $lang !== null && $kind instanceof \App\Rewards\Contracts\LocalizedRewardKind ? $kind->labelsIn($targets, $lang) : $kind->labels($targets);
            foreach ($rows as $row) {
                $out[$row->id] = $labels[$row->target] ?? null;
            }
        }

        return $out;
    }

    public static function pictures(?array $label): array
    {
        $badge = trim((string) ($label['badge'] ?? ''));
        $image = trim((string) ($label['image'] ?? ''));
        $media = trim((string) ($label['media'] ?? ''));

        return [
            'image' => $badge !== '' ? $badge : ($media !== '' ? $media : $image),
            'still' => $badge !== '' ? $badge : $image,
            'media' => $media,
        ];
    }

    /** a file an <img> cannot draw: a clip (svga, mp4 ...) or a Lottie file */
    public static function isAnimated(string $path): bool
    {
        return preg_match('/\.(?:svga|mp4|webm|mov|json|lottie)(?:\?.*)?$/i', trim($path)) === 1;
    }

    /**
     * The still picture of the products whose label answers an animation: the product's own main picture, from the store's catalogue (the same port every
     * reward screen reads). One read for the lot. [product id => path]
     *
     * @param  array<int|string, array<string, mixed>>  $labels  what the ware kind answered, by product id
     * @return array<string, string>
     */
    private static function wareStills(array $labels): array
    {
        $ids = [];
        foreach ($labels as $id => $label) {
            $pictures = self::pictures(is_array($label) ? $label : null);
            if (($pictures['still'] === '' || self::isAnimated($pictures['still'])) && is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (app(\Modules\Mall\Contracts\WareCatalog::class)->findMany($ids) as $ware) {
            $path = trim((string) ($ware->show_img ?? ''));
            if ($path !== '' && ! self::isAnimated($path)) {
                $out[(string) $ware->id] = $path;
            }
        }

        return $out;
    }

    /**
     * The address of the app's ONE coin picture (owner 2026-11-19: the admin changes it from the panel, every page shows it): asked of the wallet, never a path
     * typed here. Empty when the wallet is off: there is no coin to draw, and a page draws nothing rather than a coin of its own.
     */
    public static function coinPicture(): string
    {
        return (string) \App\Support\FeatureCalls::call('wallet.coin_image_url', '');
    }

    /** the address of a picture the prizes name: an address stays as it is, a stored path is read from the media disk */
    public static function url(?string $path): string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return '';
        }

        return str_starts_with($path, 'http') ? $path : (string) getImagePath($path);
    }

    /** the picture of what a prize gives: the kind's own (a stored path), the app's coin (an address) for a kind that is an amount */
    public static function image(object $prize): string
    {
        $image = (string) (self::label($prize)['image'] ?? '');

        return $image !== '' ? $image : (app(\Modules\Rewards\Support\RewardKinds::class)->for((string) $prize->type)->isAmount() ? self::coinPicture() : '');
    }

    /**
     * The tile of each prize an event page shows (the product's picture, its name as its kind names it in the reader's language, the days it lasts),
     * asked of the kinds ONE call per kind however many prizes the page lists (a page of twelve prizes of three kinds is three reads, not twelve).
     * A kind that is an amount (coins) has no name of its own: the amount and the kind's name, with the coin for its picture. A prize that names
     * nothing (its item is gone, its feature is off) is not in the result.
     *
     * @param  iterable<object>  $prizes  stored prizes (id, type, target, expire)
     * @return array<int|string, array{type:string,name:string,image:string,still:string,media:string,days:?int}> keyed by the prize's id
     */
    public static function tiles(string $surface, iterable $prizes, ?string $lang = null): array
    {
        $byType = [];
        foreach ($prizes as $prize) {
            $byType[(string) $prize->type][] = $prize;
        }
        if ($byType === []) {
            return [];
        }

        $kinds = app(\Modules\Rewards\Support\RewardKinds::class);
        $pickers = app(Rewards::class)->pickers($surface);
        $offered = self::offered($surface);
        $coin = null;
        $out = [];
        foreach ($byType as $type => $rows) {
            $kind = $kinds->for($type);
            $targets = array_values(array_unique(array_map(fn (object $row) => $row->target, $rows)));
            $labels = $lang !== null && $kind instanceof \App\Rewards\Contracts\LocalizedRewardKind ? $kind->labelsIn($targets, $lang) : $kind->labels($targets);
            $withDays = (bool) ($pickers[$type]['days'] ?? false);
            // a product whose kind answers an animation (a frame, an entrance, a bubble: svga, mp4) has its still in the product itself: one read for all of them
            $stills = $type === 'ware' ? self::wareStills($labels) : [];
            foreach ($rows as $row) {
                $name = trim((string) ($labels[$row->target]['name'] ?? ''));
                ['image' => $image, 'still' => $still, 'media' => $media] = self::pictures($labels[$row->target] ?? null);
                if (! $kind->isAmount()) {
                    // an event page draws the STILL of a prize (a picture), never its animation: an <img> cannot draw an svga or an mp4 and shows an empty frame
                    if ($still === '' || self::isAnimated($still)) {
                        $still = $stills[(string) $row->target] ?? '';
                    }
                    $image = $still !== '' ? $still : (self::isAnimated($image) ? '' : $image);
                }
                if ($kind->isAmount()) {
                    $name = $name !== '' ? $name : trim(number_format((int) $row->target) . ' ' . ($offered[$type] ?? $type));
                    $coin ??= self::coinPicture();
                    $image = $image !== '' ? $image : $coin;
                    $still = $still !== '' ? $still : $coin;
                }
                if ($name === '') {
                    continue;
                }
                $out[$row->id] = ['type' => $type, 'name' => $name, 'image' => $image, 'still' => $still, 'media' => $media, 'days' => $withDays ? (int) $row->expire : null];
            }
        }

        return $out;
    }

    /** the type select of an event's prize form and, under each type, the field that names its prize (and the days, for the ones that have them) */
    public static function addFields(Form $form, string $surface): void
    {
        $types = self::offered($surface);
        $select = $form->select('type', trans('type'))->options($types)->rules('required|in:' . implode(',', array_keys($types)));
        foreach ($types as $type => $name) {
            $select->when((string) $type, function () use ($form, $surface, $type, $name) {
                if ($picker = self::picker($surface, (string) $type)) {
                    $form->belongsTo($picker['field'], $picker['selectable'], $picker['label'])->rules('required');
                } else {
                    $form->number(self::field($surface, (string) $type), $name)->rules('required|integer|min:1');
                }
            });
        }
        $withDays = array_values(array_filter(array_map('strval', array_keys($types)), fn (string $type) => self::hasDays($surface, $type)));
        if ($withDays !== []) {
            $select->when('in', $withDays, function () use ($form) {
                $form->duration('expire', __('expire'))->maxDays(255)->default(1);
            });
        }
    }
}
