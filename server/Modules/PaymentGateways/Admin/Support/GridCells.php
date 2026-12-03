<?php

namespace Modules\PaymentGateways\Admin\Support;

use Illuminate\Support\Facades\Blade;

/**
 * Small cells a grid column or toolbar prints, drawn with the panel kit's components so a feature never writes its own
 * markup, inline style or bootstrap button for them (docs/PANEL-UI-KIT.md). Each returns an HTML string for a laravel-admin
 * `display()` callback or `tools()->append()`; every value is escaped by the kit components.
 */
final class GridCells
{
    /** a person (or any named row: an agency, a country account) with a second line, linked when $href is given */
    public static function person(?string $name, ?string $caption = null, ?string $href = null, ?string $avatar = null): string
    {
        [$label, $value] = $caption !== null && str_contains($caption, ': ') ? explode(': ', $caption, 2) : [$caption, null];

        return Blade::render(<<<'BLADE'
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif class="pnl-ucell">
    <x-panel.avatar :src="$avatar" :name="$name" />
    <span>
        <bdi class="pnl-ucell__name">{{ $name }}</bdi>
        @if ($caption !== null && $caption !== '')<span class="pnl-ucell__ids"><bdi dir="auto">{{ $captionLabel }}@if ($captionValue !== null): <bdi dir="ltr">{{ $captionValue }}</bdi>@endif</bdi></span>@endif
    </span>
</{{ $href ? 'a' : 'div' }}>
BLADE, [
            'name' => (string) $name, 'caption' => $caption, 'href' => $href, 'avatar' => $avatar,
            // "UID: 123": the words in a direction of their own, the number left to right (it must not turn into "123 :UID" in an Arabic page)
            'captionLabel' => $label, 'captionValue' => $value,
        ]);
    }

    /** a country flag with its name */
    public static function flag(?string $url, ?string $name): string
    {
        return Blade::render(<<<'BLADE'
<span class="pnl-ucell"><x-panel.avatar size="xs" :src="$url" :name="$name" /><bdi class="pnl-ucell__name">{{ $name }}</bdi></span>
BLADE, ['url' => $url, 'name' => (string) $name]);
    }

    /** a link drawn as a kit button (a grid toolbar action, a row link) */
    public static function button(string $href, string $label, ?string $icon = null, string $variant = 'secondary', string $size = 'sm', ?string $target = null): string
    {
        return Blade::render(<<<'BLADE'
<x-panel.button :variant="$variant" :size="$size" :icon="$icon" :href="$href" :target="$target" :rel="$target ? 'noopener' : null">{{ $label }}</x-panel.button>
BLADE, compact('href', 'label', 'icon', 'variant', 'size', 'target'));
    }

    /** the ONE coin picture (owner 11-19): the wallet's address, which is the admin's image when one was uploaded; no path of the coin is written in this feature */
    public static function coinIcon(): string
    {
        return (string) \App\Support\FeatureCalls::call('wallet.coin_image_url', '');
    }

    /** a number with the small picture of its unit (coin, dollar) */
    public static function amount(string|int|float|null $value, ?string $icon = null): string
    {
        return Blade::render('<span class="pnl-ucell"><bdi dir="ltr">{{ $value }}</bdi>@if ($icon)<x-panel.avatar size="xs" :src="$icon" />@endif</span>', ['value' => $value, 'icon' => $icon]);
    }

    /** several cells one above the other in one cell (the coins and the dollars of a charge); each part is already kit markup */
    public static function stack(string ...$cells): string
    {
        return Blade::render('<div class="pnl-stack">{!! $inner !!}</div>', ['inner' => implode('', $cells)]);
    }

    /** a muted or danger word for an empty relation ("Not linked") */
    public static function note(string $text, string $tone = 'neutral'): string
    {
        return \App\Admin\Grid\KitCell::badge($text, $tone);
    }

    /**
     * the button of a row that opens the charge modal for that row: it carries the row id in data-pick-id, and the action (its actionScript(),
     * which the grid library runs on the click) copies it into the modal's hidden #vid. $class is the action's selector.
     */
    public static function picker(int $id, string $label, string $class): string
    {
        return Blade::render('<x-panel.button variant="primary" size="sm" :class="$class" :data-pick-id="$id">{{ $label }}</x-panel.button>', compact('id', 'label', 'class'));
    }

    /** a row's link to its charge report */
    public static function reportLink(string $href, string $label): string
    {
        return self::button($href, $label);
    }
}
