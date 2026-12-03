{{-- The panel's one statistic tile (docs/PANEL-UI-KIT.md). Styles: public/css/panel-kit.css (.pnl-stat).
     tone: accent|success|warning|danger|info|neutral (the icon's colour). variant: card|chip. delta: a number or text with
     an up/down arrow (positive = up); invert when a fall is the good direction. href makes the whole tile a link.
     periods: [key => label, ...] turns the tile into one figure over several periods (Day / Week / Month): a segmented switch in the head; the figure,
     its change and its hint of each period come as :period-data (or from PanelStat.fill(tile, {key: {value, change, hint, invert?}}), public/js/panel-kit.js),
     so switching asks for nothing. help: the tile's definition, shown in a tooltip on a (!) mark beside the label (a period's own text comes as {help} in its :period-data). --}}
@props(['label', 'value' => null, 'icon' => null, 'image' => null, 'hint' => null, 'tone' => 'accent', 'variant' => 'card', 'size' => 'default', 'spark' => null, 'bars' => null, 'delta' => null, 'invert' => false, 'loading' => false, 'valueId' => null, 'valueClass' => null, 'valueAttrs' => [], 'href' => null, 'more' => null, 'periods' => [], 'periodData' => [], 'help' => null])
@php $href = \App\Admin\Support\SafeUrl::of($href); @endphp
@php
    $tones = ['accent', 'success', 'danger', 'warning', 'info', 'neutral'];
    $tone = in_array($tone, $tones, true) ? $tone : 'accent';
    $variant = $variant === 'chip' ? 'chip' : 'card';
    $hasMedia = $icon || $image;
    $valueBag = new \Illuminate\View\ComponentAttributeBag(array_merge(['dir' => 'ltr'], $valueAttrs, array_filter(['id' => $valueId, 'class' => $valueClass], fn ($v) => $v !== null)));
    $deltaText = $delta === null || $delta === '' ? null : (string) $delta;
    $deltaDown = $deltaText !== null && str_starts_with(ltrim($deltaText), '-');
    $deltaBad = $deltaText !== null && ($invert ? ! $deltaDown : $deltaDown);
    $tag = $href ? 'a' : 'div';
    $size = $size === 'lg' ? 'lg' : 'default';
    // spark: 7..30 numbers drawn as a polyline (and its area) in the tile's tone; nothing with fewer than two points
    $points = is_array($spark) ? array_values(array_filter($spark, 'is_numeric')) : [];
    $sparkSvg = null;
    // bars: 5..30 numbers drawn as small columns in the tile's tone (the same slot as the line: a figure that is a count per day reads better as columns)
    $barPoints = is_array($bars) ? array_values(array_filter($bars, 'is_numeric')) : [];
    $barsSvg = null;
    if (count($barPoints) >= 2) {
        $max = max($barPoints) ?: 1; $n = count($barPoints); $w = 100 / $n;
        $rects = '';
        foreach ($barPoints as $i => $v) { $h = max(2, round(max($v, 0) / $max * 26, 1)); $rects .= '<rect x="' . round($i * $w + $w * 0.18, 2) . '" y="' . round(28 - $h, 1) . '" width="' . round($w * 0.64, 2) . '" height="' . $h . '" rx="1.5"></rect>'; }
        $barsSvg = '<svg viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true">' . $rects . '</svg>';
    }
    if (count($points) >= 2) {
        $min = min($points); $max = max($points); $span = ($max - $min) ?: 1; $n = count($points) - 1;
        $xy = [];
        foreach ($points as $i => $v) { $xy[] = round($i / $n * 100, 1) . ',' . round(28 - (($v - $min) / $span) * 26 - 1, 1); }
        $sparkSvg = '<svg viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true"><polygon class="area" points="0,28 ' . implode(' ', $xy) . ' 100,28"></polygon><polyline points="' . implode(' ', $xy) . '"></polyline></svg>';
    }
@endphp
<{{ $tag }} {{ $attributes->class(['pnl-stat', 'has-periods' => (bool) $periods, 'pnl-stat--' . $tone, 'pnl-stat--has-media' => $hasMedia, 'pnl-stat--chip' => $variant === 'chip', 'pnl-stat--lg' => $size === 'lg' && $variant !== 'chip'])->merge(array_filter(['href' => $href ?: null, 'data-period-data' => $periodData ? json_encode($periodData, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS | JSON_HEX_QUOT) : null])) }}>
    @if ($variant === 'chip')
        <span class="pnl-stat__label">{{ $label }}</span>
        <span class="pnl-stat__value"><bdi {{ $valueBag }}>@if ($loading)<span class="pnl-skel pnl-skel--num"></span>@elseif ($value !== null){{ $value }}@else{{ $slot }}@endif</bdi></span>
    @else
        <div @class(['pnl-stat__top' => ! $periods, 'pnl-stat__tools' => (bool) $periods])>
            <span class="pnl-stat__label">@if ($periods && $icon)<i class="{{ $icon }} pnl-stat__lead" aria-hidden="true"></i>@endif{{ $label }}@if ($help)<span class="pnl-stat__help" data-help data-tip="{{ $help }}" tabindex="0" role="img" aria-label="{{ $help }}"><i class="fa fa-exclamation-circle" aria-hidden="true"></i></span>@endif</span>
            @if ($periods)
                <div class="pnl-seg" role="group" aria-label="{{ __('Period') }}">
                    @foreach ($periods as $periodKey => $periodLabel)
                        <button type="button" aria-pressed="{{ $loop->first ? 'true' : 'false' }}" data-p="{{ $periodKey }}">{{ $periodLabel }}</button>
                    @endforeach
                </div>
            @elseif ($image)
                <img class="pnl-stat__icon pnl-stat__img" src="{{ $image }}" alt="" loading="lazy">
            @elseif ($icon)
                <span class="pnl-stat__icon" aria-hidden="true"><i class="{{ $icon }}"></i></span>
            @endif
        </div>
        <div class="pnl-stat__value"><bdi {{ $valueBag }}>@if ($loading)<span class="pnl-skel pnl-skel--num"></span>@elseif ($value !== null){{ $value }}@else{{ $slot }}@endif</bdi></div>
        @if ($periods)
            <div class="pnl-stat__foot"><span class="pnl-delta" data-d hidden></span><span class="pnl-stat__hint" data-h></span></div>
        @elseif ($deltaText !== null || ($hint !== null && $hint !== '') || $href || $sparkSvg || $barsSvg)
            <div class="pnl-stat__foot">
                @if ($deltaText !== null)
                    <span class="pnl-delta{{ $deltaBad ? ' is-down' : '' }}"><i class="fa fa-arrow-{{ $deltaDown ? 'down' : 'up' }}"></i>{{ ltrim($deltaText, '+-') }}</span>
                @endif
                @if ($hint !== null && $hint !== '')
                    <span class="pnl-stat__hint">{{ $hint }}</span>
                @endif
                @if ($barsSvg)
                    <span class="pnl-stat__spark pnl-stat__spark--bars">{!! $barsSvg !!}</span>
                @elseif ($sparkSvg)
                    <span class="pnl-stat__spark">{!! $sparkSvg !!}</span>
                @endif
                @if ($href)
                    <span class="pnl-stat__link">{{ $more ?? trans('admin.more') }} <i class="fa fa-arrow-circle-right pnl-flip"></i></span>
                @endif
            </div>
        @endif
    @endif
</{{ $tag }}>
