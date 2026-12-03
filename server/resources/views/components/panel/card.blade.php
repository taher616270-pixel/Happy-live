{{-- The panel's section card (docs/PANEL-UI-KIT.md). Styles: public/css/panel-kit.css (.pnl-card).
     variant: default|muted (sunken, no shadow)|interactive (the whole card is a link: href). flush: no body padding (a table or a list
     fills it). tone: accent|success|warning|danger draws a 3px stripe on the start edge (a callout). Head: icon or the "lead" slot, title, subtitle,
     the "actions" slot. Optional "foot" slot. Put <x-panel::empty> in the body when there is nothing to show. --}}
@props(['title' => null, 'subtitle' => null, 'icon' => null, 'flush' => false, 'titleFor' => null, 'variant' => 'default', 'tone' => null, 'href' => null])
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
@php
    $variant = in_array($variant, ['muted', 'interactive'], true) ? $variant : 'default';
    $tone = in_array($tone, ['accent', 'success', 'warning', 'danger'], true) ? $tone : null;
    $tag = $variant === 'interactive' && $href ? 'a' : 'div';
@endphp
<{{ $tag }} {{ $attributes->class(['pnl-card', 'pnl-card--flush' => $flush, 'pnl-card--muted' => $variant === 'muted', 'pnl-card--interactive' => $variant === 'interactive', 'pnl-card--tone-' . $tone => $tone !== null])->merge($tag === 'a' ? ['href' => $href] : []) }}>
    @if (($title !== null && $title !== '') || isset($actions))
        <div class="pnl-card__head">
            <div class="pnl-card__heading">
                @isset($lead)
                    <span class="pnl-card__icon pnl-card__icon--lead" aria-hidden="true">{{ $lead }}</span>
                @elseif ($icon)
                    <span class="pnl-card__icon" aria-hidden="true"><i class="{{ $icon }}"></i></span>
                @endisset
                @if ($title !== null && $title !== '')
                    <div>
                        @if ($titleFor)
                            <label class="pnl-card__title" for="{{ $titleFor }}">{{ $title }}</label>
                        @else
                            <h3 class="pnl-card__title">{{ $title }}</h3>
                        @endif
                        @if ($subtitle !== null && $subtitle !== '')
                            <span class="pnl-card__desc">{{ $subtitle }}</span>
                        @endif
                    </div>
                @endif
            </div>
            @isset($actions)
                <div class="pnl-actions">{{ $actions }}</div>
            @endisset
        </div>
    @endif
    <div class="pnl-card__body">{{ $slot }}</div>
    @isset($foot)
        <div class="pnl-card__foot">{{ $foot }}</div>
    @endisset
    @isset($footer)
        <div class="pnl-card__foot">{{ $footer }}</div>
    @endisset
</{{ $tag }}>
