<?php

namespace Modules\AgencyApp\Admin\Support;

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
        return Blade::render(<<<'BLADE'
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" @endif class="pnl-ucell">
    <x-panel.avatar :src="$avatar" :name="$name" />
    <span>
        <bdi class="pnl-ucell__name">{{ $name }}</bdi>
        @if ($caption !== null && $caption !== '')<span class="pnl-ucell__ids"><span>{{ $caption }}</span></span>@endif
    </span>
</{{ $href ? 'a' : 'div' }}>
BLADE, ['name' => (string) $name, 'caption' => $caption, 'href' => $href, 'avatar' => $avatar]);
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

    /** a number with the small picture of its unit (coin, dollar) */
    public static function amount(string|int|float|null $value, ?string $icon = null): string
    {
        return Blade::render('<span class="pnl-ucell"><bdi dir="ltr">{{ $value }}</bdi>@if ($icon)<x-panel.avatar size="xs" :src="$icon" />@endif</span>', ['value' => $value, 'icon' => $icon]);
    }

    /** a muted or danger word for an empty relation ("Not linked") */
    public static function note(string $text, string $tone = 'neutral'): string
    {
        return Blade::render('<x-panel.badge :tone="$tone">{{ $text }}</x-panel.badge>', compact('text', 'tone'));
    }
}
