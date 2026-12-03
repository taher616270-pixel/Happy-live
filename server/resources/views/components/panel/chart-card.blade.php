{{-- A card that holds one chart (docs/PANEL-UI-KIT.md): title, the "header" slot for its controls (a range select),
     a canvas of the given id, height sm|md|lg = 160/240/320, and the legend under it (the "legend" slot).
     donut: the chart is a ring (168px) with the "center" slot (the total) in its hole and the "legend" slot (a <ul class="pnl-legend pnl-legend--col">)
     beside it. --}}
@props(['title', 'canvas', 'height' => 'md', 'icon' => null, 'subtitle' => null, 'tone' => null, 'heading' => null, 'bordered' => null, 'fill' => null, 'donut' => false])
{{-- tone, heading, bordered and fill were the AdminLTE box knobs: accepted so an old call still renders, no longer drawn --}}
@php $px = ['sm' => 160, 'md' => 240, 'lg' => 320][$height] ?? (is_numeric($height) ? (int) $height : 240); @endphp
<x-panel.card :title="$title" :subtitle="$subtitle" :icon="$icon" {{ $attributes->class(['pnl-chartcard']) }}>
    @isset($header)
        <x-slot:actions>{{ $header }}</x-slot:actions>
    @endisset
    @if ($donut)
        <div class="pnl-donut">
            <div class="pnl-donut__ring"><canvas id="{{ $canvas }}" role="img" aria-label="{{ $title }}"></canvas>@isset($center)<div class="pnl-donut__center">{{ $center }}</div>@endisset</div>
            @isset($legend){{ $legend }}@endisset
        </div>
    @else
        <div class="pnl-chart" style="--h:{{ $px }}px"><canvas id="{{ $canvas }}"></canvas></div>
        @isset($legend)<div class="pnl-chart__legend">{{ $legend }}</div>@endisset
    @endif
</x-panel.card>
